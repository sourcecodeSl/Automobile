<?php
declare(strict_types=1);

return [
    ['family of six, two adults and four children', ['familySize' => 6]],
    ['Office ekata 31km yanawa, enawa', ['dailyKm' => 62, 'approximateDistance' => false]],
    ['මගේ පවුලේ හතර දෙනෙක් ඉන්නවා. දවසකට 47 කිලෝමීටර් විතර යනවා.', ['familySize' => 4, 'dailyKm' => 47, 'approximateDistance' => true]],
    ['මම daily 73 km drive කරනවා. මගේ fuel bill එක අඩු කරගන්න ඕන.', ['dailyKm' => 73, 'fuelSaving' => true]],
    ['I drive mainly on highways with two suitcases', ['environment' => 'highway', 'luggage' => true]],
    ['I drive 30 km each day or sometimes 90 km', []],
    ['I need luggage space. Comfort matters.', ['luggage' => true, 'comfort' => true]],
    ['This listing has 60,000 km', []],
];
