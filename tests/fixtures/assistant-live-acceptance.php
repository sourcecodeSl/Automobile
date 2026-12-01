<?php
declare(strict_types=1);

// Frozen synthetic dialogues. Both providers receive the same turns and scorecard.
// Row columns: message, route, permitted final tool(s), expected card IDs, reply evidence.
return [
    'en' => [
        ['Show available Toyota cars under 11 million.', 'local', ['search_vehicles'], [101, 102, 104, 105], []],
        ['Reduce my budget by 1 million.', 'local', ['search_vehicles'], [105, 102], []],
        ['What is the mileage of the first vehicle?', 'local', ['get_vehicle_details'], [105], ['12,800 km']],
        ['Compare the first two.', 'local', ['compare_vehicles'], [105, 102], ['LKR 3,799,999.99']],
        ['I’m sharing this shortlist with my partner. For the Vitz and the Aqua, can you put their gearbox types and engine sizes side by side?', 'model',
            ['compare_vehicles', 'get_vehicle_details'], [105, 102], ['Manual', 'Automatic', '996 cc', '1,490 cc']],
    ],
    'si' => [
        ['ලක්ෂ 50ට අඩුවෙන් වාහන තියෙනවද?', 'local', ['search_vehicles'], [115], ['4,500,000.00']],
        ['ඒ වාහනය තවම තියෙනවද?', 'local', ['get_vehicle_availability'], [], ['දැනට ලබාගන්න පුළුවන්']],
        ['ඒ වාහනයේ මිල කීයද?', 'local', ['get_vehicle_details'], [115], ['4,500,000.00']],
        ['ගෙන්වන වියදම් කීයද?', 'local', [], [], ['විකුණුම් කණ්ඩායමෙන් විමසන්න']],
        ['ගෙදර අයට කියන්න මේ කාර් එක හදපු වසරයි, මුලින් ලියාපදිංචි කරපු වසරයි වෙන වෙනම දැනගන්න පුළුවන්ද?', 'model',
            ['get_vehicle_details'], [115], ['2017', 'ලියාපදිංචි වසර', 'සඳහන් නැහැ']],
    ],
    'singlish' => [
        ['Laksa 50 ta adu wahana monada thiyenne?', 'local', ['search_vehicles'], [115], ['4,500,000.00']],
        ['Budget eka laksha 55 karanna.', 'local', ['search_vehicles'], [115, 122], []],
        ['Compare palaweni dekama.', 'local', ['compare_vehicles'], [115, 122], ['LKR 700,000.00']],
        ['Palaweni eka pennanna.', 'local', ['get_vehicle_details'], [115], ['29,800 km']],
        ['Issella pennapu Mirage eka gana gedarata kiyanna one. Eke duwala thiyena dura saha palaweni registration year eka wenama kiyannako.', 'model',
            ['get_vehicle_details'], [122], ['41,700 km', 'Registration year', 'Sandahan naha']],
    ],
    'mixed' => [
        ['ලක්ෂ 60ට අඩු cars show කරන්න.', 'local', ['search_vehicles'], [115, 122, 124], []],
        ['මට automatic car එකක් ඕනේ.', 'local', ['search_vehicles'], [124], ['5,600,000.00']],
        ['ඒකේ mileage එක කීයද?', 'local', ['get_vehicle_details'], [124], ['45,100 km']],
        ['ඒකේ price එක කීයද?', 'local', ['get_vehicle_details'], [124], ['5,600,000.00']],
        ['මේ Wagon එක ගැන insurance form එකකට manufacture year එක, fuel type එකයි engine size එකයි හරියට වෙන වෙනම කියන්න පුළුවන්ද?', 'model',
            ['get_vehicle_details'], [124], ['2023', 'Petrol', '659 cc']],
    ],
];
