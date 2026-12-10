<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ModuleOrder;
use App\Services\{Security, Store};
use App\Support\{Modules, Packs};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Loja do cliente: pacotes fechados (preço fixo), encomenda (checkout) e comprovativo de transferência por IBAN. */
class StoreController extends Controller
{
    private const OPEN = ['PENDENTE', 'COMPROVATIVO'];
    private const RENEW_WINDOW = 30; // dias antes do fim em que já se pode renovar

    /** Estado de compra de cada módulo visível para esta empresa (comprado, validade, encomenda em curso). O teste grátis não conta como compra. */
    private static function status($tenant): array
    {
        $active = Modules::purchased($tenant);
        $pending = ModuleOrder::whereIn('status', self::OPEN)->get()->flatMap->moduleKeys()->all();
        $out = [];
        foreach (Modules::visible() as $k) {
            $exp = Modules::expiry($tenant, $k);
            $isActive = in_array($k, $active, true);
            $out[$k] = ['key' => $k, 'label' => Modules::CATALOG[$k], 'active' => $isActive, 'pending' => in_array($k, $pending, true), 'expiresAt' => $exp?->toDateString(),
                'expired' => $exp && !$isActive && in_array($k, $tenant->modules ?? [], true),
                'renewable' => $isActive && $exp && $exp->lte(now()->addDays(self::RENEW_WINDOW))];
        }
        return $out;
    }

    /** Pacotes fechados (preço fixo, sem preço por módulo) + estado de compra dos módulos desta empresa. */
    public function catalog(Request $r)
    {
        $tenant = $r->user()->tenant;
        $st = self::status($tenant);
        $packs = array_map(function ($p) use ($st) {
            $mods = array_map(fn ($m) => $st[$m['key']], $p['modules']);
            $pending = (bool) array_filter($mods, fn ($m) => $m['pending']);
            $covered = !array_filter($mods, fn ($m) => !$m['active'] || $m['renewable']); // tudo comprado e longe do fim
            return $p + ['pending' => $pending, 'covered' => $covered, 'buyable' => !$pending && !$covered];
        }, Packs::all());
        $p = Store::payment();
        return ['packs' => $packs, 'modules' => array_values($st), 'base' => Modules::BASE, 'payment' => $p + ['configured' => $p['iban'] !== ''],
            'tenant' => ['name' => $tenant->name], 'user' => ['name' => $r->user()->name, 'email' => $r->user()->email]];
    }

    public function orders()
    {
        return ModuleOrder::orderByDesc('id')->limit(50)->get();
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'pack' => 'required|string|in:' . implode(',', Packs::keys()),
            'billName' => 'required|string|min:2|max:160', 'billNif' => 'required|string|min:5|max:30',
            'billEmail' => 'required|email|max:190', 'billPhone' => 'nullable|string|max:40', 'billAddress' => 'nullable|string|max:250',
        ]);
        if (!Store::configured()) abort(422, 'Os pagamentos ainda não estão configurados. Contacte a equipe MarkSuite.');
        $tenant = $r->user()->tenant;
        $pack = Packs::get($d['pack']);
        if (!$pack || !$pack['modules']) abort(422, 'Este pacote não está disponível.');
        $st = self::status($tenant);
        $mods = array_map(fn ($m) => $st[$m['key']], $pack['modules']);
        if (array_filter($mods, fn ($m) => $m['pending'])) abort(422, 'Já tem uma encomenda em curso com módulos deste pacote.');
        if (!array_filter($mods, fn ($m) => !$m['active'] || $m['renewable'])) abort(422, "O pacote {$pack['name']} já está activo. Pode renová-lo perto do fim da validade.");
        // preço e módulos vêm sempre do servidor; os já comprados ficam marcados como renovação
        $items = Packs::items($pack['key'], array_column(array_filter($mods, fn ($m) => $m['active']), 'key'));
        $total = $pack['price'];
        $o = ModuleOrder::create(['userId' => $r->user()->id, 'items' => $items, 'total' => $total, 'status' => 'PENDENTE'] + array_intersect_key($d, array_flip(['billName', 'billNif', 'billEmail', 'billPhone', 'billAddress'])));
        $o->update(['reference' => 'MS-' . str_pad((string) $o->id, 5, '0', STR_PAD_LEFT)]);
        Security::event('ENCOMENDA', $r->ip(), $r->user()->email, "{$o->reference} " . number_format($total, 2) . ' Kz');
        return response()->json($o->fresh(), 201);
    }

    public function proof(Request $r, int $id)
    {
        $o = ModuleOrder::findOrFail($id);
        if (!in_array($o->status, self::OPEN, true)) abort(422, 'Esta encomenda já não aceita comprovativo.');
        $r->validate(['file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120']);
        if ($o->proofPath) Storage::disk('local')->delete($o->proofPath);
        $f = $r->file('file');
        $path = $f->storeAs('proofs/' . $o->tenantId, $o->reference . '-' . bin2hex(random_bytes(6)) . '.' . strtolower($f->getClientOriginalExtension() ?: $f->extension()));
        $o->update(['proofPath' => $path, 'proofName' => substr(preg_replace('/[^\w.\- ]/u', '_', $f->getClientOriginalName()), 0, 150), 'proofAt' => now(), 'status' => 'COMPROVATIVO']);
        Security::event('COMPROVATIVO', $r->ip(), $r->user()->email, $o->reference);
        \App\Services\ModuleMail::proofReceived(\Illuminate\Support\Facades\DB::table('module_orders')->find($o->id), $r->user()->tenant->name);
        return $o->fresh();
    }

    /** PDF do comprovativo de pagamento de uma encomenda paga da própria empresa. */
    public function invoice(int $id)
    {
        $o = ModuleOrder::findOrFail($id);
        abort_unless($o->status === 'PAGO' && $o->invoiceNumber, 404, 'Comprovativo de pagamento ainda não emitido.');
        return response(\App\Services\Invoice::pdf($o->id), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="comprovativo-pagamento-' . $o->reference . '.pdf"', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function cancel(int $id)
    {
        $o = ModuleOrder::findOrFail($id);
        if (!in_array($o->status, self::OPEN, true)) abort(422, 'Esta encomenda já não pode ser cancelada.');
        $o->update(['status' => 'CANCELADO']);
        return $o->fresh();
    }
}
