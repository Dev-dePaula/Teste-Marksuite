<?php

namespace App\Services;

use App\Support\SiteModules;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;

/** Comprovativo de pagamento das compras de módulos (sem valor fiscal): numeração sequencial por ano e PDF gerado no servidor. */
class Invoice
{
    /** Atribui o número (uma só vez) e devolve-o. */
    public static function number(int $orderId): string
    {
        return DB::transaction(function () use ($orderId) {
            $o = DB::table('module_orders')->where('id', $orderId)->first();
            if ($o->invoiceNumber) return $o->invoiceNumber;
            $key = 'invoice_seq_' . now()->year;
            $n = (int) DB::table('platform_settings')->where('key', $key)->value('value') + 1;
            DB::table('platform_settings')->updateOrInsert(['key' => $key], ['value' => (string) $n]);
            $num = 'CP ' . now()->year . '/' . str_pad((string) $n, 5, '0', STR_PAD_LEFT);
            DB::table('module_orders')->where('id', $orderId)->update(['invoiceNumber' => $num, 'invoiceAt' => now()]);
            return $num;
        });
    }

    /** PDF do comprovativo (só para encomendas pagas). O chamador já validou quem pode ver a encomenda. */
    public static function pdf(int $orderId): string
    {
        $o = DB::table('module_orders')->where('id', $orderId)->first();
        $items = json_decode($o->items, true) ?: [];
        $iss = Store::issuer();
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $kz = fn ($n) => number_format((float) $n, 2, ',', '.') . ' Kz';
        $rows = '';
        foreach (\App\Support\Packs::lines($items, (float) $o->total) as $i) { // pacote: uma linha com o total e os módulos, sem preço por módulo
            $per = !empty($i['until']) ? 'Válido até ' . \Carbon\Carbon::parse($i['until'])->format('d/m/Y') : '1 mês';
            $rows .= '<tr><td>' . $e($i['label']) . ($i['detail'] !== '' ? '<br><span class="mut">' . $e($i['detail']) . '</span>' : '') . '</td><td>' . $e($per) . '</td><td class="r">' . ($i['price'] !== null ? $kz($i['price']) : '') . '</td></tr>';
        }
        $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#111}h1{font-size:20px;margin:0}table{width:100%;border-collapse:collapse;margin-top:14px}'
            . 'th,td{padding:7px 6px;border-bottom:1px solid #ddd;text-align:left}.r{text-align:right}.mut{color:#666;font-size:11px}.box{width:48%;display:inline-block;vertical-align:top}</style></head><body>'
            . '<h1>Comprovativo de pagamento ' . $e($o->invoiceNumber) . '</h1><p><strong>Documento sem valor fiscal.</strong> ' . $e(SiteModules::FISCAL_NOTE) . '</p><p class="mut">Data: ' . \Carbon\Carbon::parse($o->paidAt ?? now())->format('d/m/Y') . ' · Ref. da encomenda ' . $e($o->reference) . '</p>'
            . '<div class="box"><strong>Emitente</strong><br>' . $e($iss['name'] ?: 'MarkSuite') . '<br>' . ($iss['nif'] ? 'NIF: ' . $e($iss['nif']) . '<br>' : '') . $e($iss['address']) . '</div>'
            . '<div class="box"><strong>Cliente</strong><br>' . $e($o->billName) . '<br>NIF: ' . $e($o->billNif) . '<br>' . $e($o->billAddress) . '<br>' . $e($o->billEmail) . '</div>'
            . '<table><tr><th>Descrição</th><th>Período</th><th class="r">Valor</th></tr>' . $rows
            . '<tr><td colspan="2"><strong>Total pago</strong></td><td class="r"><strong>' . $kz($o->total) . '</strong></td></tr></table>'
            . '<p>Pago por transferência bancária (IBAN) e confirmado em ' . \Carbon\Carbon::parse($o->paidAt ?? now())->format('d/m/Y') . '.</p>'
            . ($iss['ivaNote'] ? '<p class="mut">' . $e($iss['ivaNote']) . '</p>' : '')
            . '<p class="mut">Subscrição mensal de módulos MarkSuite. Para renovar, abra o menu Módulos no sistema.</p></body></html>';
        $d = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $d->loadHtml($html, 'UTF-8');
        $d->setPaper('A4');
        $d->render();
        return $d->output();
    }

    /** Texto do QR de pagamento (texto simples, legível por qualquer leitor). Não é um QR Multicaixa/EMIS. */
    public static function payQrText(object $o, array $pay): string
    {
        return implode("\n", array_filter([
            'MarkSuite - Pagamento ' . $o->reference,
            $pay['bank'] ? 'Banco: ' . $pay['bank'] : '', $pay['holder'] ? 'Titular: ' . $pay['holder'] : '',
            'IBAN: ' . $pay['iban'], 'Valor: ' . number_format((float) $o->total, 2, '.', '') . ' AOA', 'Referencia: ' . $o->reference,
        ]));
    }

    public static function qrSvg(string $text, int $size = 160): string
    {
        $svg = (new \BaconQrCode\Writer(new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle($size, 0), new \BaconQrCode\Renderer\Image\SvgImageBackEnd())))->writeString($text);
        return preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
    }

    /** QR em PNG (data URI) via GD: o Dompdf instalado não desenha SVG (falta o php-svg-lib) e tabelas de células esgotam a memória. '' se o GD não existir. */
    public static function qrPng(string $text, int $cell = 5): string
    {
        if (!function_exists('imagecreate')) return '';
        $m = \BaconQrCode\Encoder\Encoder::encode($text, \BaconQrCode\Common\ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $n = $m->getWidth(); $q = 4; $px = ($n + 2 * $q) * $cell;
        $im = imagecreate($px, $px); $white = imagecolorallocate($im, 255, 255, 255); $black = imagecolorallocate($im, 0, 0, 0);
        for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++)
            if ($m->get($x, $y) === 1) imagefilledrectangle($im, ($x + $q) * $cell, ($y + $q) * $cell, ($x + $q + 1) * $cell - 1, ($y + $q + 1) * $cell - 1, $black);
        ob_start(); imagepng($im); $png = ob_get_clean(); imagedestroy($im);
        return 'data:image/png;base64,' . base64_encode($png);
    }

    /** Proforma (pedido de pagamento) em PDF com QR dos dados de transferência. Sem valor fiscal. */
    public static function proformaPdf(object $o): string
    {
        $items = json_decode($o->items, true) ?: [];
        $iss = Store::issuer(); $pay = Store::payment();
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $kz = fn ($n) => number_format((float) $n, 2, ',', '.') . ' Kz';
        $rows = '';
        foreach (\App\Support\Packs::lines($items, (float) $o->total) as $i) $rows .= '<tr><td>' . $e($i['label']) . ($i['detail'] !== '' ? '<br><span class="mut">' . $e($i['detail']) . '</span>' : '') . '</td><td>1 mês</td><td class="r">' . ($i['price'] !== null ? $kz($i['price']) : '') . '</td></tr>';
        $png = $pay['iban'] !== '' ? self::qrPng(self::payQrText($o, $pay)) : '';
        $qr = $png ? '<img src="' . $png . '" width="150" height="150">' : '';
        $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#111}h1{font-size:20px;margin:0}table{width:100%;border-collapse:collapse;margin-top:14px}'
            . 'th,td{padding:7px 6px;border-bottom:1px solid #ddd;text-align:left}.r{text-align:right}.mut{color:#666;font-size:11px}.box{width:48%;display:inline-block;vertical-align:top}</style></head><body>'
            . '<h1>Proforma / Pedido de pagamento ' . $e($o->reference) . '</h1><p><strong>Documento sem valor fiscal.</strong> ' . $e(SiteModules::FISCAL_NOTE) . '</p><p class="mut">Data: ' . \Carbon\Carbon::parse($o->created_at ?? now())->format('d/m/Y') . '</p>'
            . '<div class="box"><strong>Emitente</strong><br>' . $e($iss['name'] ?: 'MarkSuite') . '<br>' . ($iss['nif'] ? 'NIF: ' . $e($iss['nif']) . '<br>' : '') . $e($iss['address']) . '</div>'
            . '<div class="box"><strong>Cliente</strong><br>' . $e($o->billName) . '<br>NIF: ' . $e($o->billNif) . '<br>' . $e($o->billAddress) . '<br>' . $e($o->billEmail) . '</div>'
            . '<table><tr><th>Descrição</th><th>Período</th><th class="r">Valor</th></tr>' . $rows
            . '<tr><td colspan="2"><strong>Total a pagar</strong></td><td class="r"><strong>' . $kz($o->total) . '</strong></td></tr></table>'
            . '<h3>Dados para transferência</h3><table><tr><td style="border:0;width:60%">Banco: ' . $e($pay['bank']) . '<br>Titular: ' . $e($pay['holder']) . '<br>IBAN: <strong>' . $e($pay['iban']) . '</strong><br>Valor: <strong>' . $kz($o->total) . '</strong><br>Referência (descrição): <strong>' . $e($o->reference) . '</strong>'
            . ($pay['instructions'] ? '<br><span class="mut">' . $e($pay['instructions']) . '</span>' : '') . '</td><td style="border:0" class="r">' . $qr . '</td></tr></table>'
            . '<p class="mut">O QR contém os dados da transferência em texto. Não é um QR Multicaixa. Após pagar, envie o comprovativo pela página de pagamento.</p></body></html>';
        $d = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $d->loadHtml($html, 'UTF-8');
        $d->setPaper('A4');
        $d->render();
        return $d->output();
    }
}
