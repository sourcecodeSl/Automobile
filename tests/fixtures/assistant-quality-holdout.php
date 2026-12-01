<?php
declare(strict_types=1);

$scenarios = [
    ['en', 'Find available Toyota vehicles below LKR 9,200,000', '9199999.99', 920000000, ['make' => 'Toyota']],
    ['si', 'රුපියල් 8,750,000ට අඩුවෙන් කාර් තියෙනවද?', '8749999.99', 875000000, []],
    ['singlish', 'Laksh 87.5 ta wada adu vahana monawada tiyenawada?', '8749999.99', 875000000, []],
    ['mixed', 'Rs. 4,500,000ට අඩු vehicles show කරන්න', '4499999.99', 450000000, []],
];
return array_map(static fn (array $case): array => [
    'id' => $case[0] . '-holdout', 'language' => $case[0], 'intent' => 'inventory', 'messages' => [$case[1]],
    'normalizedConstraints' => ['max_price' => $case[2]] + $case[4], 'permittedTools' => ['search_vehicles'],
    'eligible' => ['maxExclusiveCents' => $case[3]] + $case[4], 'requiredFacts' => ['price', 'status'],
    'prohibitedClaims' => ['listing_id', 'unverified_specs', 'unavailable_vehicle'],
], $scenarios);
