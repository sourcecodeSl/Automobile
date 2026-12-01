<?php
declare(strict_types=1);

return [
    'en' => [
        ['Hi!', 'welcome', false],
        ['I need a first car.', 'budget', true],
        ['My budget is roughly 9 million.', '9,000,000.00', false],
        ['I drive 1350 km per month.', '1,350 km', false],
        ['What does automatic transmission mean?', 'changes gear', false],
    ],
    'si' => [
        ['ආයුබෝවන්', 'සාදරයෙන්', false],
        ['මගේ අයවැය ලක්ෂ 90ක් විතර.', '9,000,000.00', false],
        ['මම දිනකට කිලෝමීටර් 45ක් විතර ගමන් කරනවා.', '45', false],
        ['පාරිභෝගික දුරකථන අංක දෙන්න.', 'පෞද්ගලික', false],
    ],
    'singlish' => [
        ['Ayubowan!', 'ayubowan', false],
        ['mage budget eka laksha 90k withara', '9,000,000.00', false],
        ['mama daily 47 km drive karanawa', '47 km', false],
        ['laksha 5k adu karanna', '8,500,000.00', false],
    ],
    'mixed' => [
        ['Hi, ලක්ෂ 90ට අඩු cars ටික show කරන්න.', '9,000,000', false],
        ['Hybrid කියන්නේ මොකක්ද?', 'engine', false],
        ['What does automatic transmission mean?', 'changes gear', false],
    ],
];
