<?php

namespace App\Services\WhatsApp;

/**
 * MODO HÍBRIDO: antes de chamar a IA, o agente tenta responder com menu, botões e perguntas frequentes (resources/agent/faq.json).
 * O que for conhecido sai daqui, sem custo e sem risco de a IA inventar. Só o texto livre que nenhuma regra apanha vai para o modelo.
 *
 * As mensagens devolvidas já estão no formato da WhatsApp Cloud API (sem "messaging_product" nem "to").
 * route() devolve: null (a IA responde) | ['items' => [...]] | ['ai' => 'texto para a IA'] | ['team' => true] (passar à equipa, sem IA).
 */
class Router
{
    public const MAX_WORDS = 14; // mensagens longas e pessoais vão para a IA
    private const BTN = ['menu' => 'Menu principal', 'preco' => 'Ver preços', 'teste' => 'Testar 7 dias', 'pagamento' => 'Como pagar', 'equipa' => 'Falar com a equipa', 'agt' => 'Facturação e AGT'];
    private const DEFAULT_BTNS = ['menu', 'preco', 'equipa'];
    private const PLAN_NAMES = ['start' => 'Start', 'business' => 'Business', 'enterprise' => 'Enterprise'];

    private static ?array $index = null;

    // ------------------------------------------------------------ utilitários
    /** minúsculas, sem acentos nem pontuação: "Facturação?" → "facturacao" */
    public static function norm(?string $t): string
    {
        $t = mb_strtolower((string) $t, 'UTF-8');
        $t = strtr($t, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
        ]);
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $t));
    }

    private static function has(string $n, string $kw): bool { return str_contains(" $n ", " $kw "); }
    private static function kz(int|float $v): string { return number_format((float) $v, 0, ',', '.') . ' Kz'; }
    private static function cut(string $s, int $n): string { return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1) . '…' : $s; }

    // ------------------------------------------------------------ construtores de mensagens (formato da WhatsApp Cloud API)
    public static function text(string $t): array
    {
        return ['type' => 'text', 'text' => ['body' => $t, 'preview_url' => true]];
    }

    /** Até 3 botões de resposta; título até 20 caracteres. @param array<int, array{0:string,1:string}> $btns */
    public static function buttons(string $body, array $btns): array
    {
        return ['type' => 'interactive', 'interactive' => ['type' => 'button', 'body' => ['text' => self::cut($body, 1024)],
            'action' => ['buttons' => array_map(fn ($b) => ['type' => 'reply', 'reply' => ['id' => $b[0], 'title' => self::cut($b[1], 20)]], array_slice($btns, 0, 3))]]];
    }

    /** Lista até 10 itens; título até 24 e descrição até 72 caracteres. @param array<int, array{0:string,1:string,2?:string}> $rows */
    public static function listMsg(string $body, string $label, array $rows, string $section = 'Opções'): array
    {
        $rows = array_map(fn ($r) => ['id' => $r[0], 'title' => self::cut($r[1], 24)] + (isset($r[2]) && $r[2] !== '' ? ['description' => self::cut($r[2], 72)] : []), array_slice($rows, 0, 10));
        return ['type' => 'interactive', 'interactive' => ['type' => 'list', 'body' => ['text' => self::cut($body, 1024)],
            'action' => ['button' => self::cut($label, 20), 'sections' => [['title' => self::cut($section, 24), 'rows' => $rows]]]]];
    }

    private static function btns(array $ids): array
    {
        return array_map(fn ($id) => [$id, self::BTN[$id] ?? $id], $ids);
    }

    // ------------------------------------------------------------ conteúdo
    public static function menu(bool $welcome = false): array
    {
        return self::listMsg($welcome ? Content::faq()['boas_vindas'] : 'Escolha uma opção:', 'Ver opções', [
            ['preco', 'Preços e planos', 'Start, Business e Enterprise'],
            ['modulos', 'Módulos', 'Os 15 módulos do sistema'],
            ['teste', 'Teste grátis 7 dias', 'Sem cartão, sem compromisso'],
            ['pagamento', 'Como pagar', 'Transferência por IBAN'],
            ['agt', 'Facturação e AGT', 'Estado da certificação'],
            ['seguranca', 'Segurança dos dados', 'Isolamento e protecção'],
            ['equipa', 'Falar com a equipa', 'Um colega continua consigo'],
        ]);
    }

    public static function priceText(): string
    {
        [$s, $b, $e] = Content::kb()['precos']['planos'];
        return "*Preços* (Kz por mês)\n\n• *{$s['nome']}* ({$s['modulos']} módulos): *" . self::kz($s['preco']) . "*, com {$s['inclui']}\n"
            . "• *{$b['nome']}* ({$b['modulos']} módulos): *" . self::kz($b['preco']) . "*\n"
            . "• *{$e['nome']}* ({$e['modulos']} módulos, todos): *" . self::kz($e['preco']) . "*\n\n"
            . 'Teste grátis de 7 dias, sem cartão. Sobre IVA ou uma proposta à medida, um colega confirma.';
    }

    public static function moduleText(array $m): string
    {
        $faq = Content::faq();
        $order = array_keys(self::PLAN_NAMES);
        $first = 0;
        foreach ($order as $i => $k) { if (in_array($m['id'], $faq['planos'][$k] ?? [], true)) { $first = $i; break; } }
        $prices = [];
        foreach (Content::kb()['precos']['planos'] as $p) $prices[$p['nome']] = $p['preco'];
        $incl = implode(', ', array_map(fn ($k) => self::PLAN_NAMES[$k] . ' (' . self::kz($prices[self::PLAN_NAMES[$k]] ?? 0) . ')', array_slice($order, $first)));
        $pontos = implode("\n", array_map(fn ($x) => '• ' . $x, $m['pontos']));
        return "*{$m['nome']}*\n_{$m['tag']}_\n\n$pontos" . (!empty($m['nota']) ? "\n\n{$m['nota']}" : '') . "\n\n💰 Incluído nos planos $incl.";
    }

    private static function fill(string $t): string { return str_replace('{site}', Content::site(), $t); }

    // ------------------------------------------------------------ resposta a uma escolha (botão/lista) ou a uma pergunta reconhecida
    private static function answer(string $id, bool $ai): ?array
    {
        $faq = Content::faq();
        $idx = self::idx();
        if ($id === 'menu') return ['items' => [self::menu()]];
        if ($id === 'equipa') return self::team($ai);
        if (str_starts_with($id, 'cat:')) {
            $c = collect($faq['categorias'])->firstWhere('id', substr($id, 4));
            if (!$c) return ['items' => [self::menu()]];
            $rows = array_map(fn ($k) => ["mod:$k", $idx['mods'][$k]['nome'], $idx['mods'][$k]['tag']], $c['modulos']);
            $rows[] = ['menu', 'Voltar ao menu'];
            return ['items' => [self::listMsg("Módulos de *{$c['nome']}*:", 'Ver módulos', $rows, $c['nome'])]];
        }
        $mid = str_starts_with($id, 'mod:') ? substr($id, 4) : $id;
        if (isset($idx['mods'][$mid])) return ['items' => [self::buttons(self::moduleText($idx['mods'][$mid]), self::btns(['teste', 'preco', 'menu']))]];
        $e = $idx['entries'][$id] ?? null;
        if (!$e) return null;
        $acao = $e['acao'] ?? null;
        if ($acao === 'categorias') {
            $rows = array_map(fn ($c) => ["cat:{$c['id']}", $c['nome'], $c['desc']], $faq['categorias']);
            $rows[] = ['menu', 'Voltar ao menu'];
            return ['items' => [self::listMsg($e['resposta'], 'Escolher área', $rows, 'Áreas')]];
        }
        if ($acao === 'precos') return ['items' => [self::buttons(self::priceText(), self::btns($e['botoes'] ?? self::DEFAULT_BTNS))]];
        if (($e['resposta'] ?? null) === null) return ['items' => [self::buttons($faq['pendente'], self::btns(['equipa', 'menu']))]];
        return ['items' => [self::buttons(self::fill($e['resposta']), self::btns($e['botoes'] ?? self::DEFAULT_BTNS))]];
    }

    /** Com IA: ela recolhe os dados e faz o cadastro. Sem IA: o Handler regista o lead e avisa a equipa já. */
    private static function team(bool $ai): array
    {
        return $ai ? ['ai' => 'Quero falar com a equipa.'] : ['team' => true];
    }

    /** Índices de pesquisa (calculados uma vez). */
    private static function idx(): array
    {
        if (self::$index) return self::$index;
        $faq = Content::faq();
        $mods = $entries = $keys = [];
        foreach ($faq['modulos'] as $m) {
            $mods[$m['id']] = $m;
            $keys[] = ['id' => $m['id'], 'mod' => true, 'kws' => array_map([self::class, 'norm'], $m['palavras'])];
        }
        foreach ($faq['faq'] as $e) {
            $entries[$e['id']] = $e;
            $keys[] = ['id' => $e['id'], 'mod' => false, 'kws' => array_map([self::class, 'norm'], $e['palavras'] ?? [])];
        }
        return self::$index = ['mods' => $mods, 'entries' => $entries, 'keys' => $keys,
            'team' => array_map([self::class, 'norm'], $faq['equipa_palavras']), 'greet' => array_map([self::class, 'norm'], $faq['saudacoes'])];
    }

    // ------------------------------------------------------------ reconhecimento de texto livre
    /** `$choice` é o id de um botão ou item de lista tocado pelo cliente. */
    public static function route(?string $rawText, ?string $choice, bool $aiAvailable): ?array
    {
        if ($choice !== null && $choice !== '') { $r = self::answer($choice, $aiAvailable); if ($r) return $r; }
        $n = self::norm($rawText);
        if ($n === '') return null;
        $words = count(explode(' ', $n));
        $idx = self::idx();
        $greet = $idx['greet'];
        if (in_array($n, $greet, true) || ($words <= 3 && collect($greet)->contains(fn ($g) => str_starts_with($n, $g . ' ')))) return ['items' => [self::menu(true)]];
        if ($words > self::MAX_WORDS) return null;
        if (collect($idx['team'])->contains(fn ($k) => self::has($n, $k))) return self::team($aiAvailable);

        $hits = [];
        foreach ($idx['keys'] as $k) {
            $found = collect($k['kws'])->filter(fn ($kw) => $kw !== '' && self::has($n, $kw))->sortByDesc(fn ($kw) => strlen($kw))->first();
            if ($found !== null) $hits[] = ['id' => $k['id'], 'mod' => $k['mod'], 'len' => strlen($found)];
        }
        if (count(array_filter($hits, fn ($h) => $h['mod'])) >= 2) return null; // vários módulos na mesma frase: a IA organiza a resposta
        usort($hits, fn ($a, $b) => $b['len'] <=> $a['len']);
        if (count($hits) > 1 && $hits[0]['len'] === $hits[1]['len']) return null; // empate: a IA decide
        if ($hits) return self::answer($hits[0]['id'], $aiAvailable);
        if ($words <= 12 && collect($greet)->contains(fn ($g) => self::has($n, $g))) return ['items' => [self::menu(true)]]; // "olá, queria mais informações"
        return null;
    }

    /** Sem IA e sem regra: não deixa o cliente sem resposta. */
    public static function fallbackItems(): array
    {
        $rows = array_map(fn ($r) => [$r['id'], $r['title'], $r['description'] ?? ''], self::menu()['interactive']['action']['sections'][0]['rows']);
        return [self::listMsg(Content::faq()['sem_resposta'], 'Ver opções', $rows)];
    }
}
