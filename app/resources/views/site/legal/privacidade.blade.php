@extends('site.layout', ['hideCart' => true])
@section('title', 'Política de Privacidade — MarkSuite')
@section('desc', 'Como o MarkSuite trata dados pessoais, nos termos da Lei n.º 22/11.')
@section('content')
@php
  $who = \App\Services\Store::issuer();
  $name = $who['name'] !== '' ? $who['name'] : '[nome legal da empresa — por preencher]';
  $nif = $who['nif'] !== '' ? $who['nif'] : '[NIF — por preencher]';
  $addr = $who['address'] !== '' ? $who['address'] : '[morada — por preencher]';
  $mail = config('mail.from.address');
@endphp
<section class="hero small ck-hero"><div class="wrap"><a class="back" href="/home">← Voltar</a><h1>Política de Privacidade</h1><p class="sub">Versão de {{ \Carbon\Carbon::parse(config('marksuite.terms_version'))->format('d/m/Y') }}</p></div></section>
<section class="sec"><div class="wrap legal">

<h2>1. Responsável pelo tratamento</h2>
<p><b>{{ $name }}</b>, NIF {{ $nif }}, {{ $addr }}. Contacto para privacidade: <a href="mailto:{{ $mail }}">{{ $mail }}</a>.</p>
<p>Esta política segue a Lei da Protecção de Dados Pessoais (Lei n.º 22/11, de 17 de Junho). Quanto aos dados que uma empresa-cliente introduz no sistema (os seus clientes, colaboradores e fornecedores), o responsável é essa empresa e a MarkSuite actua apenas como subcontratada. Os pedidos sobre esses dados devem ser dirigidos à empresa.</p>

<h2>2. Dados que recolhemos e para quê</h2>
<ul>
<li><b>Registo, teste e compra:</b> nome da empresa, NIF, nome do responsável, email, telefone e morada. Para criar a conta, prestar o serviço e dar apoio (execução do contrato e diligências a seu pedido).</li>
<li><b>Pagamentos:</b> encomendas e comprovativos de transferência. Para confirmar o pagamento e cumprir obrigações legais.</li>
<li><b>Contacto e opinião:</b> o que escrever nos formulários. Para lhe responder (consentimento).</li>
<li><b>Segurança e funcionamento:</b> endereço IP, registos de acesso, actividade e erros. Para prevenir abusos e corrigir falhas.</li>
</ul>
<p>Os campos assinalados com * são obrigatórios; sem eles não é possível criar a conta. Os restantes são facultativos. Não pedimos dados sensíveis. Os avisos sobre a conta (acesso, pagamento, renovação, fim do teste) fazem parte do serviço. Pode opor-se a contactos comerciais a qualquer momento, sem custos.</p>

<h2>3. Com quem partilhamos</h2>
<p>Não vendemos dados. Recorremos a prestadores que os tratam na medida necessária:</p>
<ul>
<li>alojamento do sistema e envio de email (StackCP / Stackmail);</li>
<li>inteligência artificial (Google Gemini), quando o utilizador usa uma função de IA: recebe o pedido e os dados necessários para responder;</li>
<li>tipos de letra da página pública (Google Fonts), que recebem o endereço IP do visitante;</li>
<li>medição de publicidade (Pixel da Meta) nas páginas públicas (ver ponto 8).</li>
</ul>
<p>Também comunicamos dados quando a lei ou uma autoridade competente o exija.</p>

<h2>4. Transferências para fora de Angola</h2>
<p>Estes prestadores tratam dados em servidores fora de Angola. As transferências internacionais estão sujeitas aos artigos da Lei n.º 22/11 sobre a matéria, que exigem notificação à Agência de Protecção de Dados (APD) ou a sua autorização prévia, conforme o nível de protecção do país de destino.</p>

<h2>5. Durante quanto tempo</h2>
<ul>
<li>Dados da conta e do negócio: enquanto a conta existir, incluindo após o fim de uma subscrição, para permitir a reactivação, até pedir a eliminação.</li>
<li>Dados de pagamento e facturação: pelos prazos exigidos pela legislação fiscal e comercial.</li>
<li>Eventos de segurança: o período previsto é de 90 dias.</li>
<li>Cópias de segurança: são substituídas de forma rotativa.</li>
</ul>

<h2>6. Segurança</h2>
<p>Aplicamos, entre outras medidas: ligação cifrada, palavras-passe guardadas sob a forma de hash, separação dos dados por empresa, perfis de acesso, verificação em dois passos opcional e bloqueio de tentativas abusivas. Nenhum sistema é totalmente imune a riscos.</p>

<h2>7. Os seus direitos</h2>
<p>Tem direito a ser informado, a aceder aos seus dados, a corrigi-los, actualizá-los ou eliminá-los, a opor-se ao tratamento por razões legítimas, a retirar o consentimento e a não ficar sujeito a decisões exclusivamente automatizadas, nos termos da lei. Escreva para <a href="mailto:{{ $mail }}">{{ $mail }}</a>; podemos pedir que comprove a sua identidade. Pode ainda apresentar queixa à Agência de Protecção de Dados (APD).</p>

<h2>8. Cookies e armazenamento no navegador</h2>
<p>Nas páginas públicas do site usamos o Pixel da Meta (Facebook e Instagram) para medir visitas e registos e avaliar a nossa publicidade. A Meta usa cookies e recebe dados como o endereço IP, o navegador, a página visitada e a indicação de que houve um registo, e pode tratá-los fora de Angola, segundo a sua própria política de privacidade. Pode bloquear ou apagar estes cookies nas definições do navegador. O Pixel não é usado dentro do sistema nem na página de pagamento. Guardamos no navegador o carrinho de compras e a sessão do utilizador no sistema. Os formulários de contacto e de opinião e a área de administração usam um cookie técnico de sessão.</p>

<h2>9. Alterações</h2>
<p>Esta política pode ser actualizada. A versão em vigor é a publicada nesta página, e as alterações relevantes são comunicadas aos clientes.</p>
</div></section>
@endsection
