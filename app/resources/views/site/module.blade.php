@extends('site.layout')
@section('title', $m['name'] . ' — MarkSuite')
@section('desc', $m['tag'] . ' Módulo ' . $m['name'] . ' do MarkSuite.')
@section('content')
@php
  $icon = fn ($n) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . \App\Support\SiteModules::ICONS[$n] . '"/></svg>';
  // venda só por pacotes fechados: mostra em que pacotes o módulo vem, sem preço por módulo
  $inPacks = collect(\App\Support\Packs::all())->filter(fn ($p) => in_array($m['key'], array_column($p['modules'], 'key'), true))->pluck('name')->all();
  $label = $m['soon'] ? 'Em breve' : ($inPacks ? 'Incluído nos pacotes ' . implode(', ', array_slice($inPacks, 0, -1)) . (count($inPacks) > 1 ? ' e ' : '') . end($inPacks) : 'Sob consulta');
  $buy = $m['soon'] ? '/contacto?modulo=' . $m['key'] : '/home#precos';
  $act = $m['soon'] ? 'Avisem-me quando abrir' : 'Ver pacotes';
@endphp

<section class="hero small">
  <div class="blob b1"></div><div class="blob b2"></div>
  <div class="wrap hero-in">
    <div class="hero-txt reveal">
      <a class="back" href="/home#modulos">← Todos os módulos</a>
      <span class="eyebrow">{{ $m['catName'] }}</span>
      <h1><span class="ico big g-{{ $m['cat'] }}">{!! $icon($m['icon']) !!}</span> {{ $m['name'] }}</h1>
      <p class="lead">{{ $m['tag'] }}</p>
      <div class="priceline"><strong>{{ $label }}</strong><span>Pagamento por IBAN · comprovativo por email</span></div>
      <div class="hero-cta"><a class="btn big" href="{{ $buy }}">{{ $act }}</a></div>
    </div>
    <div class="hero-vis single reveal" style="--rd:.15s"><div class="float f1">
      @if (count($m['images']))<div class="mock shot"><img src="/home-img/{{ $m['images'][0]->id }}" alt="{{ $m['name'] }}"></div>
      @else @include('site.partials.mock', ['type' => $m['mock'], 'name' => $m['name']])<p class="illus">Ilustração do módulo, não é uma captura do sistema.</p>@endif
    </div></div>
  </div>
</section>

<section class="sec" id="funcionalidades">
  <div class="wrap">
    <div class="sec-h reveal"><span class="eyebrow dark">01 / Funcionalidades</span><h2>O que o módulo {{ $m['name'] }} faz por si</h2></div>
    <div class="feat">
      @foreach ($m['items'] as [$t, $d])
      <div class="fcard reveal" style="--rd:{{ ($loop->index % 3) * .08 }}s"><span class="fn">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><h3>{{ $t }}</h3><p>{{ $d }}</p></div>
      @endforeach
    </div>
  </div>
</section>

@if (count($m['images']) > 1 || (count($m['images']) === 1 && $m['images'][0]->caption))
<section class="sec soft">
  <div class="wrap">
    <div class="sec-h reveal"><span class="eyebrow dark">02 / Em imagens</span><h2>Veja o módulo em acção</h2></div>
    <div class="gallery">
      @foreach ($m['images'] as $im)<figure class="reveal"><a href="/home-img/{{ $im->id }}" target="_blank" rel="noopener"><img src="/home-img/{{ $im->id }}" alt="{{ $im->caption ?: $m['name'] }}" loading="lazy"></a>@if ($im->caption)<figcaption>{{ $im->caption }}</figcaption>@endif</figure>@endforeach
    </div>
  </div>
</section>
@endif

<section class="sec {{ count($m['images']) > 1 ? '' : 'soft' }}">
  <div class="wrap">
    <div class="sec-h reveal"><span class="eyebrow dark">Como comprar</span><h2>Três passos até começar a usar</h2></div>
    <div class="steps light">
      <div class="step reveal"><b>1</b><h3>Escolha o pacote</h3><p>Start, Business ou Enterprise: cada pacote junta vários módulos por um preço mensal fixo.</p></div>
      <div class="step reveal" style="--rd:.1s"><b>2</b><h3>Dados da empresa</h3><p>Preencha os dados da empresa. O acesso chega por email.</p></div>
      <div class="step reveal" style="--rd:.2s"><b>3</b><h3>Pague por IBAN</h3><p>Faça a transferência e envie o comprovativo. Depois da confirmação, o acesso é libertado.</p></div>
    </div>
    <p class="incl reveal">Já inclui, sem custo: @foreach ($base as [$bn]){{ $bn }}{{ $loop->last ? '.' : ' · ' }}@endforeach</p>
  </div>
</section>

<section class="sec">
  <div class="wrap">
    <div class="sec-h reveal"><span class="eyebrow dark">Outros módulos</span><h2>Combine com outros módulos</h2></div>
    <div class="grid">
      @foreach (collect($mods)->except($m['key'])->take(6) as $o)
      <article class="mcard reveal" style="--rd:{{ ($loop->index % 3) * .08 }}s">
        <div class="mc-top"><span class="ico g-{{ $o['cat'] }}">{!! $icon($o['icon']) !!}</span><span class="tagc">{{ $o['catName'] }}</span></div>
        <h3><a class="stretch" href="/home/{{ $o['key'] }}">{{ $o['name'] }}</a></h3><p>{{ $o['tag'] }}</p>
        <div class="mc-foot"><strong>{{ $o['soon'] ? 'Em breve' : '' }}</strong><span class="more">Ver →</span></div>
      </article>
      @endforeach
    </div>
  </div>
</section>

<div class="sticky-buy" id="sbuy"><div class="wrap"><span><strong>{{ $m['name'] }}</strong> · {{ $label }}</span><span class="sb-act"><a class="btn" href="{{ $buy }}">{{ $act }}</a></span></div></div>
@endsection
