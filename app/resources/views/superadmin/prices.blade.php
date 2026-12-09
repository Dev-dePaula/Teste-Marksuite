@extends('superadmin.layout')
@section('title','Preços e pagamento')
@section('content')
<h2>Preços dos módulos e dados de pagamento</h2>
<form method="post" action="/superadmin/precos">@csrf
<div class="cols">
<div class="card"><h3>Preço de cada módulo (Kwanzas)</h3>
<p class="mut">Um módulo sem preço aparece ao cliente como "Preço por definir" e não pode ser comprado.</p>
@if (!\App\Services\Store::available('prosp'))<p class="warn">A Prospecção IA aparece como "Em breve" e não se vende, mesmo com preço, enquanto não houver GEMINI_API_KEY no servidor.</p>@endif
<div class="tw"><table><tr><th>Módulo</th><th>Preço (Kz)</th></tr>
@foreach ($catalog as $k => $label)<tr><td>{{ $label }}</td><td><input type="number" step="0.01" min="0" name="price[{{ $k }}]" value="{{ old('price.'.$k, $prices[$k]) }}" placeholder="por definir" style="width:160px"> Kz</td></tr>@endforeach</table></div></div>
<div class="card"><h3>Conta que recebe os pagamentos (IBAN)</h3>
<p class="mut">Estes dados aparecem ao cliente no checkout. O cliente faz a transferência e envia o comprovativo; você confirma em Encomendas.</p>
<p>Banco<br><input name="bank" value="{{ old('bank', $pay['bank']) }}" maxlength="120" style="width:100%"></p>
<p>Titular da conta<br><input name="holder" value="{{ old('holder', $pay['holder']) }}" maxlength="160" style="width:100%"></p>
<p>IBAN (AO06 + 21 dígitos)<br><input name="iban" value="{{ old('iban', $pay['iban']) }}" maxlength="40" placeholder="AO06 0000 0000 0000 0000 0000 0" style="width:100%"></p>
<p>Instruções (opcional)<br><textarea name="instructions" rows="3" maxlength="600">{{ old('instructions', $pay['instructions']) }}</textarea></p>
@if ($pay['iban'] === '')<p class="warn">Sem IBAN configurado, os clientes não conseguem finalizar compras.</p>@endif
</div>
<div class="card"><h3>Dados do emitente do comprovativo de pagamento</h3>
<p class="mut">Aparecem no comprovativo enviado ao cliente quando você confirma um pagamento. Não é um documento fiscal.</p>
<p>Nome da empresa<br><input name="issuer_name" value="{{ old('issuer_name', $issuer['name']) }}" maxlength="160" style="width:100%"></p>
<p>NIF<br><input name="issuer_nif" value="{{ old('issuer_nif', $issuer['nif']) }}" maxlength="30" style="width:100%"></p>
<p>Morada<br><input name="issuer_address" value="{{ old('issuer_address', $issuer['address']) }}" maxlength="250" style="width:100%"></p>
<p>Nota de IVA (opcional)<br><textarea name="issuer_ivaNote" rows="2" maxlength="300">{{ old('issuer_ivaNote', $issuer['ivaNote']) }}</textarea></p></div></div>
<button>Guardar</button>
</form>
@endsection
