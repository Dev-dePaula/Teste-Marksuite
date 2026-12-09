@extends('site.layout', ['hideCart' => true])
@section('title', 'Finalizar compra — MarkSuite')
@section('robots', 'noindex,nofollow')
@section('scripts')<script src="/site/checkout.js?v=4" defer></script>@endsection
@section('content')
<section class="hero small ck-hero">
  <div class="blob b1"></div><div class="blob b2"></div>
  <div class="wrap">
    <a class="back" href="/home#modulos">← Continuar a escolher módulos</a>
    <h1>Finalizar compra</h1>
    <ol class="stepper" id="stepper"><li class="on" data-s="1"><b>1</b> Carrinho</li><li data-s="2"><b>2</b> Empresa</li><li data-s="3"><b>3</b> Transferência</li></ol>
  </div>
</section>

<section class="sec">
  <div class="wrap ck" id="ck" data-priced="{{ json_encode($priced, JSON_UNESCAPED_UNICODE) }}">
    <div class="ck-main">
      <div class="ck-step on" id="step1">
        <h2>O seu carrinho</h2>
        <div id="ckList" class="ck-list"></div>
        <div class="ck-total"><span>Total por mês</span><strong id="ckTotal">0 Kz</strong></div>
        <div class="note"><b>Como funciona o pagamento</b><p>Paga por <b>transferência bancária (IBAN)</b>. No passo seguinte preenche os dados da empresa; depois mostramos-lhe o IBAN e enviamos os dados de acesso para o seu email. O acesso ao sistema é libertado assim que confirmarmos a sua transferência.</p></div>
        <div class="ck-act"><a class="btn big ghost" href="/home#modulos">Adicionar mais módulos</a><button type="button" class="btn big" id="toStep2" disabled>Continuar</button></div>
      </div>

      <div class="ck-step" id="step2">
        <h2>Dados da sua empresa</h2>
        <p class="sub">Vamos criar a conta da sua empresa. Os dados de acesso são enviados para o seu email.</p>
        <form id="ckForm" novalidate>
          <div class="frow"><label>Nome da empresa *<input name="companyName" required minlength="2" maxlength="120" autocomplete="organization"></label>
          <label>NIF *<input name="nif" required minlength="5" maxlength="30"></label></div>
          <div class="frow"><label>Nome do responsável *<input name="name" required minlength="2" maxlength="120" autocomplete="name"></label>
          <label>Email *<input name="email" type="email" required maxlength="190" autocomplete="email"></label></div>
          <div class="frow"><label>Telefone<input name="phone" maxlength="40" autocomplete="tel"></label>
          <label>Morada<input name="address" maxlength="250" autocomplete="street-address"></label></div>
          <input class="hp" type="text" name="fax" tabindex="-1" autocomplete="off" aria-hidden="true">
          <label class="accept"><input type="checkbox" name="terms" value="1" required> <span>Li e aceito os <a href="/home/termos" target="_blank" rel="noopener">Termos de Utilização</a> e a <a href="/home/privacidade" target="_blank" rel="noopener">Política de Privacidade</a>. *</span></label>
          <div class="err" id="ckErr" role="alert" hidden></div>
          <div class="ck-act"><button type="button" class="btn big ghost" id="back1">← Voltar</button><button class="btn big" id="ckSubmit">Criar conta e ver o IBAN</button></div>
        </form>
      </div>
    </div>
    <aside class="ck-side">
      <h3>Resumo</h3>
      <div id="ckSide"></div>
      <div class="ck-total"><span>Total</span><strong id="ckSideTotal">0 Kz</strong></div>
      <p class="mut-s">Subscrição mensal. Comprovativo de pagamento enviado por email após a confirmação.</p>
      @php $who = \App\Services\Store::issuer(); @endphp
      @if ($who['name'] !== '')<p class="mut-s">Vendido por {{ $who['name'] }}@if ($who['nif'] !== ''), NIF {{ $who['nif'] }}@endif.</p>@endif
      <p class="mut-s"><a href="/contacto"><u>Tem dúvidas? Fale connosco antes de pagar.</u></a></p>
    </aside>
  </div>
</section>
@endsection
