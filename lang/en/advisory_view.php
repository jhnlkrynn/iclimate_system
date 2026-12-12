<?php

// 2026-12-12: fixed words of the farmer advisory popup and list (App\Support\FarmerAdvisoryView), so they follow the
// chosen language like the rest of the page.
return [
    'source' => [
        'pagasa' => 'PAGASA',
        'mao' => 'Municipal Agriculture Office (MAO)',
        'iclimate' => 'iClimate, based on the weather forecast',
    ],
    'eyebrow' => [
        'pagasa' => 'Official PAGASA Advisory',
        'mao' => 'Advice from the Municipal Agriculture Office',
        'iclimate' => 'Farm advice from iClimate',
    ],
    'area' => [
        'barangay' => 'Barangay :barangay, Lian',
        'all' => 'All barangays in Lian',
        'farmer_barangay' => 'Barangay :barangay, Lian, Batangas',
        'farmer_all' => 'Lian, Batangas',
    ],
    'alert' => [
        'moderate' => 'Alert level: Moderate',
        'high' => 'Alert level: High',
        'critical' => 'Alert level: Critical',
    ],
    'note' => [
        'pagasa' => 'This advice is based on PAGASA weather information for Lian or Batangas.',
        'forecast' => 'This advice is based on the weather forecast. Conditions on your farm may be different, so check your field first.',
        'official' => 'During severe weather, always follow official PAGASA and local government safety announcements.',
    ],
    'effect_fallback' => 'Weather conditions may affect rice fields today.',
    'translated_from_english' => 'Translated from the English of :source.',
    'show_original' => 'See the original (English)',
];
