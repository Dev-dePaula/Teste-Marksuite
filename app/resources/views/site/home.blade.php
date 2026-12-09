@php
  $icon = fn ($n) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . \App\Support\SiteModules::ICONS[$n] . '"/></svg>';
  $kz = fn ($p) => number_format($p, 0, ',', '.') . ' Kz';
  $n = count($mods);
  $ai = \App\Services\Ai::configured();
  $colors = ['comercial' => 'orange', 'financas' => 'green', 'gestao' => 'blue', 'estrategia' => 'purple', 'ia' => 'purple'];
  $buyable = collect($mods)->filter(fn ($m) => $m['price'] && !$m['soon']);
  $minPrice = $buyable->min('price');
  $uniform = $buyable->pluck('price')->unique()->count() === 1;
  $shot = function ($m) use ($ai) {
      if ($m['soon']) return null;
      if (count($m['images'])) return '/home-img/' . $m['images'][0]->id;
      return ($ai || $m['key'] !== 'ia') && is_file(public_path('site/mods/' . $m['key'] . '.jpg')) ? '/site/mods/' . $m['key'] . '.jpg' : null;
  };
  // grupos da secção "Produtos" (Automação & IA fica com Estratégia, como no desenho)
  $groups = [
    ['comercial', '01', 'orange', 'Vendas e crescimento', 'Organize contactos, oportunidades e prospecção para transformar actividade comercial em pipeline visível e acompanhável.', ['comercial']],
    ['financas', '02', 'green', 'Finanças e controlo', 'Centralize movimentos, cobranças, facturação e informação contabilística com uma leitura mais clara da posição financeira.', ['financas']],
    ['gestao', '03', 'blue', 'Gestão e execução', 'Dê estrutura a projectos, pessoas e operações para saber quem faz o quê, quando e com que nível de execução.', ['gestao']],
    ['estrategia', '04', 'purple', 'Estratégia e inteligência', 'Ligue decisões, conhecimento, objectivos e indicadores para que a direcção acompanhe prioridades e resultados com contexto.', ['estrategia', 'ia']],
  ];
  $areas = collect($groups)->filter(fn ($g) => collect($mods)->contains(fn ($m) => in_array($m['cat'], $g[5])))->count();
  // pacotes sugeridos: juntam ao carrinho módulos reais, ao preço de cada um
  $presetDefs = [
    ['Start', 'S', 'blue', 'Para estruturar as áreas essenciais e substituir controlos dispersos.', ['crm', 'fat', 'fin', 'proj', 'pes'], false],
    ['Business', 'B', 'blue', 'Para empresas que querem ligar as principais áreas operacionais.', ['crm', 'fat', 'fin', 'cont', 'proj', 'pes', 'ops', 'decisoes', 'bi', 'analise'], true],
    ['Enterprise', 'E', 'purple', 'Para uma cobertura completa, incluindo estratégia, inteligência e automação.', null, false],
  ];
  $plans = [];
  foreach ($presetDefs as [$pn, $pl, $pc, $pd, $keys, $feat]) {
    $sel = $keys === null ? $buyable->all() : array_values(array_filter(array_map(fn ($k) => $buyable[$k] ?? null, $keys)));
    if (!count($sel)) continue;
    $sig = collect($sel)->pluck('key')->sort()->implode(',');
    if (in_array($sig, array_column($plans, 'sig'))) continue; // pacote igual a outro já mostrado
    $plans[] = ['sig' => $sig, 'name' => $pn, 'letter' => $pl, 'color' => $pc, 'desc' => $pd, 'mods' => $sel, 'feat' => $feat, 'total' => collect($sel)->sum('price')];
  }
  $heroApps = [['crm', 'CRM', 'orange', 'Comercial', 'Contactos, oportunidades e pipeline comercial num único fluxo.'], ['fin', 'FIN', 'green', 'Financeiro', 'Entradas, saídas, cobranças e visão de caixa.'], ['proj', 'PRJ', 'blue', 'Projectos', 'Prazos, responsáveis, progresso e riscos visíveis.'], ['bi', 'BI', 'purple', 'Relatórios', 'Indicadores preparados para leitura executiva e decisão.']];
  $first = collect($mods)->first(fn ($m) => !$m['soon']) ?? collect($mods)->first();
  $who = \App\Services\Store::issuer();
@endphp
<!doctype html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0A1020">
<meta name="description" content="MarkSuite — software de gestão empresarial ERP modular para empresas em Angola. {{ $n }} módulos, uma plataforma.">
<title>MarkSuite — A empresa inteira, num só sistema</title>
<meta property="og:title" content="MarkSuite — A empresa inteira, num só sistema">
<meta property="og:description" content="ERP modular para empresas em Angola. Escolha só os módulos de que precisa.">
<meta property="og:type" content="website">
<meta property="og:image" content="{{ url('/logo.png') }}">
<link rel="icon" href="/favicon.ico">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap">
<link rel="stylesheet" href="/site/home.css?v=5">
<script src="/site/pixel.js?v=1" async></script>
<script src="/site/home.js?v=1" defer></script>
</head>
<body>
<div class="topbar">
  <div class="container">
    <span><strong>MarkSuite</strong> · Software de Gestão Empresarial — ERP</span>
    <span>{{ $n }} módulos · Operação em KZ · Angola</span>
  </div>
</div>

<header class="header">
  <div class="container nav">
    <a href="#top" aria-label="MarkSuite"><img class="logo" src="/site/home/logo.png" alt="MarkSuite" width="150" height="22"></a>
    <nav class="navlinks" aria-label="Navegação principal">
      <a href="#produtos">Produtos</a>
      <a href="#suite">Suite</a>
      <a href="#empresas">Empresas</a>
      <a href="#precos">Preços</a>
      <a href="#sobre">Sobre</a>
    </nav>
    <div class="navright">
      <a class="signin" href="/">Entrar</a>
      <button class="cartbtn cartOpen" type="button" aria-label="Abrir carrinho">{!! '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h8.8a1 1 0 0 0 1-.8L20 8H6M9 20.5a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1zM17 20.5a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1z"/></svg>' !!}<b class="cartCount" hidden>0</b></button>
      <a class="btn btn-primary" href="#precos">Começar</a>
    </div>
    <button class="cartbtn cartOpen mcart" type="button" aria-label="Abrir carrinho"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h8.8a1 1 0 0 0 1-.8L20 8H6M9 20.5a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1zM17 20.5a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1z"/></svg><b class="cartCount" hidden>0</b></button>
    <button class="menu-btn" id="menuBtn" type="button" aria-label="Abrir menu" aria-expanded="false"><span></span></button>
  </div>
  <div class="mobile-menu" id="mobileMenu">
    <a href="#produtos">Produtos</a><a href="#suite">Suite</a><a href="#empresas">Empresas</a>
    <a href="#precos">Preços</a><a href="#sobre">Sobre</a><a href="/contacto">Falar connosco</a><a href="/">Entrar</a>
  </div>
</header>

<main id="top">

<section class="hero">
  <div class="container hero-grid">
    <div class="reveal">
      <div class="kicker">Uma suite para gerir a empresa inteira</div>
      <h1>Traga toda a operação para <span>o mesmo sistema.</span></h1>
      <p>
        A MarkSuite liga vendas, finanças, projectos, pessoas, operações e estratégia numa única plataforma.
        Comece pelos módulos de que precisa e amplie a cobertura à medida que a empresa cresce.
      </p>
      <div class="actions">
        <a class="btn btn-primary" href="#produtos">Explorar produtos →</a>
        <a class="btn btn-secondary" href="#suite">Conhecer a MarkSuite</a>
        @if ($wa = config("marksuite.whatsapp"))<a class="btn btn-wa" href="https://wa.me/{{ $wa }}?text={{ rawurlencode("Olá! Quero saber mais sobre a MarkSuite.") }}" target="_blank" rel="noopener">Falar no WhatsApp</a>@endif
      </div>
      <div class="hero-notes"><span>{{ $n }} módulos integrados</span><span>Pagamento por IBAN</span><span>Valores em KZ</span></div>
    </div>

    <aside class="hero-side reveal">
      <div class="hero-side-head"><strong>Aplicações em destaque</strong><a class="link" href="#produtos">Ver todas</a></div>
      <div class="hero-apps">
        @foreach ($heroApps as [$hk, $hab, $hc, $hn, $hd])
        <a class="hero-app" href="{{ isset($mods[$hk]) ? '#explorar' : '#produtos' }}" @if (isset($mods[$hk])) data-open="{{ $hk }}" @endif><div class="icon {{ $hc }}">{{ $hab }}</div><h3>{{ $hn }}</h3><p>{{ $hd }}</p></a>
        @endforeach
      </div>
      <div class="hero-side-foot"><a class="link" href="#produtos">Explorar os {{ $n }} módulos →</a></div>
    </aside>
  </div>
</section>

<div class="trust-band">
  <div class="container trust-grid reveal">
    <div class="trust-item"><b>{{ $n }} módulos. Um ecossistema.</b><span>Da actividade comercial à estratégia.</span></div>
    <div class="trust-item"><b>Comece pelo essencial.</b><span>Adicione novas áreas sem mudar de plataforma.</span></div>
    <div class="trust-item"><b>Operação em KZ.</b><span>Uma proposta adaptada ao contexto empresarial angolano.</span></div>
    <div class="trust-item"><b>Adesão por IBAN.</b><span>Processo simples de pagamento e activação.</span></div>
  </div>
</div>

<section class="section products" id="produtos">
  <div class="container">
    <div class="section-head reveal">
      <div>
        <div class="kicker">Produtos para cada área</div>
        <h2 class="section-title">Aplicações especializadas.<br>Uma experiência comum.</h2>
      </div>
      <p class="lead">Cada módulo resolve uma parte concreta da operação. Em conjunto, formam uma suite que reduz dispersão, liga processos e melhora a qualidade da informação.</p>
    </div>

    <div class="category-grid reveal" id="modulos">
      @foreach ($groups as [$gk, $gn, $gc, $gt, $gd, $gcats])
        @php $gm = collect($mods)->filter(fn ($m) => in_array($m['cat'], $gcats)); @endphp
        @continue(!$gm->count())
      <article class="category">
        <div class="icon {{ $gc }}">{{ $gn }}</div>
        <h3>{{ $gt }}</h3>
        <p>{{ $gd }}</p>
        <div class="module-pills">@foreach ($gm as $m)<a href="#explorar" data-open="{{ $m['key'] }}"><span>{{ $m['name'] }}</span></a>@endforeach</div>
      </article>
      @endforeach
    </div>
  </div>
</section>

<section class="section ecosystem" id="suite">
  <div class="container eco-grid">
    <div class="reveal">
      <div class="kicker">A MarkSuite completa</div>
      <h2 class="display">Uma empresa.<br>Uma plataforma.</h2>
      <p class="lead">A força da MarkSuite não está apenas nos módulos. Está na forma como eles podem trabalhar dentro do mesmo ecossistema, com uma linguagem comum e uma visão transversal da empresa.</p>
      <div class="eco-list">
        <div class="eco-item"><b>Modularidade</b><span>Escolha um módulo, um pacote ou a suite completa.</span></div>
        <div class="eco-item"><b>Continuidade</b><span>Expanda sem reconstruir a operação noutro sistema.</span></div>
        <div class="eco-item"><b>Integração</b><span>Menos informação dispersa entre departamentos.</span></div>
        <div class="eco-item"><b>Visão de gestão</b><span>Da execução diária aos indicadores da direcção.</span></div>
      </div>
      <a class="btn btn-primary" href="#precos">Ver formas de adesão</a>
    </div>

    <div class="eco-map reveal" aria-label="Ecossistema MarkSuite">
      <div class="orbit one"></div><div class="orbit two"></div>
      <div class="eco-core"><img src="/site/home/logo.png" alt="MarkSuite"></div>
      <div class="node n1"><span class="mini orange">CRM</span> Comercial</div>
      <div class="node n2"><span class="mini purple">OKR</span> Estratégia</div>
      <div class="node n3"><span class="mini blue">RH</span> Pessoas</div>
      <div class="node n4"><span class="mini green">FIN</span> Financeiro</div>
      <div class="node n5"><span class="mini blue">PRJ</span> Projectos</div>
      <div class="node n6"><span class="mini purple">BI</span> Relatórios</div>
    </div>
  </div>
</section>

<section class="section theatre" id="explorar">
  <div class="container">
    <div class="section-head reveal">
      <div>
        <div class="kicker">Veja o produto</div>
        <h2 class="section-title">O software real no centro da apresentação.</h2>
      </div>
      <p class="lead">Em vez de depender de ilustrações genéricas, mostramos os ecrãs da própria MarkSuite para que o visitante perceba rapidamente o que cada área entrega.</p>
    </div>

    <div class="theatre-wrap reveal">
      <nav class="theatre-nav" aria-label="Módulos em destaque" role="tablist">
        @foreach ($mods as $m)
        <button class="theatre-tab {{ $m['key'] === $first['key'] ? 'active' : '' }}" type="button" role="tab" data-key="{{ $m['key'] }}" aria-selected="{{ $m['key'] === $first['key'] ? 'true' : 'false' }}"><span class="icon {{ $colors[$m['cat']] }}">{!! $icon($m['icon']) !!}</span> {{ $m['name'] }}@if ($m['soon'])<span class="soon">Em breve</span>@endif</button>
        @endforeach
      </nav>

      <div>
      @foreach ($mods as $m)
        @php $img = $shot($m); @endphp
        <article class="theatre-panel" data-panel="{{ $m['key'] }}" @if ($m['key'] !== $first['key']) hidden @endif>
          <div class="theatre-info">
            <div>
              <h3>{{ $m['name'] }}</h3>
              <p>{{ $m['tag'] }}</p>
              <div class="meta"><span class="pill">{{ $m['catName'] }}</span><span class="pill">{{ $m['soon'] ? 'Em breve' : ($m['price'] ? $kz($m['price']) . ' / mês' : 'Sob consulta') }}</span></div>
            </div>
            <div class="actions">
              @if ($m['price'] && !$m['soon'])<button type="button" class="btn btn-primary addcart" data-key="{{ $m['key'] }}" data-name="{{ $m['name'] }}" data-price="{{ (float) $m['price'] }}"><span class="a-add">+ Carrinho</span><span class="a-in">✓ No carrinho</span></button>@endif
              <a class="btn btn-secondary" href="/home/{{ $m['key'] }}">Ver detalhes</a>
            </div>
          </div>
          <div class="screen-stage">
            @if ($img)
            <div class="screen-window"><div class="window-top"><i></i><i></i><i></i></div><img src="{{ $img }}" alt="Ecrã do módulo {{ $m['name'] }}" loading="lazy"></div>
            @else
            <div class="feat">@foreach ($m['items'] as [$ft, $fd])<div><b>{{ $ft }}</b><span>{{ $fd }}</span></div>@endforeach</div>
            @endif
          </div>
        </article>
      @endforeach
      </div>
    </div>
  </div>
</section>

<section class="section enterprise" id="empresas">
  <div class="container">
    <div class="kicker reveal">Para empresas em diferentes fases</div>
    <h2 class="section-title reveal">Comece pequeno. Cresça sem perder controlo.</h2>
    <p class="lead reveal">A arquitectura modular permite que a MarkSuite acompanhe a maturidade da organização, desde a estruturação de processos básicos até à gestão integrada de múltiplas áreas.</p>

    <div class="enterprise-grid">
      <article class="enterprise-card dark reveal">
        <div class="kicker" style="color:#ABC2FF">Empresas em crescimento</div>
        <h3>Menos ferramentas. Mais continuidade.</h3>
        <p>Centralize as áreas que sustentam a operação diária — comercial, finanças, projectos, pessoas e relatórios — sem obrigar a empresa a começar pela complexidade máxima.</p>
        <a class="btn" style="background:#fff;color:var(--blue);margin-top:18px" href="#precos">Conhecer Business</a>
      </article>

      <article class="enterprise-card reveal">
        <div class="kicker">Estruturas mais exigentes</div>
        <h3>Operação, estratégia e inteligência na mesma suite.</h3>
        <p>Para organizações que precisam de mais cobertura, a MarkSuite acrescenta gestão estratégica, BI, automação, conhecimento corporativo e formação.</p>
        <div class="enterprise-points">
          <div class="ep"><b>Estratégia</b><span>Objectivos e decisões.</span></div>
          <div class="ep"><b>Inteligência</b><span>BI e análise.</span></div>
          <div class="ep"><b>Automação</b><span>Fluxos e IA.</span></div>
          <div class="ep"><b>Conhecimento</b><span>Memória e Universidade.</span></div>
        </div>
      </article>
    </div>
  </div>
</section>

<section class="section principles" id="sobre">
  <div class="container">
    <div class="kicker reveal">Como pensamos o produto</div>
    <h2 class="section-title reveal">Quatro princípios para uma gestão mais útil.</h2>

    <div class="principle-grid reveal">
      <article class="principle"><span class="n">01</span><h3>Simplicidade antes da complexidade</h3><p>Software empresarial deve ser robusto sem criar uma curva de aprendizagem desnecessariamente pesada.</p></article>
      <article class="principle"><span class="n">02</span><h3>Modularidade real</h3><p>A empresa escolhe o que precisa agora e acrescenta novas áreas quando o negócio justificar.</p></article>
      <article class="principle"><span class="n">03</span><h3>Dados ao serviço da decisão</h3><p>Registar informação só tem valor quando ajuda a acompanhar resultados, prioridades, riscos e desempenho.</p></article>
      <article class="principle"><span class="n">04</span><h3>Contexto empresarial local</h3><p>Valores em Kwanza, pagamento por IBAN e uma proposta comercial desenhada para empresas em Angola.</p></article>
    </div>
  </div>
</section>

<section class="numbers" id="como">
  <div class="container">
    <h2 class="section-title reveal">Uma cobertura ampla sem perder a lógica modular.</h2>
    <div class="number-grid reveal">
      <div class="number"><strong>{{ $n }}</strong><span>módulos empresariais</span></div>
      <div class="number"><strong>{{ $areas }}</strong><span>grandes áreas funcionais</span></div>
      <div class="number"><strong>1</strong><span>ecossistema MarkSuite</span></div>
      <div class="number"><strong>100%</strong><span>modular na adesão</span></div>
    </div>
  </div>
</section>

<section class="section context">
  <div class="container context-grid">
    <div class="context-visual reveal">
      <div class="context-card">
        <div class="context-row"><span class="icon green">KZ</span><div><b>Operação em Kwanza</b><span>Valores comerciais apresentados em moeda local.</span></div></div>
        <div class="context-row"><span class="icon blue">IB</span><div><b>Pagamento por IBAN</b><span>Fluxo de adesão e confirmação alinhado ao processo actual.</span></div></div>
        <div class="context-row"><span class="icon purple">{{ $n }}</span><div><b>Compra modular</b><span>Escolha um módulo, um pacote ou a suite completa.</span></div></div>
      </div>
    </div>
    <div class="reveal">
      <div class="kicker">Pensada para empresas em Angola</div>
      <h2 class="section-title">Tecnologia empresarial com contexto local.</h2>
      <p class="lead">A MarkSuite combina uma arquitectura de software empresarial com uma lógica comercial directa: preços em KZ, adesão modular e pagamento compatível com o processo actualmente utilizado pela plataforma.</p>
      <div class="actions" style="margin-top:28px"><a class="btn btn-primary" href="#precos">Ver pacotes</a><a class="btn btn-secondary" href="/">Entrar no sistema</a></div>
    </div>
  </div>
</section>

<section class="section pricing" id="precos">
  <div class="container">
    <div class="kicker reveal">Preços e pacotes</div>
    <h2 class="section-title reveal">Escolha a cobertura certa para o momento da empresa.</h2>
    <p class="lead reveal">
      @if ($buyable->count() && $uniform)Pode adquirir módulos individualmente por {{ $kz($minPrice) }}/mês ou juntar ao carrinho um dos pacotes sugeridos abaixo.
      @elseif ($buyable->count())Cada módulo tem o seu preço mensal, a partir de {{ $kz($minPrice) }}. Junte ao carrinho os módulos que quiser ou comece por um dos pacotes sugeridos.
      @else Os preços serão publicados em breve. Fale connosco para uma proposta.@endif
    </p>

    @if (count($plans) > 1)
    <div class="plan-grid">
      @foreach ($plans as $p)
      <article class="plan {{ $p['feat'] ? 'featured' : '' }} reveal">
        @if ($p['feat'])<span class="badge">Mais equilibrado</span>@endif
        <div class="icon {{ $p['color'] }}">{{ $p['letter'] }}</div>
        <h3>{{ $p['name'] }}</h3>
        <p>{{ $p['desc'] }}</p>
        <div class="price">{{ $kz($p['total']) }}</div><div class="price-note">{{ count($p['mods']) }} {{ count($p['mods']) === 1 ? 'módulo' : 'módulos' }} / mês</div>
        <div class="plan-mods" style="margin-top:18px">@foreach ($p['mods'] as $pm)<span>{{ $pm['name'] }}</span>@endforeach</div>
        <button type="button" class="btn {{ $p['feat'] ? 'btn-primary' : 'btn-secondary' }} addcart-plan" data-keys="{{ collect($p['mods'])->pluck('key')->implode(',') }}">Adicionar ao carrinho</button>
      </article>
      @endforeach
    </div>
    @endif

    @if ($buyable->count())
    <div class="single-module reveal">
      <div><b>Prefere começar por apenas um módulo?</b><span>Todos os módulos podem ser adquiridos individualmente{{ $uniform ? ' pelo preço-base mensal' : '' }}.</span></div>
      <div style="text-align:right"><strong style="font-size:24px">{{ $uniform ? '' : 'desde ' }}{{ $kz($minPrice) }}/mês</strong><br><a class="link" href="#explorar">Ver módulos →</a></div>
    </div>
    @endif

  </div>
</section>

<section class="section" id="faq">
  <div class="container faq-grid">
    <div class="reveal">
      <div class="kicker">Perguntas frequentes</div>
      <h2 class="section-title">Antes de começar.</h2>
      <p class="lead">Respostas directas para reduzir dúvidas antes da adesão.</p>
    </div>

    <div class="faq-list reveal">
      @foreach ($faq as [$q, $a])
      <div class="faq-item {{ $loop->first ? 'open' : '' }}">
        <button class="faq-q" type="button" aria-expanded="{{ $loop->first ? 'true' : 'false' }}"><span>{{ $q }}</span><span class="plus">+</span></button>
        <div class="faq-a">{{ $a }}</div>
      </div>
      @endforeach
    </div>
  </div>
</section>

<section class="final-cta">
  <div class="container">
    <div class="cta-box reveal">
      <div>
        <h2>Faça a empresa trabalhar como um sistema.</h2>
        <p>Escolha os módulos de que precisa, ligue as áreas essenciais e construa uma operação mais organizada com a MarkSuite.</p>
      </div>
      <div class="actions" style="position:relative;z-index:2">
        <a class="btn btn-light" href="#explorar">Explorar módulos →</a>
        <a class="btn btn-ghost-w" href="/contacto">Falar connosco</a>
        @if ($wa = config("marksuite.whatsapp"))<a class="btn btn-wa" href="https://wa.me/{{ $wa }}?text={{ rawurlencode("Olá! Quero saber mais sobre a MarkSuite.") }}" target="_blank" rel="noopener">WhatsApp</a>@endif
      </div>
    </div>
  </div>
</section>

</main>

<footer>
  <div class="container">
    <div class="footer-grid">
      <div>
        <img class="footer-logo" src="/site/home/logo.png" alt="MarkSuite" width="158" height="23">
        <p>Software de Gestão Empresarial — ERP modular para empresas em Angola. Uma suite para ligar operação, controlo e decisão.</p>
      </div>
      <div><h4>Produtos</h4><div class="footer-links">@foreach ($groups as [$gk, $gn, $gc, $gt])<a href="#produtos">{{ explode(' ', $gt)[0] }}</a>@endforeach</div></div>
      <div><h4>MarkSuite</h4><div class="footer-links"><a href="#suite">Suite completa</a><a href="#empresas">Para empresas</a><a href="#precos">Preços</a><a href="#sobre">Princípios</a></div></div>
      <div><h4>Acesso</h4><div class="footer-links"><a href="/">Entrar</a><a href="#explorar">Escolher módulos</a><a href="#precos">Pacotes</a><a href="/contacto">Falar connosco</a><a href="/home/termos">Termos de Utilização</a><a href="/home/privacidade">Política de Privacidade</a></div></div>
    </div>
    <div class="footer-bottom"><span>© {{ date('Y') }} MarkSuite. Todos os direitos reservados.@if ($who['name'] !== '')<span class="issuer">{{ $who['name'] }}@if ($who['nif'] !== '') · NIF {{ $who['nif'] }}@endif @if ($who['address'] !== '') · {{ $who['address'] }}@endif</span>@endif</span><span>{{ $n }} módulos · 1 ecossistema · Angola</span></div>
  </div>
</footer>

<div class="drawer-bg" id="cartBg" hidden></div>
<aside class="drawer" id="cart" aria-label="Carrinho de compras" aria-hidden="true">
  <div class="dr-h"><h3>O seu carrinho</h3><button type="button" id="cartClose" aria-label="Fechar">✕</button></div>
  <div class="dr-b" id="cartList"></div>
  <div class="dr-f">
    <div class="dr-t"><span>Total por mês</span><strong id="cartTotal">0 Kz</strong></div>
    <a class="btn btn-primary" id="cartGo" href="/home/checkout">Finalizar compra</a>
    <button type="button" class="linkbtn" id="cartClear">Esvaziar carrinho</button>
    <p class="mut-s">Pagamento por transferência IBAN. No passo seguinte preenche os dados da empresa e recebe o acesso por email.</p>
  </div>
</aside>
<div class="toast" id="toast" role="status" aria-live="polite" hidden></div>
<a class="trialfab" href="/home/teste" aria-label="Testar o MarkSuite grátis">Testar agora · grátis {{ (int) config('marksuite.trial_days', 7) }} dias</a>
</body>
</html>
