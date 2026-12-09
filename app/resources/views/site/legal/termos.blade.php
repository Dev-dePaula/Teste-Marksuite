@extends('site.layout', ['hideCart' => true])
@section('title', 'Termos de Utilização — MarkSuite')
@section('desc', 'Condições de utilização e subscrição do MarkSuite.')
@section('content')
@php
  $who = \App\Services\Store::issuer();
  $name = $who['name'] !== '' ? $who['name'] : '[nome legal da empresa — por preencher]';
  $nif = $who['nif'] !== '' ? $who['nif'] : '[NIF — por preencher]';
  $addr = $who['address'] !== '' ? $who['address'] : '[morada — por preencher]';
  $mail = config('mail.from.address');
@endphp
<section class="hero small ck-hero"><div class="wrap"><a class="back" href="/home">← Voltar</a><h1>Termos de Utilização</h1><p class="sub">Versão de {{ \Carbon\Carbon::parse(config('marksuite.terms_version'))->format('d/m/Y') }}</p></div></section>
<section class="sec"><div class="wrap legal">

<h2>1. Quem somos e objecto</h2>
<p>O MarkSuite é fornecido por <b>{{ $name }}</b>, NIF {{ $nif }}, com sede em {{ $addr }} ("MarkSuite"). Contacto: <a href="mailto:{{ $mail }}">{{ $mail }}</a>.</p>
<p>Estes termos regulam o acesso, o teste e a subscrição do software de gestão empresarial MarkSuite, vendido por módulos a empresas ("Cliente"). Ao assinalar a aceitação, o Cliente celebra este contrato por via electrónica. Quem aceita declara ter poderes para vincular a empresa.</p>

<h2>2. Conta e utilizadores</h2>
<p>O Cliente deve fornecer dados verdadeiros e actualizados. É responsável pelos utilizadores que cria, pelos perfis que lhes atribui, pela confidencialidade das credenciais e por tudo o que for feito com elas. Deve comunicar de imediato qualquer acesso indevido.</p>

<h2>3. Teste gratuito</h2>
<p>O teste dura {{ (int) config('marksuite.trial_days', 7) }} dias, sem pagamento nem compromisso. No fim, os módulos não adquiridos ficam bloqueados; não há cobrança automática.</p>

<h2>4. Preços, pagamento e duração</h2>
<ul>
<li>Os preços são apresentados em Kwanzas, por módulo e por mês, na página antes da compra.</li>
<li>O pagamento é feito por transferência bancária (IBAN), com envio do comprovativo. O acesso é activado após a confirmação do pagamento.</li>
<li>Cada pagamento activa o módulo por um mês. Não existe renovação ou débito automático.</li>
<li>Sem renovação, o módulo é bloqueado no fim do período e os dados são conservados para eventual reactivação.</li>
<li>Uma alteração de preço só se aplica a períodos ainda não pagos.</li>
<li>Pedidos de reembolso são analisados caso a caso, sem prejuízo dos direitos previstos na lei.</li>
</ul>

<h2>5. Facturação e obrigações fiscais</h2>
<p><b>{{ \App\Support\SiteModules::FISCAL_NOTE }}</b></p>
<p>Enquanto não houver validação nos termos do Regime Jurídico das Facturas (Decreto Presidencial n.º 71/25, de 20 de Março) e das regras da Administração Geral Tributária (AGT), o Cliente não deve usar o MarkSuite como software de facturação para fins fiscais e deve emitir as suas facturas pelos meios legalmente admitidos.</p>
<p>O Cliente é o único responsável pelas suas declarações, impostos, contabilidade e arquivo legal. Os cálculos e relatórios do sistema são um apoio e não substituem um contabilista.</p>

<h2>6. Inteligência artificial</h2>
<p>As funções de IA usam serviços de terceiros e podem produzir respostas incompletas ou erradas. O Cliente deve rever os textos, dados e sugestões antes de os usar ou enviar. Não deve introduzir nessas funções dados sensíveis.</p>

<h2>7. Utilização permitida</h2>
<p>É proibido: usar o sistema para fins ilícitos; tentar aceder a dados de outras empresas; contornar limites ou mecanismos de segurança; introduzir código malicioso; copiar, revender ou descompilar o software sem autorização escrita.</p>
<p><b>Prospecção e comunicações comerciais:</b> o Cliente é o remetente e o responsável. Só pode contactar quem a lei permita. Nos termos da Lei n.º 22/11, a publicidade por via electrónica exige consentimento inequívoco e expresso, salvo as excepções legais, e o destinatário pode opor-se a qualquer momento, sem custos.</p>

<h2>8. Protecção dos dados do Cliente</h2>
<p>Os dados que o Cliente introduz pertencem-lhe. Quanto aos dados pessoais neles contidos, o Cliente é o responsável pelo tratamento e a MarkSuite actua como subcontratada (Lei n.º 22/11, de 17 de Junho). A MarkSuite compromete-se a:</p>
<ul>
<li>tratar esses dados apenas para prestar o serviço e segundo as instruções do Cliente;</li>
<li>aplicar medidas técnicas e organizativas de segurança e exigir sigilo a quem tenha acesso;</li>
<li>não os vender nem os comunicar a terceiros, salvo aos prestadores indicados na <a href="/home/privacidade">Política de Privacidade</a> ou por obrigação legal;</li>
<li>informar o Cliente, sem demora, de incidentes de segurança que afectem os seus dados;</li>
<li>apoiar o Cliente na resposta aos pedidos dos titulares;</li>
<li>no fim do contrato, a pedido, entregar os dados num formato de uso comum e eliminá-los, salvo os que a lei mande conservar.</li>
</ul>
<p>O Cliente garante que recolheu os dados licitamente e que cumpriu os seus próprios deveres de informação e de notificação ou autorização junto da Agência de Protecção de Dados (APD).</p>

<h2>9. Disponibilidade e suporte</h2>
<p>A MarkSuite procura manter o serviço disponível e seguro, mas não garante funcionamento ininterrupto nem isento de erros. Pode haver interrupções para manutenção ou por falhas de terceiros. O Cliente deve guardar cópias dos documentos essenciais.</p>

<h2>10. Propriedade intelectual</h2>
<p>O software, a marca e os conteúdos da plataforma pertencem à MarkSuite ou aos seus licenciantes. A subscrição concede uma licença de utilização não exclusiva e intransmissível durante o período pago.</p>

<h2>11. Responsabilidade</h2>
<p>Na medida permitida por lei, a MarkSuite não responde por lucros cessantes, danos indirectos ou decisões tomadas com base na informação do sistema, e a sua responsabilidade total limita-se ao valor pago pelo Cliente nos 12 meses anteriores ao facto. Este limite não se aplica em caso de dolo ou culpa grave, nem afasta direitos que a lei não permita afastar, incluindo os da legislação de defesa do consumidor.</p>

<h2>12. Suspensão e cessação</h2>
<p>O Cliente pode deixar de renovar a qualquer momento. A MarkSuite pode suspender o acesso em caso de falta de pagamento, risco de segurança ou violação destes termos, informando o Cliente do motivo.</p>

<h2>13. Alterações</h2>
<p>Alterações relevantes são comunicadas por email ou na plataforma antes de produzirem efeito e não se aplicam retroactivamente. Se não concordar, o Cliente pode não renovar.</p>

<h2>14. Lei aplicável e litígios</h2>
<p>Aplica-se a lei da República de Angola. As partes procuram uma solução amigável; na falta dela, é competente o Tribunal da Comarca de Luanda, sem prejuízo das normas imperativas sobre competência.</p>
</div></section>
@endsection
