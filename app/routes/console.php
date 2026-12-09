<?php

use App\Models\Tenant;
use App\Services\{Analytics, Notify};
use App\Support\Tenancy;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/**
 * Tarefas periódicas por empresa-cliente: captura diária de KPIs (Central de Análise) e lembretes de vencimento.
 * Em produção, ligar o agendador do Laravel:  * * * * * php artisan schedule:run
 */
Artisan::command('marksuite:daily', function () {
    foreach (Tenant::where('active', true)->get() as $t) {
        Tenancy::set($t->id);
        try {
            Analytics::freshen();
            $r = Notify::runDue();
            $this->line("[{$t->slug}] KPIs actualizados; lembretes: " . json_encode($r));
        } catch (\Throwable $e) {
            report($e);
            $this->error("[{$t->slug}] " . $e->getMessage());
        } finally {
            Tenancy::set(null);
        }
    }
})->purpose('Captura KPIs e envia lembretes de cobrança de todas as empresas-clientes');

Schedule::command('marksuite:daily')->hourly()->withoutOverlapping();

// Avisos do teste: faltando 2 dias, faltando 1 dia e proposta no dia do vencimento (pelo agente de vendas, no WhatsApp)
Artisan::command('trials:notify {--force : ignora o horário comercial}', function () {
    $r = \App\Services\TrialNotices::run((bool) $this->option('force'));
    $this->info('Avisos de teste: ' . json_encode($r));
})->purpose('Envia os avisos de vencimento do teste de 7 dias');
Schedule::command('trials:notify')->hourly()->withoutOverlapping();

// Renovação mensal dos módulos: avisos por email 7, 3 e 1 dia antes e no dia da expiração
Artisan::command('modules:notify', function () {
    $this->info('Avisos de renovação: ' . json_encode(\App\Services\RenewalNotices::run()));
})->purpose('Envia os avisos de renovação dos módulos');
Schedule::command('modules:notify')->hourly()->withoutOverlapping();

// ================= Segurança: comandos de operação e resposta a incidentes =================
use App\Services\Security;
use Illuminate\Support\Facades\DB;

Artisan::command('security:status {--hours=24}', function () {
    $from = now()->subHours((int) $this->option('hours'));
    $this->info("Eventos de segurança desde {$from}:");
    foreach (DB::table('security_events')->where('createdAt', '>=', $from)->selectRaw('type, COUNT(*) n')->groupBy('type')->orderByDesc('n')->get() as $r) $this->line(sprintf('  %-22s %d', $r->type, $r->n));
    $this->info('Top IPs agressores:');
    foreach (DB::table('security_events')->where('createdAt', '>=', $from)->whereNotNull('ip')->selectRaw('ip, COUNT(*) n')->groupBy('ip')->orderByDesc('n')->limit(10)->get() as $r) $this->line(sprintf('  %-40s %d', $r->ip, $r->n));
    $this->info('IPs bloqueados agora:');
    foreach (DB::table('security_blocks')->where('until', '>', now())->orderByDesc('updatedAt')->get() as $b) $this->line("  {$b->ip}  até {$b->until}  ({$b->reason})");
})->purpose('Resumo de ataques detectados e IPs bloqueados');

Artisan::command('security:ban {ip} {minutes=1440} {reason=manual}', function () {
    Security::ban($this->argument('ip'), $this->argument('reason'), (int) $this->argument('minutes'));
    $this->info('IP bloqueado.');
})->purpose('Bloqueia manualmente um IP');

Artisan::command('security:unban {ip}', function () {
    Security::unban($this->argument('ip'));
    $this->info('IP desbloqueado.');
})->purpose('Remove o bloqueio de um IP');

Artisan::command('security:unlock {email}', function () {
    $n = DB::table('users')->where('email', strtolower($this->argument('email')))->update(['failedLogins' => 0, 'lockedUntil' => null]);
    $this->info($n ? 'Conta desbloqueada.' : 'Utilizador não encontrado.');
})->purpose('Desbloqueia uma conta bloqueada por tentativas falhadas');

/** Botão de pânico: termina TODAS as sessões e (opcionalmente) suspende o acesso até nova ordem. */
Artisan::command('security:lockdown {--maintenance : Coloca o sistema em manutenção (503) para todos}', function () {
    $n = DB::table('personal_access_tokens')->delete();
    Security::event('LOCKDOWN', null, null, "$n sessões terminadas");
    if ($this->option('maintenance')) Artisan::call('down', ['--retry' => 600]);
    $this->warn("LOCKDOWN: $n sessões terminadas" . ($this->option('maintenance') ? '; sistema em manutenção (php artisan up para repor).' : '.'));
})->purpose('Resposta a incidente: termina todas as sessões (e opcionalmente fecha o sistema)');

Artisan::command('security:backup {--keep=14}', function () {
    $cfg = config('database.connections.' . config('database.default'));
    $mysql = in_array($cfg['driver'], ['mysql', 'mariadb'], true);
    if (!$mysql && !is_file($cfg['database'])) { $this->error('Base SQLite não encontrada.'); return 1; }
    $dir = env('BACKUP_DIR', dirname(base_path()) . '/backups-marksuite');
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $ext = $mysql ? 'sql' : 'sqlite';
    $file = $dir . '/db-' . now()->format('Ymd-His') . '.' . $ext;
    if ($mysql) {
        // A palavra-passe segue por variável de ambiente, nunca na linha de comando.
        $p = new \Symfony\Component\Process\Process(['mysqldump', '--host=' . $cfg['host'], '--port=' . $cfg['port'], '--user=' . $cfg['username'],
            '--single-transaction', '--no-tablespaces', '--default-character-set=utf8mb4', '--result-file=' . $file, $cfg['database']], null, ['MYSQL_PWD' => (string) $cfg['password']], null, 600);
        $p->run();
        if (!$p->isSuccessful()) { @unlink($file); $this->error('Falha no mysqldump: ' . trim($p->getErrorOutput())); return 1; }
    } else {
        DB::connection()->getPdo()->exec("VACUUM INTO '" . str_replace("'", "''", $file) . "'"); // cópia consistente com a base em uso
    }
    chmod($file, 0600);
    $files = glob($dir . '/db-*.' . $ext); rsort($files);
    foreach (array_slice($files, (int) $this->option('keep')) as $old) unlink($old);
    $this->info("Backup criado: $file (" . count(array_slice($files, 0, (int) $this->option('keep'))) . ' mantidos)');
})->purpose('Cópia de segurança diária da base de dados (rotação)');

Schedule::command('security:backup')->dailyAt('03:15');
Schedule::call(fn () => DB::table('security_events')->where('createdAt', '<', now()->subDays(90))->delete())->daily();
Schedule::call(fn () => DB::table('security_blocks')->where('until', '<', now()->subDays(30))->delete())->daily();

// ================= Super admin da plataforma =================
Artisan::command('superadmin:create {email} {--name=Super Admin} {--password= : Se omitida, é gerada uma palavra-passe forte}', function () {
    $email = strtolower($this->argument('email'));
    $pass = $this->option('password') ?: \Illuminate\Support\Str::password(16, true, true, false);
    $row = ['name' => $this->option('name'), 'passwordHash' => \Illuminate\Support\Facades\Hash::make($pass), 'failedLogins' => 0, 'lockedUntil' => null, 'updated_at' => now()];
    $exists = DB::table('super_admins')->where('email', $email)->exists();
    if ($exists) DB::table('super_admins')->where('email', $email)->update($row);
    else DB::table('super_admins')->insert($row + ['email' => $email, 'created_at' => now()]);
    $this->info(($exists ? 'Super admin actualizado' : 'Super admin criado') . ": $email");
    $this->warn("Palavra-passe: $pass   (guarde-a agora; só existe o hash na base de dados)");
})->purpose('Cria (ou repõe a palavra-passe de) um super admin do painel /superadmin');

// Teste de envio de email (SMTP): php artisan mail:test destino@exemplo.com
Artisan::command('mail:test {to}', function () {
    $c = config('mail');
    $m = $c['default'];
    $this->line("Mailer: $m | host: " . ($c['mailers'][$m]['host'] ?? '-') . ':' . ($c['mailers'][$m]['port'] ?? '-') . ' | de: ' . ($c['from']['address'] ?? '-'));
    if (in_array($m, ['log', 'array'], true)) $this->warn("MAIL_MAILER=$m: as mensagens NÃO saem (ficam só no log). Configure MAIL_MAILER=smtp no .env.");
    try {
        \Illuminate\Support\Facades\Mail::raw("Teste de envio do MarkSuite em " . now()->format('d/m/Y H:i') . ".\n\nSe recebeu esta mensagem, o email do sistema está a funcionar.", fn ($msg) => $msg->to($this->argument('to'))->subject('Teste de email — MarkSuite'));
        $this->info('Enviado sem erros para ' . $this->argument('to') . '. Confirme na caixa de entrada (e no spam).');
    } catch (\Throwable $e) {
        $this->error('Falhou: ' . $e->getMessage());
        return 1;
    }
})->purpose('Envia um email de teste para validar o SMTP');

// Par de chaves do produtor para a validação na AGT. Nunca substitui uma chave existente.
Artisan::command('agt:chaves {--bits=1024}', function () {
    $dir = storage_path('agt');
    if (is_file("$dir/chave-privada.pem")) { $this->error("Já existe uma chave em $dir. Mudar de chave exige comunicação à AGT."); return 1; }
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $cnf = "$dir/openssl.cnf";
    file_put_contents($cnf, "[req]\ndistinguished_name=dn\n[dn]\n");
    $key = openssl_pkey_new(['private_key_bits' => (int) $this->option('bits'), 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $cnf]);
    if (!$key || !openssl_pkey_export($key, $pem, null, ['config' => $cnf])) { $this->error('Não foi possível gerar a chave: ' . openssl_error_string()); return 1; }
    file_put_contents("$dir/chave-privada.pem", $pem);
    chmod("$dir/chave-privada.pem", 0600);
    file_put_contents("$dir/chave-publica.txt", openssl_pkey_get_details($key)['key']);
    unlink($cnf);
    $this->info("Pública (anexar no pedido à AGT): $dir/chave-publica.txt");
    $this->info("Defina no .env: SIGN_PRIVATE_KEY_PATH=$dir/chave-privada.pem");
    $this->warn('Faça uma cópia de segurança da chave privada em local seguro e nunca a envie a ninguém.');
})->purpose('Gera o par de chaves RSA para a validação do software na AGT');

// Regras de validação da AGT (Anexo I, n.º 13): cada reposição de cópia de segurança da base de dados fica registada.
Artisan::command('agt:reposicao {motivo}', function (string $motivo) {
    if (!is_dir(storage_path('agt'))) mkdir(storage_path('agt'), 0700, true);
    file_put_contents(storage_path('agt/reposicoes.log'), now('Africa/Luanda')->format('Y-m-d\TH:i:s') . ' ' . str_replace(["\r", "\n"], ' ', $motivo) . PHP_EOL, FILE_APPEND);
    $this->info('Reposição registada.');
})->purpose('Regista uma reposição de cópia de segurança da base de dados');
