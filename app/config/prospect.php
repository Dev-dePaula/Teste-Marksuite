<?php

/**
 * Prospecção: fontes de empresas e leitura de sites feitas pelo nosso código (a IA só escreve dores e propostas).
 * `niches`: palavras do nicho (sem acentos, minúsculas) => filtros do OpenStreetMap (Overpass).
 */
return [
    'user_agent' => 'MarkSuite-Prospecting/1.0 (+' . env('APP_URL', 'https://teste.maksuite.net') . ')',

    // Servidores Overpass, por ordem; o público falha por falta de capacidade, por isso há alternativas.
    'overpass' => [
        'https://overpass-api.de/api/interpreter',
        'https://z.overpass-api.de/api/interpreter',
        'https://overpass.private.coffee/api/interpreter',
        'https://overpass.kumi.systems/api/interpreter',
    ],

    'site' => ['timeout' => 8, 'connect_timeout' => 4, 'max_bytes' => 1048576, 'max_redirects' => 3, 'pause_ms' => 400],

    'niches' => [
        ['words' => ['saude', 'clinica', 'medic', 'dentista', 'hospital', 'estetica'], 'filters' => ['["amenity"~"^(clinic|dentist|doctors|hospital)$"]', '["healthcare"]']],
        ['words' => ['farmacia'], 'filters' => ['["amenity"="pharmacy"]']],
        ['words' => ['restaura', 'comida', 'pizzaria', 'cafe', 'padaria'], 'filters' => ['["amenity"~"^(restaurant|cafe|fast_food)$"]', '["shop"="bakery"]']],
        ['words' => ['hotel', 'turismo', 'alojamento', 'hostel', 'pousada'], 'filters' => ['["tourism"~"^(hotel|guest_house|hostel|apartment|motel)$"]']],
        ['words' => ['escola', 'educacao', 'ensino', 'colegio', 'formacao', 'universidade', 'creche'], 'filters' => ['["amenity"~"^(school|college|university|kindergarten|training)$"]', '["office"="educational_institution"]']],
        ['words' => ['advogad', 'juridic', 'direito'], 'filters' => ['["office"="lawyer"]']],
        ['words' => ['imobili', 'imoveis', 'arrendamento'], 'filters' => ['["office"="estate_agent"]']],
        ['words' => ['contab', 'auditoria', 'consultoria', 'financ', 'seguro', 'fiscal'], 'filters' => ['["office"~"^(accountant|consulting|financial|insurance|tax_advisor|financial_advisor)$"]']],
        ['words' => ['constru', 'obras', 'engenharia', 'empreiteir', 'arquitect', 'eletric', 'canaliz'], 'filters' => ['["office"~"^(construction_company|architect|engineer)$"]', '["craft"~"^(builder|carpenter|electrician|plumber|roofer|painter|hvac)$"]']],
        ['words' => ['supermercado', 'retalho', 'comercio', 'loja', 'mercearia'], 'filters' => ['["shop"~"^(supermarket|convenience|general|department_store|clothes|hardware|doityourself)$"]']],
        ['words' => ['banco', 'cambio'], 'filters' => ['["amenity"~"^(bank|bureau_de_change)$"]']],
        ['words' => ['oficina', 'automovel', 'automovel', 'mecanica', 'carros', 'viatura'], 'filters' => ['["shop"~"^(car|car_repair|car_parts|tyres)$"]', '["amenity"="car_wash"]']],
        ['words' => ['tecnologia', 'informatica', 'software', 'telecom', 'computador'], 'filters' => ['["office"~"^(it|telecommunication)$"]', '["shop"~"^(computer|mobile_phone|electronics)$"]']],
        ['words' => ['logistica', 'transporte', 'frete', 'armazem'], 'filters' => ['["office"~"^(logistics|moving_company)$"]', '["industrial"~"warehouse|logistics"]']],
        ['words' => ['ginasio', 'fitness', 'desporto', 'academia'], 'filters' => ['["leisure"~"^(fitness_centre|sports_centre)$"]']],
        ['words' => ['beleza', 'cabeleir', 'barbeiro', 'salao'], 'filters' => ['["shop"~"^(hairdresser|beauty)$"]']],
        ['words' => ['agricultura', 'agro', 'fazenda', 'pecuaria'], 'filters' => ['["office"="agricultural"]', '["craft"="agricultural_engines"]', '["landuse"="farmyard"]']],
    ],
];
