<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SuperAdminController;
use App\Models\User;
use App\Services\{ModuleMail, Provisioning, Security};
use App\Support\Modules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Teste grátis pedido na home (sem login): cria a empresa em plano "teste" com todos os módulos e envia por email o acesso
 * + um código de teste. Os 7 dias só começam quando o cliente insere o código no primeiro acesso (prova que o email é dele).
 */
class PublicTrialController extends Controller
{
    public static function codeHash(string $code): string { return hash_hmac('sha256', $code, (string) config('app.key')); }

    public function start(Request $r)
    {
        if (filled($r->input('fax'))) { Security::event('TESTE_BOT', $r->ip(), null, 'honeypot'); abort(422, 'Pedido inválido.'); }
        $d = $r->validate([
            'companyName' => 'required|string|min:2|max:120', 'nif' => 'required|string|min:5|max:30',
            'name' => 'required|string|min:2|max:120', 'email' => 'required|email|max:190',
            'phone' => 'nullable|string|max:40', 'address' => 'nullable|string|max:250',
            'terms' => 'accepted',
        ], ['terms.accepted' => 'Para continuar, aceite os Termos de Utilização e a Política de Privacidade.'        ]);
        $email = strtolower($d['email']);
        $nif = preg_replace('/\s+/', '', $d['nif']);

        // Um teste por email e por NIF (evita testes repetidos da mesma empresa).
        if (User::where('email', $email)->exists())
            return response()->json(['error' => 'Já existe uma conta com este email. Entre no sistema com o seu utilizador e palavra-passe.', 'code' => 'EXISTS'], 409);
        if (DB::table('companies')->whereRaw("REPLACE(nif, ' ', '') = ?", [$nif])->exists())
            return response()->json(['error' => 'Já existe uma empresa registada com este NIF. Entre no sistema ou fale connosco.', 'code' => 'NIF_EXISTS'], 409);

        $password = Str::password(12, true, true, false);   // temporária: tem de ser trocada no primeiro acesso
        $code = (string) random_int(100000, 999999);
        $res = Provisioning::create([
            'companyName' => $d['companyName'], 'name' => $d['name'], 'email' => $email, 'password' => $password,
            'plan' => 'teste', 'trialStart' => false, 'trialCodeHash' => self::codeHash($code), 'modules' => [], 'mustChangePassword' => true, 'source' => 'teste',
            'nif' => $nif, 'address' => $d['address'] ?? null, 'contactPhone' => $d['phone'] ?? null, 'companyEmail' => $email,
        ]);
        DB::table('tenants')->where('id', $res['tenant']->id)->update(['termsVersion' => config('marksuite.terms_version'), 'termsAcceptedAt' => now()]);
        SuperAdminController::storeLead(['name' => $d['name'], 'email' => $email, 'company' => $d['companyName'], 'phone' => $d['phone'] ?? null], $r->ip(), 'teste');
        Security::event('TESTE_CRIADO', $r->ip(), $email, $d['companyName']);
        ModuleMail::trialWelcome($email, $d['name'], $d['companyName'], $res['user']->username, $password, $code, (int) config('marksuite.trial_days', 7));

        return response()->json(['ok' => true, 'email' => $email], 201);
    }
}
