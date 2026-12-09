@extends('site.layout', ['hideCart' => true])
@section('title', 'Testar grátis por ' . config('marksuite.trial_days', 7) . ' dias — MarkSuite')
@section('robots', 'noindex,nofollow')
@section('scripts')<script src="/site/trial.js?v=2" defer></script>@endsection
@section('content')
@php $days = (int) config('marksuite.trial_days', 7); @endphp
<section class="hero small ck-hero">
  <div class="blob b1"></div><div class="blob b2"></div>
  <div class="wrap">
    <a class="back" href="/home">← Voltar</a>
    <h1>Teste o MarkSuite grátis por {{ $days }} dias</h1>
    <p class="sub">Todos os módulos liberados, sem cartão e sem compromisso.</p>
  </div>
</section>

<section class="sec">
  <div class="wrap ck" id="trial">
    <div class="ck-main">
      <div id="trForm">
        <h2>Dados da sua empresa</h2>
        <p class="sub">Criamos a conta de teste e enviamos o acesso e o <b>código de teste</b> para o seu email.</p>
        <form id="trialForm" novalidate>
          <div class="frow"><label>Nome da empresa *<input name="companyName" required minlength="2" maxlength="120" autocomplete="organization"></label>
          <label>NIF *<input name="nif" required minlength="5" maxlength="30"></label></div>
          <div class="frow"><label>Nome do responsável *<input name="name" required minlength="2" maxlength="120" autocomplete="name"></label>
          <label>Email *<input name="email" type="email" required maxlength="190" autocomplete="email"></label></div>
          <div class="frow"><label>Telefone<input name="phone" maxlength="40" autocomplete="tel"></label>
          <label>Morada<input name="address" maxlength="250" autocomplete="street-address"></label></div>
          <input class="hp" type="text" name="fax" tabindex="-1" autocomplete="off" aria-hidden="true">
          <label class="accept"><input type="checkbox" name="terms" value="1" required> <span>Li e aceito os <a href="/home/termos" target="_blank" rel="noopener">Termos de Utilização</a> e a <a href="/home/privacidade" target="_blank" rel="noopener">Política de Privacidade</a>. *</span></label>
          <div class="err" id="trErr" role="alert" hidden></div>
          <div class="ck-act"><button class="btn big" id="trSubmit">Criar o meu teste grátis</button></div>
        </form>
      </div>
      <div id="trDone" hidden>
        <div class="note ok"><b>Teste criado! Verifique o seu email.</b><p>Enviámos para <b id="trMail"></b> o utilizador, a palavra-passe temporária e o <b>código de teste</b>. Se não o vir, procure no spam.</p></div>
        <ol class="trsteps"><li>Abra o sistema e escreva o utilizador e a palavra-passe.</li><li>No campo <b>Código de teste</b>, escreva o código do email. Só é pedido no primeiro acesso.</li><li>Os {{ $days }} dias começam nesse momento.</li></ol>
        <div class="ck-act"><a class="btn big" href="/app/">Entrar no sistema</a></div>
      </div>
    </div>
    <aside class="ck-side">
      <h3>O que está incluído</h3>
      <p class="mut-s">✓ Todos os módulos liberados por {{ $days }} dias corridos</p>
      <p class="mut-s">✓ Avisos por email faltando 2 dias e 1 dia</p>
      <p class="mut-s">✓ No fim, a sua conta continua com os módulos base e os seus dados ficam guardados; ative os módulos que precisar quando quiser.</p>
      <p class="mut-s"><a href="/contacto"><u>Tem dúvidas? Fale connosco.</u></a></p>
    </aside>
  </div>
</section>
@endsection
