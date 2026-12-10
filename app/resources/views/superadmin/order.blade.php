@extends('superadmin.layout')
@section('title', $o->reference)
@section('content')
<p><a href="/superadmin/encomendas">← Encomendas</a></p>
<h2>{{ $o->reference }} <span class="tag">{{ $o->status }}</span></h2>
<div class="cols">
<div class="card"><h3>Encomenda</h3>
<div class="tw"><table><tr><th>Pacote / módulo</th><th>Preço</th></tr>@foreach (\App\Support\Packs::lines($items, (float) $o->total) as $i)<tr><td>{{ $i['label'] }}@if ($i['detail'] !== '')<br><small>{{ $i['detail'] }}</small>@endif</td><td>{{ $i['price'] !== null ? number_format($i['price'], 2, ',', '.') . ' Kz' : '' }}</td></tr>@endforeach
<tr><th>Total</th><th>{{ number_format($o->total, 2, ',', '.') }} Kz</th></tr></table></div>
<p class="mut">Empresa: @if ($tenant)<a href="/superadmin/empresas/{{ $tenant->id }}">{{ $tenant->name }}</a>@else{{ $o->billName }} <span class="bad">(empresa excluída)</span>@endif · criada em {{ \Carbon\Carbon::parse($o->createdAt)->format('d/m/Y H:i') }}</p>
@if ($o->invoiceNumber)<p><a class="btn" target="_blank" rel="noopener" href="/superadmin/encomendas/{{ $o->id }}/fatura">Ver comprovativo de pagamento emitido {{ $o->invoiceNumber }}</a></p>@endif
@if ($o->paidAt)<p class="ok">Pago/confirmado em {{ \Carbon\Carbon::parse($o->paidAt)->format('d/m/Y H:i') }} por {{ $o->confirmedBy }}</p>@endif
@if ($o->note)<p class="bad">Nota: {{ $o->note }}</p>@endif</div>
<div class="card"><h3>Dados de facturação</h3>
<p>{{ $o->billName }}<br>NIF: {{ $o->billNif }}<br>{{ $o->billEmail }} {{ $o->billPhone }}<br>{{ $o->billAddress }}</p>
<h3>Comprovativo</h3>
@if ($o->proofPath)<p><a class="btn" target="_blank" rel="noopener" href="/superadmin/encomendas/{{ $o->id }}/comprovativo">Ver comprovativo ({{ $o->proofName }})</a><br><span class="mut">enviado em {{ \Carbon\Carbon::parse($o->proofAt)->format('d/m/Y H:i') }}</span></p>@else<p class="mut">Ainda sem comprovativo. Confira o extracto bancário pela referência {{ $o->reference }}.</p>@endif</div></div>
@if (in_array($o->status, ['PENDENTE','COMPROVATIVO']))
<div class="card"><h3>Decisão</h3>
@foreach ($items as $i)@if (!\App\Services\Store::available($i['module']))<p class="warn">Atenção: {{ $i['label'] }} não está disponível neste momento (falta a chave GEMINI_API_KEY). Se confirmar, o cliente paga um módulo que não funciona por completo. Active a chave antes, ou rejeite e devolva o valor.</p>@endif @endforeach
<form method="post" action="/superadmin/encomendas/{{ $o->id }}" class="bar" onsubmit="return confirm('Confirmar o pagamento e activar os módulos nesta empresa?')">@csrf<input type="hidden" name="action" value="confirm"><button>Confirmar pagamento e activar módulos</button></form>
<form method="post" action="/superadmin/encomendas/{{ $o->id }}" class="bar">@csrf<input type="hidden" name="action" value="reject"><input name="note" placeholder="Motivo da rejeição" maxlength="400" style="width:320px"><button class="red">Rejeitar</button></form></div>
@endif
@endsection
