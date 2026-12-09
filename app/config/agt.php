<?php

// Validação do programa de facturação pela AGT. A chave privada é do PRODUTOR do software (uma para toda a plataforma) e nunca sai do servidor.
return [
    'private_key'        => env('SIGN_PRIVATE_KEY'),
    'private_key_path'   => env('SIGN_PRIVATE_KEY_PATH'),
    'key_version'        => (int) env('SIGN_KEY_VERSION', 1),
    'algo'               => env('SIGN_ALGO', 'RSA-SHA1'),   // SHA-1 é o definido nas regras de validação
    'certificate_number' => env('AGT_CERTIFICATE_NUMBER'),  // ex.: 123/AGT/2026 — só depois de a AGT o atribuir
    'producer_nif'       => env('AGT_PRODUCER_NIF'),
    'product_id'         => env('AGT_PRODUCT_ID', 'MarkSuite/MARK DECCOR - PRESTACAO DE SERVICOS, LDA'),
    'product_version'    => env('AGT_PRODUCT_VERSION', '1.0'),
];
