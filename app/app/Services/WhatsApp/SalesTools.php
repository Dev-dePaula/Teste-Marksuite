<?php

namespace App\Services\WhatsApp;

use App\Models\WaSession;

/** Ferramentas (function calling) do agente de vendas: catálogo, base de vendas, cadastro do lead e passagem à equipa. */
class SalesTools
{
    private const PLANS = ['start', 'business', 'enterprise'];
    private const URGENCIA = ['agora', 'este_mes', 'a_pesquisar'];

    private static function obj(array $properties, array $required = []): array
    {
        return ['type' => 'object', 'properties' => $properties] + ($required ? ['required' => $required] : []);
    }

    /** Declarações no formato do Gemini (functionDeclarations). */
    public static function declarations(): array
    {
        $S = ['type' => 'string'];
        return [
            ['name' => 'search_modules', 'description' => 'Busca módulos do MarkSuite por texto. Sem filtro devolve todos.', 'parameters' => self::obj(['query' => $S])],
            ['name' => 'show_modules', 'description' => 'Envia ao cliente os cartões dos módulos indicados (ids).', 'parameters' => self::obj(['ids' => ['type' => 'array', 'items' => $S]], ['ids'])],
            ['name' => 'sales_kb', 'description' => 'Base de vendas oficial: diferenciais, limites honestos, respostas a objecções, perguntas de descoberta e foco por perfil de cliente. Consulte ANTES de falar de vantagens, comparações, segurança, AGT ou preço (tópico precos).',
                'parameters' => self::obj(['topic' => ['type' => 'string', 'enum' => ['diferenciais', 'objecoes', 'descoberta', 'segmentos', 'limites', 'precos']]], ['topic'])],
            ['name' => 'save_lead', 'description' => 'Grava/actualiza o cadastro do prospect (pode chamar várias vezes à medida que sabe mais). Valida e-mail, NIF/BI e consentimento; se houver erro, devolve quais campos corrigir. Devolve a pontuação do lead.',
                'parameters' => self::obj([
                    'name' => $S, 'company' => ['type' => 'string', 'description' => 'nome da empresa'], 'nif' => ['type' => 'string', 'description' => 'NIF (10 dígitos), opcional'], 'email' => $S,
                    'phone' => ['type' => 'string', 'description' => 'só se o cliente der outro número; omita para usar o do WhatsApp'], 'role' => ['type' => 'string', 'description' => 'cargo'],
                    'users' => ['type' => 'integer', 'description' => 'nº aproximado de utilizadores'], 'interests' => ['type' => 'array', 'items' => $S, 'description' => 'ids dos módulos de interesse'],
                    'dor' => ['type' => 'string', 'description' => 'principal problema que quer resolver, nas palavras do cliente'], 'sistema_atual' => ['type' => 'string', 'description' => 'o que usa hoje (Excel, outro sistema...)'],
                    'decisor' => ['type' => 'boolean', 'description' => 'true se é quem decide a compra'], 'urgencia' => ['type' => 'string', 'enum' => self::URGENCIA],
                    'plan_interest' => ['type' => 'string', 'enum' => self::PLANS], 'message' => $S, 'consent' => ['type' => 'boolean', 'description' => 'true só se o cliente aceitou ser contactado e o tratamento dos dados'],
                ], ['name', 'company', 'email', 'consent'])],
            ['name' => 'handoff_to_human', 'description' => 'Passa a conversa a uma pessoa da equipa. Use no FECHO (quer contratar / começar o teste / ver proposta / pedir preço / marcar demonstração), se pedir para falar com uma pessoa, ou se reclamar. Exige save_lead feito. Depois disto você deixa de responder.',
                'parameters' => self::obj([
                    'motivo' => ['type' => 'string', 'enum' => ['fecho', 'preco', 'demonstracao', 'pedido_cliente', 'suporte']],
                    'resumo' => ['type' => 'string', 'description' => 'resumo curto para a equipa: dor, o que mais gostou, objecções, prazo, próximo passo combinado'],
                ], ['motivo', 'resumo'])],
        ];
    }

    /**
     * Executa uma ferramenta. Cartões de módulos vão para $items (saem depois do texto da IA).
     * @param array<int, array> $items
     */
    public static function run(WaSession $s, string $name, array $input, array &$items): array
    {
        $phone = $s->phone;
        if ($name === 'search_modules') {
            $q = mb_strtolower((string) ($input['query'] ?? ''));
            $mods = array_values(array_filter(Content::modules(), fn ($m) => $q === '' || str_contains(mb_strtolower($m['name'] . $m['description'] . $m['category']), $q)));
            return ['modulos' => $mods];
        }
        if ($name === 'show_modules') {
            $all = collect(Content::modules())->keyBy('id');
            foreach ((array) ($input['ids'] ?? []) as $id) {
                $m = $all[$id] ?? null;
                if (!$m) continue;
                $items[] = Router::text("*{$m['name']}*\n{$m['description']}\n👍 " . implode(' · ', $m['pros']) . (!empty($m['cons']) ? "\n👎 " . implode(' · ', $m['cons']) : ''));
            }
            return ['result' => 'Cartões enviados ao cliente.'];
        }
        if ($name === 'sales_kb') {
            $topic = (string) ($input['topic'] ?? '');
            $key = $topic === 'limites' ? 'limites_honestos' : $topic;
            $kb = Content::kb();
            return isset($kb[$key]) ? [$topic => $kb[$key]] : ['error' => 'tópico desconhecido'];
        }
        if ($name === 'save_lead') return Leads::save($phone, $input, $s->ad);
        if ($name === 'handoff_to_human') {
            $out = Leads::handoff($phone, (string) ($input['motivo'] ?? 'fecho'), (string) ($input['resumo'] ?? ''));
            if (!isset($out['error'])) $s->handoff = true; // o Handler grava a sessão no fim
            return $out;
        }
        return ['error' => 'ferramenta desconhecida'];
    }
}
