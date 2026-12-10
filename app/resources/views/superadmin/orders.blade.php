@extends('superadmin.layout')
@section('title','Encomendas')
@section('content')
<h2>Encomendas de módulos</h2>
<form class="bar" method="get"><select name="status"><option value="">Todos os estados</option>@foreach ($statuses as $s)<option @selected(request('status')==$s)>{{ $s }}</option>@endforeach</select><button>Filtrar</button></form>
<div class="card tw"><table><tr><th>Ref.</th><th>Empresa</th><th>Módulos</th><th>Total</th><th>Estado</th><th>Comprovativo</th><th>Data</th></tr>
@forelse ($rows as $o)@php $items = json_decode($o->items, true) ?: []; @endphp
<tr><td><a href="/superadmin/encomendas/{{ $o->id }}">{{ $o->reference }}</a></td><td>{{ $o->tenantName }}</td><td class="mut">{{ \App\Support\Packs::summary($items) }}</td>
<td>{{ number_format($o->total, 2, ',', '.') }} Kz</td><td><span class="tag {{ $o->status === 'PAGO' ? 'ok' : ($o->status === 'COMPROVATIVO' ? 'warn' : '') }}">{{ $o->status }}</span></td>
<td>{{ $o->proofPath ? 'enviado' : '–' }}</td><td class="mut">{{ \Carbon\Carbon::parse($o->createdAt)->format('d/m/Y H:i') }}</td></tr>
@empty<tr><td class="mut" colspan="7">Sem encomendas.</td></tr>@endforelse</table></div>
<div class="pg">{{ $rows->links() }}</div>
@endsection
