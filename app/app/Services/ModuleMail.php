<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Emails da loja de módulos. Uma falha de envio nunca derruba a acção (fica no log). */
class ModuleMail
{
    private static function send(string|array $to, string $subject, string $text, ?array $pdf = null): bool
    {
        try {
            Mail::raw($text, function ($m) use ($to, $subject, $pdf) {
                $m->to($to)->subject($subject);
                if ($pdf) $m->attachData($pdf['data'], $pdf['name'], ['mime' => 'application/pdf']);
            });
            return true;
        } catch (\Throwable $e) {
            report($e);
            return false;
        }
    }

    /** Destinatários do aviso ao dono da plataforma: ADMIN_NOTIFY_EMAIL ou, na falta, os super admins. */
    public static function adminEmails(): array
    {
        $cfg = config('marksuite.admin_notify');
        return $cfg ?: DB::table('super_admins')->pluck('email')->all();
    }

    public static function proofReceived(object $o, string $tenantName): void
    {
        if (!$to = self::adminEmails()) return;
        $url = rtrim(config('app.url'), '/') . '/superadmin/encomendas/' . $o->id;
        self::send($to, "Novo comprovativo: {$o->reference} · {$tenantName}",
            "A empresa {$tenantName} enviou o comprovativo da encomenda {$o->reference} (" . number_format((float) $o->total, 2, ',', '.') . " Kz).\n\nConfira o extracto bancário e confirme ou rejeite:\n{$url}");
    }

    /** Primeiro email do checkout: dados de acesso (ainda bloqueados) e link para pagar. */
    public static function welcome(string $to, string $name, string $company, string $username, string $password, string $payUrl, string $ref, float $total): void
    {
        self::send($to, "Os seus dados de acesso MarkSuite — {$ref}",
            "Olá {$name},\n\nA conta da empresa {$company} foi criada. Estes são os seus dados de acesso:\n\n  Utilizador: {$username} (ou o seu email)\n  Palavra-passe temporária: {$password}\n\n"
            . "IMPORTANTE: o acesso ao sistema só é libertado depois de confirmarmos o pagamento. No primeiro acesso terá de definir uma nova palavra-passe.\n\n"
            . "Encomenda {$ref}: " . number_format($total, 2, ',', '.') . " Kz, por transferência bancária (IBAN).\nPara ver os dados de pagamento e enviar o comprovativo:\n{$payUrl}\n\nEquipe MarkSuite");
    }

    /** Teste grátis pedido na home: acesso + código de teste (o prazo de 7 dias só conta depois de o código ser inserido no 1.º acesso). */
    public static function trialWelcome(string $to, string $name, string $company, string $username, string $password, string $code, int $days): void
    {
        $url = rtrim(config('app.url'), '/') . '/app/';
        self::send($to, 'O seu teste grátis do MarkSuite: dados de acesso',
            "Olá {$name},\n\nA conta de teste da empresa {$company} foi criada, com TODOS os módulos liberados por {$days} dias.\n\n"
            . "  Utilizador: {$username} (ou o seu email)\n  Palavra-passe temporária: {$password}\n  CÓDIGO DE TESTE: {$code}\n\n"
            . "Como entrar: abra {$url}, escreva o utilizador e a palavra-passe e, no campo \"Código de teste\", o código acima. "
            . "O código só é pedido no primeiro acesso e é nesse momento que começam os {$days} dias. Terá de definir uma nova palavra-passe.\n\nEquipe MarkSuite");
    }

    /** Aviso do teste por email (empresas que não vieram pelo agente de WhatsApp): faltam 2 dias, falta 1 dia e vencimento. */
    public static function trialNotice(string $to, string $name, string $company, string $kind, string $endsAt): bool
    {
        $buy = rtrim(config('app.url'), '/') . '/app/';
        $msg = [
            'd2' => ["Faltam 2 dias para o fim do seu teste MarkSuite", "O teste de {$company} termina em {$endsAt} (faltam 2 dias). Até lá tem todos os módulos liberados. Para continuar com os que precisa, escolha-os no menu Módulos: {$buy}"],
            'd1' => ["Falta 1 dia para o fim do seu teste MarkSuite", "O teste de {$company} termina amanhã, {$endsAt}. Para não perder o acesso aos módulos, escolha os que precisa no menu Módulos: {$buy}"],
            'd0' => ["O seu teste MarkSuite terminou", "O teste de {$company} terminou. Os seus dados estão guardados e continua a poder entrar, mas só com os módulos base. Para voltar a usar os restantes, escolha-os no menu Módulos: {$buy}"],
        ][$kind];
        return self::send($to, $msg[0], "Olá {$name},\n\n{$msg[1]}\n\nEquipe MarkSuite");
    }

    /** Reenvio do link de pagamento (cliente voltou a pedir com o mesmo email). */
    public static function paymentLink(string $to, string $name, string $ref, float $total, string $payUrl): void
    {
        self::send($to, "Link de pagamento — {$ref}",
            "Olá {$name},\n\nA sua encomenda {$ref} (" . number_format($total, 2, ',', '.') . " Kz) aguarda pagamento.\nDados de pagamento e envio do comprovativo:\n{$payUrl}\n\nEquipe MarkSuite");
    }

    public static function paid(object $o, string $invoiceNumber, string $pdf, bool $firstAccess = false): void
    {
        $access = $firstAccess ? "\n\nO seu acesso já está libertado: entre em " . url('/app/') . " com o utilizador e a palavra-passe temporária que lhe enviámos no primeiro email (será pedido que defina uma nova)." : '';
        self::send($o->billEmail, "Pagamento confirmado — {$o->reference}",
            "Olá,\n\nRecebemos o seu pagamento ({$o->reference}) e os módulos já estão activos. Em anexo segue o comprovativo de pagamento {$invoiceNumber} (documento sem valor fiscal: o MarkSuite ainda não está validado pela AGT).{$access}\n\nPara continuar sem interrupções, renove no menu Módulos antes da data de validade (a subscrição é mensal).\n\nEquipe MarkSuite",
            ['data' => $pdf, 'name' => 'Comprovativo-' .preg_replace('/[^\w-]+/', '-', $invoiceNumber) . '.pdf']);
    }

    public static function rejected(object $o, ?string $note): void
    {
        self::send($o->billEmail, "Pagamento não confirmado — {$o->reference}",
            "Olá,\n\nNão conseguimos confirmar o pagamento da encomenda {$o->reference}." . ($note ? "\nMotivo: {$note}" : '') . "\n\nPode enviar um novo comprovativo ou falar com a equipe MarkSuite.");
    }

    public static function renewal(string $to, string $company, array $lines, string $kind): void
    {
        $subject = $kind === 'd0' ? "Os seus módulos MarkSuite expiraram" : 'Renovação de módulos MarkSuite';
        $url = rtrim(config('app.url'), '/') . '/app/';
        self::send($to, $subject, "Olá,\n\nAs subscrições da empresa {$company} " . ($kind === 'd0' ? 'terminaram e os módulos abaixo foram bloqueados' : 'estão a terminar') . ":\n\n" . implode("\n", $lines)
            . "\n\nPara " . ($kind === 'd0' ? 'voltar a usar' : 'renovar') . ", entre no sistema, abra o menu Módulos, escolha o módulo e siga o pagamento por IBAN:\n{$url}\n\nEquipe MarkSuite");
    }
}
