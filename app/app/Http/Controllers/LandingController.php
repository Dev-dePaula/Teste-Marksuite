<?php

namespace App\Http\Controllers;

use App\Support\SiteModules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Landing page pública (em /home): vitrine dos módulos, uma página por módulo, carrinho e compra. */
class LandingController extends Controller
{
    public function home()
    {
        return view('site.home', ['mods' => SiteModules::all(), 'cats' => SiteModules::CATS, 'faq' => SiteModules::faq(), 'base' => SiteModules::BASE,
            'hero' => SiteModules::heroImages(), 't' => fn (string $k) => SiteModules::text($k)]);
    }

    public function module(string $slug)
    {
        $mods = SiteModules::all();
        abort_unless(isset($mods[$slug]), 404);
        return view('site.module', ['m' => $mods[$slug], 'mods' => $mods, 'base' => SiteModules::BASE]);
    }

    /** Carrinho + dados da empresa + pagar, tudo numa página pública (sem entrar no sistema). */
    public function checkout()
    {
        // Só pacotes fechados: preço do pacote e lista de módulos (sem preço por módulo)
        $packs = collect(\App\Support\Packs::all())->mapWithKeys(fn ($p) => [$p['key'] => ['name' => $p['name'], 'price' => $p['price'], 'mods' => array_column($p['modules'], 'label')]])->all();
        return view('site.checkout', ['mods' => SiteModules::all(), 'packs' => $packs]);
    }

    /** Teste grátis: formulário de cadastro da empresa. */
    public function trial()
    {
        return view('site.trial', ['mods' => SiteModules::all()]);
    }

    /** Passo final: dados de pagamento por IBAN e envio do comprovativo. Acede-se só com o link (token) enviado por email. */
    public function payment(string $token)
    {
        $o = DB::table('module_orders')->where('payTokenHash', hash('sha256', $token))->first() ?? abort(404);
        return view('site.payment', ['mods' => SiteModules::all(), 'o' => $o, 'items' => json_decode($o->items, true) ?: [], 'pay' => \App\Services\Store::payment(),
            'token' => $token, 'hasProof' => (bool) $o->proofPath,
            'qr' => ($pay = \App\Services\Store::payment())['iban'] !== '' ? \App\Services\Invoice::qrSvg(\App\Services\Invoice::payQrText($o, $pay), 168) : '']);
    }

    /** Proforma em PDF (com QR dos dados de transferência) para encomendas ainda por pagar. Acesso só com o token. */
    public function proforma(string $token)
    {
        $o = DB::table('module_orders')->where('payTokenHash', hash('sha256', $token))->first() ?? abort(404);
        abort_unless(in_array($o->status, ['PENDENTE', 'COMPROVATIVO'], true), 404);
        return response(\App\Services\Invoice::proformaPdf($o), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="proforma-' . $o->reference . '.pdf"', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Imagem enviada pelo super admin (ficam fora da pasta pública; servidas só como imagem). */
    public function image(int $id)
    {
        $img = DB::table('site_images')->find($id) ?? abort(404);
        abort_unless(Storage::disk('local')->exists($img->path), 404);
        return response()->file(Storage::disk('local')->path($img->path), ['Content-Type' => $img->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=604800']);
    }

    public function sitemap()
    {
        $urls = array_merge([url('/home'), url('/home/termos'), url('/home/privacidade')], array_map(fn ($k) => url('/home/' . $k), array_keys(SiteModules::all())));
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . implode('', array_map(fn ($u) => '<url><loc>' . e($u) . '</loc></url>', $urls)) . '</urlset>';
        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
