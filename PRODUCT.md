# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

O cliente principal é a direcção de uma PME em Angola, onde a empresa se organiza por funções: Director-Geral, CFO, Comercial, Projectos e Pessoas. O Director-Geral é o titular da conta, convida a equipa e decide a compra de módulos. Cada perfil lê a informação da empresa e escreve apenas nas áreas que lhe cabem.

## Product Purpose

ERP multiempresa vendido por módulos, para a direcção de uma PME gerir comercial, finanças, contabilidade, projectos, pessoas, operações e decisões. Cada empresa-cliente tem o seu espaço isolado e usa apenas os módulos que comprou.

## Positioning

- Paga-se só pelos módulos usados: cada um é comprado em separado, por mês, sem contratos longos.
- Feito para Angola: Kwanzas, IVA, IVA cativo, retenção na fonte, pagamento por IBAN e português de Angola.
- Gestão ligada num só sítio: comercial, finanças, contabilidade, projectos e decisões partilham os mesmos dados.
- IA e automação como parte do produto: prospecção, assistente e alertas (ver a restrição sobre a chave de IA).

## Operating Context

- Compra: vitrine pública em `/home`, carrinho, dados da empresa, transferência por IBAN, envio do comprovativo e confirmação manual pelo super admin. A empresa fica bloqueada até à confirmação.
- Subscrição: cada pagamento activa o módulo por 1 mês, com avisos por email antes de expirar. No fim, o módulo fecha e os dados ficam guardados.
- Existe também um teste de 7 dias criado por um agente de vendas no WhatsApp.
- Uso diário: aplicação web com Centro de Comando; envio de documentos a clientes por email e WhatsApp.
- Operação da plataforma: painel `/superadmin` para empresas, preços, encomendas, conteúdo da home, leads e segurança.

## Capabilities and Constraints

- 15 módulos vendáveis: CRM, Prospecção IA, Projectos, Financeiro, Faturação, Contabilidade, Pessoas, Operações, Decisões, Memória Corporativa, Estratégia (OKR), Relatórios (BI), Central de Análise, Automação & IA e Universidade.
- Base incluída em qualquer conta: Centro de Comando, Empresas, Configurações, Tutorial, Monitorização e Módulos.
- **Certificação AGT:** o responsável pelo produto declarou em 05/12/2026 que está em processo de certificação. O programa continua não validado: os documentos não têm valor fiscal e a fatura-recibo da plataforma deve ser tratada como comprovativo de pagamento. Nunca afirmar "certificado" ou "validado". O repositório não regista data nem referência do pedido.
- **IA:** em 04/12/2026 a chave de IA estava vazia no servidor. Confirmar que está activa antes de promover ou vender IA e Prospecção IA.
- **Preços:** em 04/12/2026 só o CRM tinha preço definido; módulos sem preço aparecem como "Sob consulta" e não se compram.
- Pagamento apenas por transferência IBAN, com confirmação manual.
- Ainda não existem termos de utilização nem política de privacidade.
- Técnica: Laravel 12, ERP em React compilado para `public/app`, vitrine em Blade, SQLite em alojamento partilhado, CSP que só permite scripts do próprio domínio.

## Brand Commitments

- Nome MarkSuite e o logótipo actual (`app/public/logo.png`).
- Paleta do sistema, igual à do ERP (`app/frontend/src/styles.css`): azul-marinho `#0B1220`, azul `#2563EB`, conteúdo claro e cartões brancos. Substitui o preto e dourado (decisão de 05/12/2026).
- Português de Angola formal, com a grafia usada no produto ("projectos", "factura", "equipa").

## Evidence on Hand

- Funcionalidades reais descritas por módulo em `app/app/Support/SiteModules.php`.
- As imagens de produto da home são maquetas (`app/resources/views/site/partials/mock.blade.php`), salvo imagens carregadas no painel; não são capturas do sistema.
- Não há clientes reais. Não existem testemunhos, números de clientes, casos de estudo nem métricas de resultados: nada disso pode ser apresentado ou inventado.
- Estado e lacunas: `docs/Ficha-Tecnica-MarkSuite.pdf` e `docs/MarkSuite-Estado-do-Sistema.pdf`, ambos de 04/12/2026.

## Product Principles

1. Só prometer o que o sistema faz hoje, sobretudo em matéria fiscal e de IA.
2. O cliente compra apenas o que precisa; preço, validade e estado de cada módulo são sempre claros.
3. Falar para quem dirige a empresa: decisões, dinheiro, prazos e riscos antes de detalhes técnicos.
4. Respeitar o contexto de Angola em moeda, regras fiscais, meios de pagamento e língua.
5. Cada empresa vê só o que é seu, e cada perfil faz só o que lhe compete.
