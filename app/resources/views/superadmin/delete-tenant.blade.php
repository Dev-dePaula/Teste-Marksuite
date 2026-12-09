<details class="deltenant" style="display:inline-block;vertical-align:top"><summary class="bad" style="cursor:pointer;font-size:12px;font-weight:600">Excluir empresa</summary>
<form method="post" action="/superadmin/empresas/{{ $tid }}/excluir" style="margin-top:6px;max-width:300px">@csrf
<p class="bad" style="font-size:12px;margin:0 0 6px"><b>Definitivo, sem volta.</b> Apaga a empresa «{{ $tname }}» e todos os seus dados (utilizadores, clientes, facturas…). Para confirmar, escreva o nome exacto da empresa:</p>
<input name="confirm" required maxlength="200" autocomplete="off" placeholder="{{ $tname }}" style="width:100%;margin-bottom:6px"><button class="red" style="padding:3px 8px;font-size:12px">Excluir definitivamente</button></form></details>
