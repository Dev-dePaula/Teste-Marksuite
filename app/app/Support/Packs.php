<?php

namespace App\Support;

use App\Services\Store;

/**
 * Pacotes fechados (a única forma de venda): preço fixo mensal por pacote, sem preço por módulo.
 * Os módulos escondidos (Modules::hidden()) e os que ainda não se podem vender (Store::available) ficam de fora.
 * A encomenda guarda um item por módulo (para activar/renovar como sempre), marcado com o pacote e sem preço; o total é o do pacote.
 */
class Packs
{
    /** chave => [nome, letra, cor, descrição, preço Kz/mês, módulos (null = todos os disponíveis), destaque] */
    public const LIST = [
        'start' => ['Start', 'S', 'blue', 'Para estruturar as áreas essenciais e substituir controlos dispersos.', 79950,
            ['crm', 'fat', 'fin', 'proj', 'pes'], false],
        'business' => ['Business', 'B', 'blue', 'Para empresas que querem ligar as principais áreas operacionais.', 159900,
            ['crm', 'fat', 'fin', 'cont', 'proj', 'pes', 'ops', 'decisoes', 'bi', 'analise'], true],
        'enterprise' => ['Enterprise', 'E', 'purple', 'Para uma cobertura completa, incluindo estratégia, inteligência e automação.', 239850, null, false],
    ];

    public static function keys(): array { return array_keys(self::LIST); }

    /** Módulos que o pacote entrega hoje (visíveis e à venda). */
    public static function modules(string $key): array
    {
        $def = self::LIST[$key][5];
        $list = $def === null ? Modules::visible() : array_values(array_intersect($def, Modules::visible()));
        return array_values(array_filter($list, fn ($k) => Store::available($k)));
    }

    /** @return array{key:string,name:string,letter:string,color:string,desc:string,price:float,feat:bool,modules:array<int,array{key:string,label:string}>}|null */
    public static function get(string $key): ?array
    {
        if (!isset(self::LIST[$key])) return null;
        [$name, $letter, $color, $desc, $price, , $feat] = self::LIST[$key];
        $mods = array_map(fn ($k) => ['key' => $k, 'label' => Modules::CATALOG[$k]], self::modules($key));
        return compact('key', 'name', 'letter', 'color', 'desc', 'feat') + ['price' => (float) $price, 'modules' => $mods];
    }

    public static function all(): array
    {
        return array_values(array_filter(array_map([self::class, 'get'], self::keys()), fn ($p) => count($p['modules']) > 0));
    }

    /** Itens da encomenda: um por módulo (sem preço), marcados com o pacote. */
    public static function items(string $key, array $renew = []): array
    {
        $p = self::get($key);
        return array_map(fn ($m) => ['module' => $m['key'], 'label' => $m['label'], 'price' => null, 'pack' => $key, 'packName' => $p['name'],
            'renew' => in_array($m['key'], $renew, true)], $p['modules']);
    }

    /**
     * Linhas para mostrar uma encomenda (comprovativo, proforma, página de pagamento, super admin): uma linha por pacote, com o total;
     * encomendas antigas (por módulo) continuam a mostrar módulo e preço.
     * @return array<int,array{label:string,detail:string,price:?float,until:?string}>
     */
    public static function lines(array $items, float $total): array
    {
        $packs = []; $out = [];
        foreach ($items as $i) {
            if (!empty($i['pack'])) { $packs[$i['pack']][] = $i; continue; }
            $out[] = ['label' => $i['label'], 'detail' => '', 'price' => isset($i['price']) ? (float) $i['price'] : null, 'until' => $i['until'] ?? null];
        }
        $legacy = array_sum(array_map(fn ($l) => $l['price'] ?? 0, $out));
        foreach ($packs as $group) {
            $out[] = ['label' => 'Pacote ' . ($group[0]['packName'] ?? ucfirst($group[0]['pack'])), 'detail' => implode(', ', array_column($group, 'label')),
                'price' => count($packs) === 1 ? $total - $legacy : null, 'until' => $group[0]['until'] ?? null];
        }
        return $out;
    }

    /** Nome curto da encomenda: "Pacote Business" ou a lista de módulos (encomendas antigas). */
    public static function summary(array $items): string
    {
        return implode(' · ', array_map(fn ($l) => $l['label'], self::lines($items, 0)));
    }
}
