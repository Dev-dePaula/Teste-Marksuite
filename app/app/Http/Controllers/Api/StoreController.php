<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ModuleOrder;
use App\Services\{Security, Store};
use App\Support\Modules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Loja de módulos do cliente: catálogo com preços, encomenda (checkout) e comprovativo de transferência por IBAN. */
class StoreController extends Controller
{
    private const OPEN = ['PENDENTE', 'COMPROVATIVO'];
    private const RENEW_WINDOW = 30; // dias antes do fim em que já se pode renovar

    public function catalog(Request $r)
    {
        $tenant = $r->user()->tenant;
        $active = Modules::purchased($tenant);
        $prices = Store::prices();
        $pending = ModuleOrder::whereIn('status', self::OPEN)->get()->flatMap->moduleKeys()->all();
        $mods = [];
        foreach (Modules::CATALOG as $k => $label) {
            $exp = Modules::expiry($tenant, $k);
            $isActive = in_array($k, $active, true);
            $soon = !Store::available($k);
            $mods[] = ['key' => $k, 'label' => $label, 'price' => $soon ? null : $prices[$k], 'soon' => $soon, 'active' => $isActive,'pending' => in_array($k, $pending, true),
                'expiresAt' => $exp?->toDateString(), 'expired' => $exp && !$isActive && in_array($k, $tenant->modules ?? [], true),
                'renewable' => $isActive && $exp && $exp->lte(now()->addDays(self::RENEW_WINDOW))];
        }
        $p = Store::payment();
        return ['modules' => $mods, 'base' => Modules::BASE, 'payment' => $p + ['configured' => $p['iban'] !== ''],
            'tenant' => ['name' => $tenant->name], 'user' => ['name' => $r->user()->name, 'email' => $r->user()->email]];
    }

    public function orders()
    {
        return ModuleOrder::orderByDesc('id')->limit(50)->get();
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'modules' => 'required|array|min:1|max:20', 'modules.*' => 'string|in:' . implode(',', Modules::keys()),
            'billName' => 'required|string|min:2|max:160', 'billNif' => 'required|string|min:5|max:30',
            'billEmail' => 'required|email|max:190', 'billPhone' => 'nullable|string|max:40', 'billAddress' => 'nullable|string|max:250',
        ]);
        if (!Store::configured()) abort(422, 'Os pagamentos ainda não estão configurados. Contacte a equipe MarkSuite.');
        $tenant = $r->user()->tenant;
        $active = Modules::purchased($tenant);
        $prices = Store::prices();
        $busy = ModuleOrder::whereIn('status', self::OPEN)->get()->flatMap->moduleKeys()->all();
        $items = []; $total = 0.0;
        foreach (array_unique($d['modules']) as $k) {
            $exp = Modules::expiry($tenant, $k);
            $renew = in_array($k, $active, true);
            if ($renew && (!$exp || $exp->gt(now()->addDays(self::RENEW_WINDOW)))) abort(422, Modules::CATALOG[$k] . ': já está activo' . ($exp ? ' até ' . $exp->format('d/m/Y') . '.' : ' (sem validade).'));
            if (in_array($k, $busy, true)) abort(422, Modules::CATALOG[$k] . ': já tem uma encomenda em curso.');
            if (!Store::available($k)) abort(422, Modules::CATALOG[$k] . Store::UNAVAILABLE); // inclui renovações
            if ($prices[$k] === null) abort(422, Modules::CATALOG[$k] . ': preço ainda não definido.');
            $items[] = ['module' => $k, 'label' => Modules::CATALOG[$k], 'price' => $prices[$k], 'renew' => $renew]; // o preço vem sempre do servidor
            $total += $prices[$k];
        }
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
