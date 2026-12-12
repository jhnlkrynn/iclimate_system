<?php

// 2026-12-12: mga nakapirming salita ng popup at listahan ng payo para sa magsasaka (App\Support\FarmerAdvisoryView).
return [
    'source' => [
        'pagasa' => 'PAGASA',
        'mao' => 'Municipal Agriculture Office (MAO)',
        'iclimate' => 'iClimate, batay sa forecast ng panahon',
    ],
    'eyebrow' => [
        'pagasa' => 'Opisyal na Payo ng PAGASA',
        'mao' => 'Payo mula sa Municipal Agriculture Office',
        'iclimate' => 'Payo sa bukid mula sa iClimate',
    ],
    'area' => [
        'barangay' => 'Barangay :barangay, Lian',
        'all' => 'Lahat ng barangay sa Lian',
        'farmer_barangay' => 'Barangay :barangay, Lian, Batangas',
        'farmer_all' => 'Lian, Batangas',
    ],
    'alert' => [
        'moderate' => 'Antas ng babala: Katamtaman',
        'high' => 'Antas ng babala: Mataas',
        'critical' => 'Antas ng babala: Napakataas',
    ],
    'note' => [
        'pagasa' => 'Batay ang payong ito sa impormasyon ng PAGASA tungkol sa panahon sa Lian o Batangas.',
        'forecast' => 'Batay ang payong ito sa forecast ng panahon. Maaaring iba ang kondisyon sa inyong bukid, kaya tingnan muna ang bukid.',
        'official' => 'Kapag masama ang panahon, laging sundin ang opisyal na anunsyo ng PAGASA at ng lokal na pamahalaan.',
    ],
    'effect_fallback' => 'Maaaring maapektuhan ng panahon ang palayan ngayong araw.',
    'translated_from_english' => 'Isinalin mula sa Ingles ng :source.',
    'show_original' => 'Tingnan ang orihinal (Ingles)',
];
