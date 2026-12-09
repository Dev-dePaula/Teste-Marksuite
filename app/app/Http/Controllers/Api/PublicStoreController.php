<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SuperAdminController;
use App\Models\ModuleOrder;
use App\Models\User;
use App\Services\{ModuleMail, Provisioning, Security, Store};
use App\Support\Modules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Checkout público da landing (sem login): cria a empresa JÁ BLOQUEADA, a encomenda e envia o acesso por email.
 * O cliente só entra no sistema depois de o pagamento ser confirmado pelo super admin.
 */
class PublicStoreController extends Controller
{
    private const OPEN = ['PENDENTE', 'COMPROVATIVO'];

    public static function hashToken(string $token): string { return hash('sha256', $token); }

    public static function payUrl(string $token): string { return url('/home/pagamento/' . $token); }

    public function checkout(Request $r)
    {
        // Campo-armadilha: um humano nunca o preenche.
        if (filled($r->input('fax'))) { Security::event('CHECKOUT_BOT', $r->ip(), null, 'honeypot'); abort(422, 'Pedido inválido.'); }
        $d = $r->validate([
            'modules' => 'required|array|min:1|max:20', 'modules.*' => 'string|in:' . implode(',', Modules::keys()),
            'companyName' => 'required|string|min:2|max:120', 'nif' => 'required|string|min:5|max:30',
            'name' => 'required|string|min:2|max:120', 'email' => 'required|email|max:190',
            'phone' => 'nullable|string|max:40', 'address' => 'nullable|string|max:250',
            'terms' => 'accepted',
        ], ['terms.accepted' => 'Para continuar, aceite os Termos de Utilização e a Política de Privacidade.'        ]);
        if (!Store::configured()) abort(422, 'Os pagamentos ainda não estão disponíveis. Contacte a equipe MarkSuite.');
        $email = strtolower($d['email']);

        // Preços sempre do servidor; módulo sem preço não se compra.
        $prices = Store::prices(); $items = []; $total = 0.0;
        foreach (array_unique($d['modules']) as $k) {
            if (!Store::available($k)) abort(422, Modules::CATALOG[$k] . Store::UNAVAILABLE);
            if ($prices[$k] === null) abort(422, Modules::CATALOG[$k] . ': preço ainda não definido.');
            $items[] = ['module' => $k, 'label' => Modules::CATALOG[$k], 'price' => $prices[$k], 'renew' => false];
            $total += $prices[$k];
        }

        // Email já registado: cliente existente entra no sistema; compra pendente recebe de novo o link de pagamento.
        if ($existing = User::where('email', $email)->first()) {
            $open = $existing->tenant?->pendingPayment
                ? DB::table('module_orders')->where('tenantId', $existing->tenantId)->whereIn('status', self::OPEN)->orderByDesc('id')->first() : null;
            if ($open) {
                $token = bin2hex(random_bytes(24));
                DB::table('module_orders')->where('id', $open->id)->update(['payTokenHash' => self::hashToken($token)]);
                ModuleMail::paymentLink($open->billEmail, $open->billName, $open->reference, (float) $open->total, self::payUrl($token));
                return response()->json(['error' => 'Já tem uma compra iniciada com este email. Enviámos-lhe de novo o link de pagamento.', 'code' => 'RESENT'], 409);
            }
            return response()->json(['error' => 'Já existe uma conta com este email. Se já é cliente, entre no sistema e compre módulos no menu Módulos.', 'code' => 'EXISTS'], 409);
        }

        $password = Str::password(12, true, true, false); // temporária; é obrigatório trocá-la no primeiro acesso
        $res = Provisioning::create([
            'companyName' => $d['companyName'], 'name' => $d['name'], 'email' => $email, 'password' => $password,
            'plan' => 'basico', 'pendingPayment' => true, 'mustChangePassword' => true, 'source' => 'checkout',
            'nif' => $d['nif'], 'address' => $d['address'] ?? null, 'contactPhone' => $d['phone'] ?? null, 'companyEmail' => $email,
        ]);
        DB::table('tenants')->where('id', $res['tenant']->id)->update(['termsVersion' => config('marksuite.terms_version'), 'termsAcceptedAt' => now()]);
        $token = bin2hex(random_bytes(24));
        $o = ModuleOrder::create(['tenantId' => $res['tenant']->id, 'userId' => $res['user']->id, 'items' => $items, 'total' => $total, 'status' => 'PENDENTE',
            'billName' => $d['companyName'], 'billNif' => $d['nif'], 'billEmail' => $email, 'billPhone' => $d['phone'] ?? null, 'billAddress' => $d['address'] ?? null,
            'payTokenHash' => self::hashToken($token)]);
        $o->update(['reference' => 'MS-' . str_pad((string) $o->id, 5, '0', STR_PAD_LEFT)]);

        SuperAdminController::storeLead(['name' => $d['name'], 'email' => $email, 'company' => $d['companyName'], 'phone' => $d['phone'] ?? null], $r->ip(), 'checkout');
        Security::event('CHECKOUT', $r->ip(), $email, "{$o->reference} " . number_format($total, 2) . ' Kz');
        ModuleMail::welcome($email, $d['name'], $d['companyName'], $res['user']->username, $password, self::payUrl($token), $o->reference, $total);

        return response()->json(['token' => $token, 'reference' => $o->reference], 201);
    }

    /** Comprovativo enviado pelo cliente a partir do link de pagamento (sem login). */
    public function proof(Request $r, string $token)
    {
        $o = DB::table('module_orders')->where('payTokenHash', self::hashToken($token))->first() ?? abort(404);
        if (!in_array($o->status, self::OPEN, true)) abort(422, 'Esta encomenda já não aceita comprovativo.');
        $r->validate(['file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120']);
        if ($o->proofPath) \Illuminate\Support\Facades\Storage::disk('local')->delete($o->proofPath);
        $f = $r->file('file');
        $path = $f->storeAs('proofs/' . $o->tenantId, $o->reference . '-' . bin2hex(random_bytes(6)) . '.' . strtolower($f->getClientOriginalExtension() ?: $f->extension()));
        DB::table('module_orders')->where('id', $o->id)->update(['proofPath' => $path, 'proofName' => substr(preg_replace('/[^\w.\- ]/u', '_', $f->getClientOriginalName()), 0, 150),
            'proofAt' => now(), 'status' => 'COMPROVATIVO', 'updatedAt' => now()]);
        Security::event('COMPROVATIVO', $r->ip(), $o->billEmail, $o->reference);
        ModuleMail::proofReceived(DB::table('module_orders')->find($o->id), (string) DB::table('tenants')->where('id', $o->tenantId)->value('name'));
        return response()->json(['status' => 'COMPROVATIVO']);
    }
}
