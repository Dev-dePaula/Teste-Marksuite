@extends('site.layout', ['hideCart' => true])
@section('title', 'Pagamento ' . $o->reference . ' — MarkSuite')
@section('robots', 'noindex,nofollow')
@section('scripts')<script src="/site/payment.js?v=1" defer></script>@endsection
@section('content')
@php $kz = fn ($n) => number_format((float) $n, 2, ',', '.') . ' Kz'; @endphp
<section class="hero small ck-hero">
  <div class="blob b1"></div><div class="blob b2"></div>
  <div class="wrap">
    <h1>Pagamento da encomenda {{ $o->reference }}</h1>
    <ol class="stepper"><li class="done"><b>✓</b> Carrinho</li><li class="done"><b>✓</b> Empresa</li><li class="{{ $o->status === 'PAGO' ? 'done' : 'on' }}"><b>3</b> Transferência</li></ol>
  </div>
</section>

<section class="sec">
  <div class="wrap ck" id="pay" data-token="{{ $token }}">
    <div class="ck-main">
      @if ($o->status === 'PAGO')
        <div class="note ok"><b>Pagamento confirmado!</b><p>O acesso da sua empresa está libertado. Entre no sistema com o utilizador e a palavra-passe temporária que lhe enviámos por email (será pedido que defina uma nova).</p></div>
        <div class="ck-act"><a class="btn big" href="/app/">Entrar no sistema</a></div>
      @elseif (in_array($o->status, ['REJEITADO', 'CANCELADO']))
        <div class="note bad"><b>{{ $o->status === 'REJEITADO' ? 'Pagamento não confirmado' : 'Encomenda cancelada' }}</b><p>{{ $o->note ?: 'Fale com a equipe MarkSuite para resolver.' }}</p></div>
        <div class="ck-act"><a class="btn big ghost" href="/contacto">Falar connosco</a></div>
      @else
        <div class="note"><b>Enviámos os seus dados de acesso para {{ $o->billEmail }}.</b><p>O acesso ao sistema é libertado assim que confirmarmos a sua transferência. Guarde este link: é por ele que volta a esta página.</p></div>
        <h2>Faça a transferência (IBAN)</h2>
        <div class="paybox">
          @foreach ([['Banco', $pay['bank']], ['Titular', $pay['holder']], ['IBAN', $pay['iban']], ['Valor', $kz($o->total)], ['Referência (descrição)', $o->reference]] as [$l, $v])
          <div class="prow"><span>{{ $l }}</span><b>{{ $v ?: '—' }}</b>@if ($v)<button type="button" class="cp" data-copy="{{ $l === 'Valor' ? number_format((float) $o->total, 2, '.', '') : $v }}">Copiar</button>@endif</div>
          @endforeach
        </div>
        @if ($qr)
        <div class="payqr"><div class="q">{!! $qr !!}</div><div><b>QR com os dados da transferência</b><p class="sub">Aponte a câmara para ver banco, IBAN, valor e referência. Não é um QR Multicaixa: a transferência faz-se no seu banco.</p><a class="btn ghost" target="_blank" rel="noopener" href="/home/pagamento/{{ $token }}/proforma">Baixar proforma (PDF)</a></div></div>
        @endif
        @if ($pay['instructions'])<p class="sub">{{ $pay['instructions'] }}</p>@endif
        <h2>Envie o comprovativo</h2>
        @if ($o->status === 'COMPROVATIVO')<div class="note ok"><b>Comprovativo recebido.</b><p>Estamos a confirmar o pagamento. Receberá um email assim que estiver confirmado. Pode substituir o comprovativo abaixo, se necessário.</p></div>@endif
        <div class="upl"><label class="btn big" id="upLabel">{{ $o->status === 'COMPROVATIVO' ? 'Substituir comprovativo' : 'Escolher comprovativo' }}<input type="file" id="proof" accept=".pdf,.jpg,.jpeg,.png"></label><small>PDF, JPG ou PNG até 5 MB.</small></div>
        <div class="err" id="upMsg" role="status" hidden></div>
      @endif
    </div>
    <aside class="ck-side">
      <h3>Encomenda {{ $o->reference }}</h3>
      @foreach (\App\Support\Packs::lines($items, (float) $o->total) as $i)<div class="si"><span>{{ $i['label'] }}@if ($i['detail'] !== '')<br><small>{{ $i['detail'] }}</small>@endif</span><b>{{ $i['price'] !== null ? $kz($i['price']) : '' }}</b></div>@endforeach
      <div class="ck-total"><span>Total</span><strong>{{ $kz($o->total) }}</strong></div>
      <p class="mut-s">Subscrição mensal, activa por 1 mês após a confirmação.</p>
    </aside>
  </div>
</section>
@endsection
