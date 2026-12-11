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

    // Cidades de Angola cujos dados se trazem do OpenStreetMap para a tabela osm_places (comando prospect:osm-fetch).
    'cities' => ['Luanda', 'Benguela', 'Huambo', 'Lubango', 'Lobito', 'Cabinda', 'Malanje', 'Namibe', 'Uíge', 'Soyo', 'Kuito', 'Menongue', 'Saurimo', 'Ondjiva', 'Luena', 'Sumbe', 'Caxito'],

    /**
     * Nichos: `words` (sem acentos, minúsculas) reconhecem o texto do utilizador; `tags` (chave OSM => valores, ou true = qualquer)
     * geram o filtro Overpass e classificam cada local importado.
     */
    'niches' => [
        ['key' => 'saude', 'words' => ['saude', 'clinica', 'medic', 'dentista', 'hospital', 'estetica'], 'tags' => ['amenity' => ['clinic', 'dentist', 'doctors', 'hospital'], 'healthcare' => true]],
        ['key' => 'farmacia', 'words' => ['farmacia'], 'tags' => ['amenity' => ['pharmacy']]],
        ['key' => 'restauracao', 'words' => ['restaura', 'comida', 'pizzaria', 'cafe', 'padaria'], 'tags' => ['amenity' => ['restaurant', 'cafe', 'fast_food'], 'shop' => ['bakery']]],
        ['key' => 'hotelaria', 'words' => ['hotel', 'turismo', 'alojamento', 'hostel', 'pousada'], 'tags' => ['tourism' => ['hotel', 'guest_house', 'hostel', 'apartment', 'motel']]],
        ['key' => 'educacao', 'words' => ['escola', 'educacao', 'ensino', 'colegio', 'formacao', 'universidade', 'creche'], 'tags' => ['amenity' => ['school', 'college', 'university', 'kindergarten', 'training'], 'office' => ['educational_institution']]],
        ['key' => 'juridico', 'words' => ['advogad', 'juridic', 'direito'], 'tags' => ['office' => ['lawyer', 'notary']]],
        ['key' => 'imobiliario', 'words' => ['imobili', 'imoveis', 'arrendamento'], 'tags' => ['office' => ['estate_agent']]],
        ['key' => 'contabilidade', 'words' => ['contab', 'auditoria', 'consultoria', 'financ', 'seguro', 'fiscal'], 'tags' => ['office' => ['accountant', 'consulting', 'financial', 'insurance', 'tax_advisor', 'financial_advisor']]],
        ['key' => 'construcao', 'words' => ['constru', 'obras', 'engenharia', 'empreiteir', 'arquitect', 'eletric', 'canaliz'], 'tags' => ['office' => ['construction_company', 'architect', 'engineer'], 'craft' => ['builder', 'carpenter', 'electrician', 'plumber', 'roofer', 'painter', 'hvac']]],
        ['key' => 'retalho', 'words' => ['supermercado', 'retalho', 'comercio', 'loja', 'mercearia'], 'tags' => ['shop' => ['supermarket', 'convenience', 'general', 'department_store', 'clothes', 'hardware', 'doityourself']]],
        ['key' => 'banca', 'words' => ['banco', 'cambio'], 'tags' => ['amenity' => ['bank', 'bureau_de_change']]],
        ['key' => 'automovel', 'words' => ['oficina', 'automovel', 'mecanica', 'carros', 'viatura'], 'tags' => ['shop' => ['car', 'car_repair', 'car_parts', 'tyres'], 'amenity' => ['car_wash']]],
        ['key' => 'tecnologia', 'words' => ['tecnologia', 'informatica', 'software', 'telecom', 'computador'], 'tags' => ['office' => ['it', 'telecommunication'], 'shop' => ['computer', 'mobile_phone', 'electronics']]],
        ['key' => 'logistica', 'words' => ['logistica', 'transporte', 'frete', 'armazem'], 'tags' => ['office' => ['logistics', 'moving_company']]],
        ['key' => 'fitness', 'words' => ['ginasio', 'fitness', 'desporto', 'academia'], 'tags' => ['leisure' => ['fitness_centre', 'sports_centre']]],
        ['key' => 'beleza', 'words' => ['beleza', 'cabeleir', 'barbeiro', 'salao'], 'tags' => ['shop' => ['hairdresser', 'beauty']]],
        ['key' => 'agricultura', 'words' => ['agricultura', 'agro', 'fazenda', 'pecuaria'], 'tags' => ['office' => ['agricultural']]],
    ],
];
