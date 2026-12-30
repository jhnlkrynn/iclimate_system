<?php

/*
|--------------------------------------------------------------------------
| Seed and fertilizer rates of the Yield & Input Calculator
|--------------------------------------------------------------------------
|
| Every rate here is copied from an official document named in "sources". Change a rate only together with its source.
| While "approved" is false the calculator shows no amounts and tells the reader to ask the MAO.
*/

return [
    // Approved by the project owner on 2026-12-29. Set to false to hide every amount (for example while a rate is changed).
    'approved' => true,

    // Seeds in kilograms per hectare, transplanted rice.
    'seeds' => [
        'Inbred' => ['min' => 20, 'max' => 40, 'source' => 'palaycheck_2022'],
        'Hybrid' => ['min' => 15, 'max' => 20, 'source' => 'gap_rice'],
    ],

    // Bags (50 kg) per hectare by target harvest in tons per hectare, the same for every variety. The guide prints whole
    // tons only (3-4, 5-6, 7-8), so an estimate is rounded to the nearest ton; outside 3-8 no amount is shown.
    'fertilizer' => [
        'source' => 'abonong_swak',
        'organic_bags' => 10,
        'plans' => [
            ['from' => 3, 'to' => 4, 'complete' => 1, 'urea' => 1],
            ['from' => 5, 'to' => 6, 'complete' => 2, 'urea' => 2],
            ['from' => 7, 'to' => 8, 'complete' => 2, 'urea' => 4],
        ],
    ],

    'sources' => [
        'palaycheck_2022' => [
            'title' => 'PalayCheck System for Irrigated Lowland Rice, 2022 Revised Edition (Key Check 4)',
            'publisher' => 'DA-PhilRice',
            'url' => 'https://www.philrice.gov.ph/wp-content/uploads/2023/02/PalayCheck-System-2022-Revised-Edition.pdf',
        ],
        'gap_rice' => [
            'title' => 'Code of Good Agricultural Practices for Rice (PNS/BAFS 141)',
            'publisher' => 'DA-BAFS and PhilRice',
            'url' => 'https://www.bafs.da.gov.ph/wp-content/uploads/2025/04/GAP_RICE_revised_12.10.2020.pdf',
        ],
        'abonong_swak' => [
            'title' => 'Abonong Swak',
            'publisher' => 'Department of Agriculture (BSWM, ATI, PhilRice, RFOs)',
            'url' => 'https://www.philrice.gov.ph/wp-content/uploads/2023/02/Abonong-Swak.pdf',
        ],
    ],

    // Trial yields outside this range (kg/ha) are typing mistakes in the catalogue and are left out of the ranking.
    'catalogue_yield_range' => [500, 15000],

    // How many varieties of each type (inbred, hybrid) the table lists.
    'varieties_per_type' => 2,
];
