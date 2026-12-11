<?php

namespace App\Support;

use App\Services\{Ai, Store};
use Illuminate\Support\Facades\DB;

/** Conteúdo comercial da landing page: uma página por módulo. Os nomes e os preços vêm do sistema (Modules / Store). */
class SiteModules
{
    public const FISCAL_NOTE = 'O MarkSuite ainda não está validado pela AGT: os documentos emitidos no sistema e o comprovativo de pagamento da subscrição não têm valor fiscal.';

    public const CATS = ['comercial' => 'Comercial', 'financas' => 'Finanças', 'gestao' => 'Gestão', 'estrategia' => 'Estratégia', 'ia' => 'Automação & IA'];

    /** key => [cat, icon, mock, tag, destaques[[titulo, texto]]] */
    public const DATA = [
        'crm' => ['comercial', 'funnel', 'kanban', 'Do primeiro contacto ao fecho, tudo num funil.', [
            ['Funil por etapas', 'Leads, Qualificação, Proposta, Negociação e Fecho, com o valor de cada etapa à vista.'],
            ['Oportunidades completas', 'Valor, probabilidade e responsável em cada negócio, para saber onde focar a equipa.'],
            ['Mapa de influência', 'Registe os decisores de cada oportunidade e o papel de cada um na decisão.'],
            ['Propostas com IA', 'Gere rascunhos de mensagens e propostas em segundos e ajuste antes de enviar.'],
            ['Avançar ou perder', 'Faça avançar o negócio de etapa ou marque-o como perdido, mantendo o histórico.'],
        ]],
        'prosp' => ['comercial', 'search', 'list', 'Encontre clientes novos sem trabalho manual.', [
            ['Perfil do cliente ideal', 'Descreva o sector e o tipo de empresa que procura.'],
            ['Pesquisa com IA', 'Receba uma lista de empresas-alvo com os dados de contacto encontrados.'],
            ['Proposta personalizada', 'Texto adaptado a cada empresa, pronto em PDF.'],
            ['Envio por email', 'Envie a proposta directamente, com limite diário para proteger a reputação do seu email.'],
            ['Respostas e opt-out', 'Registe quem respondeu e respeite quem pediu para não ser contactado.'],
        ]],
        'proj' => ['gestao', 'folder', 'kanban', 'Projectos no prazo e riscos à vista.', [
            ['Projectos por empresa', 'Responsável, data de início e data de fim de cada projecto.'],
            ['Progresso', 'Acompanhe a percentagem concluída de cada projecto.'],
            ['Indicador de risco', 'Projectos em perigo são escalados automaticamente para a direcção.'],
            ['Tarefas', 'Atribua tarefas com prazo e acompanhe o que está feito.'],
            ['Visão no Centro de Comando', 'O estado dos projectos aparece logo no painel principal.'],
        ]],
        'fin' => ['financas', 'wallet', 'invoice', 'Saiba o que entra, o que sai e o que falta cobrar.', [
            ['Facturas e recibos', 'Veja o que foi emitido, o que foi recebido e o que está em atraso.'],
            ['Movimentos de caixa', 'Registe entradas e saídas e acompanhe o saldo.'],
            ['Fornecedores', 'Ficheiro de fornecedores sempre à mão.'],
            ['Despesas com aprovação', 'Cada despesa passa por aprovação antes de ser paga.'],
            ['Alertas de cobrança', 'Seja avisado antes do vencimento para não perder dinheiro.'],
        ]],
        'fat' => ['financas', 'receipt', 'invoice', 'Facturação pensada para as regras de Angola.', [
            ['10 tipos de documento', 'Factura, pró-forma, nota de crédito, recibo e mais.'],
            ['Verificação de integridade', 'Numeração sequencial com hash encadeado e verificação de adulteração.'],
            ['Impostos tratados', 'IVA, IVA cativo, retenção na fonte e encargos de mora.'],
            ['Envio ao cliente', 'WhatsApp e email, com ligação pública para o cliente ver o documento.'],
            ['Catálogo e clientes', 'Artigos e ficheiro de clientes reutilizáveis em cada documento.'],
            ['Apuramento de IVA', 'Painel de apoio ao apuramento de IVA e às obrigações fiscais.'],
        ]],
        'cont' => ['financas', 'calc', 'ledger', 'Contabilidade organizada, ligada ao resto do sistema.', [
            ['Plano de contas pronto', 'Comece a lançar no primeiro dia, sem configurar nada.'],
            ['Partidas dobradas', 'Lançamentos equilibrados, com possibilidade de estorno.'],
            ['Balancete e razão', 'Consulte o movimento de cada conta quando precisar.'],
            ['DRE e balanço', 'Demonstração de resultados e balanço sempre actualizados.'],
            ['Impostos apurados', 'Apuramento de impostos a partir dos lançamentos.'],
            ['Lançamentos automáticos', 'A facturação gera os lançamentos contabilísticos por si.'],
        ]],
        'pes' => ['gestao', 'users', 'list', 'A sua equipa organizada, com o acesso certo para cada um.', [
            ['Ficha de colaboradores', 'Dados, função e área de cada pessoa.'],
            ['Perfis de acesso', 'Director-Geral, CFO, Comercial, Projectos e Pessoas, cada um com as suas permissões.'],
            ['Carga de trabalho', 'Veja quem está sobrecarregado e receba sugestões de realocação.'],
            ['Equipa no sistema', 'Convide a sua equipa para usar o sistema com o perfil adequado.'],
        ]],
        'ops' => ['gestao', 'gear', 'kanban', 'Processos mapeados, melhorados e acompanhados.', [
            ['Processos registados', 'Documente como a empresa funciona.'],
            ['Melhoria com IA', 'Receba sugestões de melhoria para cada processo.'],
            ['Acções de melhoria', 'Transforme as sugestões em acções com responsável.'],
            ['Acompanhamento', 'Veja o que falta concluir, até estar feito.'],
        ]],
        'decisoes' => ['estrategia', 'check', 'list', 'Cada decisão importante registada e justificada.', [
            ['Pendentes e decididas', 'Todas as decisões num só lugar.'],
            ['Justificação', 'Decida com uma justificação escrita, que fica guardada.'],
            ['Adiar', 'Adie uma decisão para uma data certa, sem a esquecer.'],
            ['Valor e área', 'Cada decisão fica associada ao seu valor e à área da empresa.'],
            ['Ligação à memória', 'Cada decisão tomada passa para a Memória Corporativa.'],
        ]],
        'memoria' => ['estrategia', 'bulb', 'list', 'A empresa que aprende com as suas decisões.', [
            ['Registo automático', 'As decisões tomadas entram sozinhas no histórico.'],
            ['Contexto e razão', 'Fica guardado porque se decidiu o que se decidiu.'],
            ['Esperado vs. real', 'Compare o resultado esperado com o que aconteceu.'],
            ['Estado da avaliação', 'Saiba que decisões já foram avaliadas e quais ainda não.'],
        ]],
        'estr' => ['estrategia', 'target', 'chart', 'Objectivos claros e resultados medidos (OKR).', [
            ['Objectivos', 'Defina onde a empresa quer chegar.'],
            ['Resultados-chave', 'Cada objectivo com resultados mensuráveis.'],
            ['Progresso', 'Actualize o avanço de cada resultado-chave.'],
            ['Visão global', 'Veja de relance o avanço dos objectivos.'],
        ]],
        'bi' => ['estrategia', 'bars', 'chart', 'Relatórios prontos para ler e mostrar à direcção.', [
            ['Painéis consolidados', 'Projectos, oportunidades, equipa e decisões num só relatório.'],
            ['Saúde do negócio', 'Indicadores que mostram como a empresa está.'],
            ['Resumo executivo', 'Pronto para as reuniões de direcção.'],
        ]],
        'analise' => ['estrategia', 'activity', 'chart', 'Os números acompanhados todos os dias.', [
            ['KPIs diários', 'Indicadores capturados automaticamente todos os dias.'],
            ['Histórico', 'Veja a evolução ao longo do tempo.'],
            ['Alertas', 'Seja avisado quando algo foge ao normal.'],
            ['Análise por área', 'Entenda o desempenho de cada área.'],
            ['Insights com IA', 'Leitura automática dos números, em linguagem simples.'],
        ]],
        'ia' => ['ia', 'bot', 'chat', 'Automatiza o repetitivo e responde sobre o seu negócio.', [
            ['Follow-up de propostas', 'Propostas sem resposta são acompanhadas automaticamente.'],
            ['Alerta de cobrança', 'Aviso antes do vencimento das facturas.'],
            ['Relatório diário', 'Um resumo executivo todas as manhãs.'],
            ['Escalonamento', 'Projectos em risco sobem para a direcção sem ninguém ter de lembrar.'],
            ['Assistente de IA', 'Pergunte sobre os seus dados e receba respostas.'],
            ['Você controla', 'Ligue ou desligue cada automação quando quiser.'],
        ]],
        'uni' => ['gestao', 'cap', 'list', 'Formação da equipa dentro do próprio sistema.', [
            ['Catálogo de cursos', 'Organize a formação da empresa num só lugar.'],
            ['Inscrições', 'Inscreva os colaboradores nos cursos.'],
            ['Taxa de conclusão', 'Veja a taxa média de conclusão de cada curso.'],
        ]],
    ];

    /** Caminhos SVG (24x24, traço) dos ícones. */
    public const ICONS = [
        'funnel' => 'M3 4h18l-7 8v6l-4 2v-8z',
        'search' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM21 21l-4.3-4.3',
        'folder' => 'M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z',
        'wallet' => 'M3 7h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 7l2-3h12M16 14h2',
        'receipt' => 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6',
        'calc' => 'M5 3h14v18H5zM8 7h8M8 12h2M14 12h2M8 16h2M14 16h2',
        'users' => 'M16 20v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM21 20v-1a4 4 0 0 0-3-3.9M16 4.1a3.5 3.5 0 0 1 0 6.8',
        'gear' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19 12a7 7 0 0 0-.1-1.2l2-1.5-2-3.4-2.3.9a7 7 0 0 0-2-1.2L14 3h-4l-.6 2.6a7 7 0 0 0-2 1.2l-2.3-.9-2 3.4 2 1.5A7 7 0 0 0 5 12c0 .4 0 .8.1 1.2l-2 1.5 2 3.4 2.3-.9c.6.5 1.3.9 2 1.2L10 21h4l.6-2.6c.7-.3 1.4-.7 2-1.2l2.3.9 2-3.4-2-1.5c.1-.4.1-.8.1-1.2z',
        'check' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM8 12l3 3 5-6',
        'bulb' => 'M9 18h6M10 21h4M12 3a6 6 0 0 0-4 10.5c.7.7 1 1.5 1 2.5h6c0-1 .3-1.8 1-2.5A6 6 0 0 0 12 3z',
        'target' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10zM12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2z',
        'bars' => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
        'activity' => 'M22 12h-4l-3 9L9 3l-3 9H2',
        'bot' => 'M12 8V4M8 4h8M5 8h14a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2zM9 13v1M15 13v1',
        'cap' => 'M2 9l10-5 10 5-10 5zM6 11.5V16c0 1.5 3 3 6 3s6-1.5 6-3v-4.5',
    ];

    public const FAQ = [
        ['Posso comprar só um módulo?', 'Sim. Cada módulo é vendido em separado: escolhe só o que precisa e acrescenta outros quando quiser.'],
        ['Como é o pagamento?', 'Por transferência bancária (IBAN). Escolhe os módulos, preenche os dados da empresa e mostramos-lhe os dados da conta. Faz a transferência e envia o comprovativo na mesma página.'],
        ['A subscrição é mensal?', 'Sim. Cada pagamento activa o módulo por 1 mês. Avisamos por email antes de terminar para renovar sem interrupções.'],
        ['Quando posso entrar no sistema?', 'Assim que confirmarmos a sua transferência. Os dados de acesso (utilizador e palavra-passe temporária) são enviados para o seu email logo ao finalizar a compra, mas o acesso só é libertado depois da confirmação do pagamento.'],
        ['Recebo factura?', 'Recebe um comprovativo de pagamento em PDF por email, assim que confirmamos a transferência.'],
        ['Os dados da minha empresa ficam separados das outras?', 'Sim. Cada empresa tem o seu espaço isolado, e só os utilizadores dela têm acesso.'],
        ['E se eu não renovar?', 'O módulo é bloqueado no fim do período e os seus dados ficam guardados. Basta renovar para voltar a usar.'],
    ];

    public const BASE = [['Centro de Comando', 'O painel com o resumo da empresa.'], ['Empresas', 'Os dados das empresas que gere.'], ['Configurações', 'Utilizadores, IVA e dados da empresa.'], ['Tutorial', 'Vídeos e passos para começar.'], ['Monitorização', 'Actividade e erros do sistema (Director-Geral).']];

    /** Textos editáveis da landing (guardados em platform_settings com prefixo site_). */
    public const TEXTS = [
        'hero_title' => ['Título do topo (início)', 'Traga toda a operação para'],
        'hero_grad' => ['Título do topo (parte colorida)', 'o mesmo sistema.'],
        'hero_sub' => ['Texto do topo', 'A MarkSuite liga vendas, finanças, projectos, pessoas, operações e estratégia numa única plataforma. Comece pelos módulos de que precisa e amplie a cobertura à medida que a empresa cresce.'],
        'closing_title' => ['Título do fecho', 'Faça a empresa trabalhar como um sistema.'],
        'closing_sub' => ['Texto do fecho', 'Escolha os módulos de que precisa, ligue as áreas essenciais e construa uma operação mais organizada com a MarkSuite.'],
    ];

    public static function text(string $key): string
    {
        $v = DB::table('platform_settings')->where('key', 'site_' . $key)->value('value');
        return ($v !== null && trim($v) !== '') ? $v : self::TEXTS[$key][1];
    }

    /** Perguntas frequentes: as editadas no painel ou, na falta, as originais. */
    public static function faq(): array
    {
        $raw = DB::table('platform_settings')->where('key', 'site_faq')->value('value');
        $list = $raw ? json_decode($raw, true) : null;
        return is_array($list) ? $list : self::FAQ;
    }

    /** Imagens do topo da página (module nulo). */
    public static function heroImages(): array
    {
        return DB::table('site_images')->whereNull('module')->orderBy('id')->limit(3)->get()->all();
    }

    /** Módulos já com preço, personalizações e imagens. Por omissão só os visíveis. */
    public static function all(bool $withHidden = false): array
    {
        $prices = Store::prices();
        $ov = DB::table('site_modules')->get()->keyBy('module');
        $imgs = DB::table('site_images')->whereNotNull('module')->orderBy('id')->get()->groupBy('module');
        $out = [];
        foreach (Modules::CATALOG as $k => $name) {
            if (in_array($k, Modules::hidden(), true)) continue; // escondido de todo o sistema (nem o super admin o edita até ser reactivado)
            [$cat, $icon, $mock, $tag, $items] = self::DATA[$k];
            $o = $ov[$k] ?? null;
            $visible = !$o || (bool) $o->visible;
            if (!$visible && !$withHidden) continue;
            if ($o && $o->tag !== null && trim($o->tag) !== '') $tag = $o->tag;
            $custom = $o && $o->items !== null ? json_decode($o->items, true) : null;
            if (is_array($custom)) $items = $custom;
            $price = $prices[$k] ?? null;
            $soon = false;
            if (!Ai::configured()) {
                if (!is_array($custom)) $items = array_values(array_filter($items, fn ($i) => !preg_match('/\bIA\b/u', $i[0])));
                if ($k === 'ia' && (!$o || trim((string) $o->tag) === '')) $tag = 'Automatiza o trabalho repetitivo.';
            }
            if (!Store::available($k)) { $soon = true; $price = null; }
            $out[$k] = ['key' => $k, 'name' => $name, 'cat' => $cat, 'catName' => self::CATS[$cat], 'icon' => $icon, 'mock' => $mock, 'tag' => $tag, 'items' => $items,
                'price' => $price, 'soon' => $soon, 'visible' => $visible, 'customized' => (bool) $o, 'images' => ($imgs[$k] ?? collect())->all()];
        }
        return $out;
    }
}
