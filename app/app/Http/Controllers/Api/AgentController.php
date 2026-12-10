<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SuperAdminController;
use App\Models\{Tenant, User};
use App\Services\{Provisioning, Security};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Rotas do agente de vendas (protegidas por AgentSignature): cria a empresa de teste a partir dos dados dados pelo cliente no chat. */
class AgentController extends Controller
{
    /** Senha temporária forte (CSPRNG, 16 caracteres, letras + números, sem caracteres ambíguos). Ver passwordRule(). */
    public static function tempPassword(): string
    {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz'; $digits = '23456789';
        $pick = fn (string $set) => $set[random_int(0, strlen($set) - 1)];
        $chars = [$pick($letters), $pick($digits), $pick($letters), $pick($digits)];
        for ($i = count($chars); $i < 16; $i++) $chars[] = $pick($letters . $digits);
        for ($i = count($chars) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]]; } // embaralha
        return implode('', $chars);
    }

    public function createTrial(Request $r)
    {
        $d = $r->validate([
            'companyName' => 'required|string|min:2|max:120',
            'name' => 'sometimes|nullable|string|min:2|max:120',
            'email' => 'required|email:rfc|max:190',
            'phone' => ['required', 'string', 'regex:/^\d{9,15}$/'],      // só dígitos, com indicativo
            'chatPhone' => ['required', 'string', 'regex:/^\d{8,15}$/'],  // número do WhatsApp da conversa
        ]);
        $email = strtolower($d['email']);

        // Tecto diário de testes criados pelo agente (trava abuso em massa mesmo com chaves válidas)
        $key = 'agent-trials:' . now()->format('Ymd');
        Cache::add($key, 0, now()->addDay());
        if ((int) Cache::get($key) >= (int) config('marksuite.agent.max_trials_per_day')) {
            Security::event('AGENTE_LIMITE_DIARIO', $r->ip(), $email);
            return response()->json(['error' => 'Limite diário de testes atingido.', 'code' => 'DAILY_LIMIT'], 429);
        }
        // Um teste por e-mail e por telefone (evita renovar o teste criando contas novas)
        if (User::where('email', $email)->exists()) return response()->json(['error' => 'Já existe uma conta com este e-mail.', 'code' => 'EMAIL_EXISTS'], 409);
        if (Tenant::where('contactPhone', $d['phone'])->exists()) return response()->json(['error' => 'Este telefone já criou um teste.', 'code' => 'PHONE_EXISTS'], 409);

        $password = self::tempPassword();
        $res = Provisioning::create([
            'companyName' => trim($d['companyName']), 'name' => trim($d['name'] ?? '') ?: trim($d['companyName']), 'email' => $email, 'password' => $password,
            'trialDays' => config('marksuite.trial_days'), 'mustChangePassword' => true,
            'contactPhone' => $d['phone'], 'agentChat' => $d['chatPhone'], 'source' => 'agente',
            // Como o teste da home depois do código: todos os módulos durante os dias de teste; no fim fica só o que for comprado
            'modules' => [], 'trialActivatedAt' => now(),
        ]);
        Cache::increment($key);
        SuperAdminController::storeLead(['name' => $res['user']->name, 'email' => $email, 'company' => $d['companyName'], 'phone' => $d['phone']], $r->ip(), 'agente');
        Security::event('TESTE_CRIADO_AGENTE', $r->ip(), $email, 'tenant ' . $res['tenant']->id);

        $base = config('marksuite.agent.login_url') ?: rtrim(config('app.url'), '/') . '/app/';
        return response()->json([
            'email' => $email, 'username' => $res['user']->username, 'password' => $password, 'loginUrl' => $base,
            'trialDays' => (int) config('marksuite.trial_days'), 'trialEndsAt' => $res['tenant']->trialEndsAt?->toIso8601String(),
        ], 201);
    }
}
