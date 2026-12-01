<?php
declare(strict_types=1);

require_once __DIR__ . '/PublicInventory.php';
require_once __DIR__ . '/LkrPrice.php';

final class InventoryTools
{
    private array $tools = [];

    public function __construct(private PublicInventory $inventory)
    {
        $text = ['type' => 'string', 'minLength' => 1, 'maxLength' => 80];
        $price = ['type' => 'string', 'pattern' => LkrPrice::DECIMAL];
        $id = self::integer(1, 2147483647);
        $year = self::integer(1886, 2100);
        $limit = self::integer(1, $inventory->maxResults());
        $textFields = ['make', 'model', 'fuel_type', 'transmission', 'color', 'vehicle_condition'];
        $filters = array_fill_keys($textFields, $text) + [
            'min_price' => $price, 'max_price' => $price,
            'year' => $year, 'min_year' => $year, 'max_year' => $year,
            'max_mileage' => self::integer(0, 2147483647), 'engine_cc' => self::integer(0, 2147483647),
        ];
        $nullable = static fn (array $schema): array => ['anyOf' => [$schema, ['type' => 'null']]];
        $currency = ['const' => 'LKR'];
        $state = ['enum' => ['available', 'not_available_in_public_inventory']];
        $vehicle = self::object([
            'id' => $id, 'title' => ['type' => 'string'],
            ...array_fill_keys($textFields, $nullable(['type' => 'string'])),
            ...array_fill_keys(['year', 'mileage', 'engine_cc'], $nullable(['type' => 'integer'])),
            'price' => $price, 'priceCurrency' => $currency, 'status' => ['const' => 'available'],
            'coverUrl' => $nullable(['type' => 'string']),
            'galleryUrls' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 6],
        ]);
        $vehicle['required'] = array_keys($vehicle['properties']);
        $listingList = ['type' => 'array', 'items' => $vehicle, 'maxItems' => $inventory->maxResults()];
        $labels = ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => $inventory->maxResults()];
        $range = ['min_price' => $nullable($price), 'max_price' => $nullable($price), 'currency' => $currency];
        $byId = ['id' => $id];
        $search = function (array $args, ?string $forcedSort = null): array {
            $this->checkRanges($args);
            return $this->inventory->search($args, $args['limit'] ?? $this->inventory->maxResults(), $forcedSort ?? ($args['sort'] ?? 'featured'));
        };
        $this->register('search_vehicles', 'Search available listings. All filters are inclusive and combined with AND.',
            $filters + ['limit' => $limit, 'sort' => ['type' => 'string', 'enum' => PublicInventory::sortNames()]], [], $listingList, $search);
        $this->register('get_vehicle_details', 'Fetch one currently available listing by public ID.',
            $byId, ['id'], $nullable($vehicle), fn ($args) => $this->inventory->details([$args['id']])[$args['id']] ?? null);
        $this->register('get_vehicle_availability', 'Check recorded availability. Absence does not distinguish reserved, sold or unknown IDs.',
            $byId, ['id'], self::object(['id' => $id, 'status' => $state], ['id', 'status']),
            fn ($args) => ['id' => $args['id'], 'status' => self::status($this->inventory->isAvailable($args['id']))]);
        $this->register('compare_vehicles', 'Compare two to four distinct listing IDs. Price differences are absolute LKR amounts.',
            ['ids' => ['type' => 'array', 'items' => $id, 'minItems' => 2, 'maxItems' => 4, 'uniqueItems' => true]], ['ids'],
            self::object([
                'listings' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 4, 'items' => self::object(
                    ['id' => $id, 'status' => $state, 'vehicle' => $nullable($vehicle)], ['id', 'status', 'vehicle'])],
                'price_differences' => ['type' => 'array', 'maxItems' => 6, 'items' => self::object(
                    ['first_id' => $id, 'second_id' => $id, 'amount' => $price, 'currency' => $currency],
                    ['first_id', 'second_id', 'amount', 'currency'])],
            ], ['listings', 'price_differences']), fn ($args) => $this->compare($args['ids']));
        $this->register('get_available_brands', 'List distinct makes of available vehicles. The default limit is '
            . $this->discoveryLimit('get_available_brands') . '.',
            ['limit' => $limit], [], $labels, fn ($args) => $this->inventory->distinct('make', null,
                $args['limit'] ?? $this->discoveryLimit('get_available_brands')));
        $this->register('get_available_models', 'List distinct models, optionally limited to a make. The default limit is '
            . $this->discoveryLimit('get_available_models') . '.',
            ['make' => $text, 'limit' => $limit], [], $labels,
            fn ($args) => $this->inventory->distinct('model', $args['make'] ?? null,
                $args['limit'] ?? $this->discoveryLimit('get_available_models')));
        $this->register('get_price_range', 'Return exact public minimum and maximum prices, or nulls for empty stock.',
            ['make' => $text], [], self::object($range, array_keys($range)),
            fn ($args) => array_intersect_key($this->inventory->summary($args['make'] ?? null), $range));
        $this->register('get_lowest_priced_vehicles', 'Reuse vehicle search ordered by ascending listed price.',
            $filters + ['limit' => $limit], [], $listingList, fn ($args) => $search($args, 'price_asc'));
        $summary = ['count' => ['type' => 'integer', 'minimum' => 0]] + $range;
        $this->register('get_inventory_summary', 'Count available public listings and give the public price range.',
            ['make' => $text], [], self::object($summary, array_keys($summary)),
            fn ($args) => $this->inventory->summary($args['make'] ?? null));
    }

    public function contracts(): array
    {
        return array_map(static fn (array $tool) => array_diff_key($tool, ['handler' => true]), $this->tools);
    }

    public function discoveryLimit(string $name): ?int
    {
        return match ($name) {
            'get_available_brands' => min(10, $this->inventory->maxResults()),
            'get_available_models' => min(5, $this->inventory->maxResults()),
            default => null,
        };
    }

    public function correctRepeatedLetter(string $field, string $value, ?string $make): ?string
    {
        if (!in_array($field, ['make', 'model'], true) || !preg_match('/^[a-z][a-z0-9 -]{3,79}$/iD', $value)
            || !preg_match('/([a-z])\1/i', $value)) {
            return null;
        }
        $original = strtolower($value);
        $candidates = [$original];
        for ($index = 1; $index < strlen($original); $index++) {
            if ($original[$index] === $original[$index - 1] && ctype_alpha($original[$index])) {
                $candidates[] = substr_replace($original, '', $index, 1);
            }
        }
        $matches = $this->inventory->distinct($field, $make, 2, array_values(array_unique($candidates)));
        return count($matches) === 1 && strtolower($matches[0]) !== $original ? $matches[0] : null;
    }

    public function execute(string $name, array $arguments, array $excluded = [], array $preferences = []): array
    {
        $tool = $this->tools[$name] ?? null;
        if ($tool === null) {
            return ['error' => ['code' => 'unknown_tool', 'message' => 'Tool is not available.']];
        }
        try {
            $schema = $tool['inputSchema'];
            $arguments = $this->validatedArguments($name, $arguments);
            if (($excluded !== [] || $preferences !== []) && in_array($name, ['search_vehicles', 'get_lowest_priced_vehicles'], true)) {
                $allowed = array_flip(['make', 'model', 'fuel_type', 'transmission', 'color', 'vehicle_condition']);
                $negativeSoft = ['avoid_fuel_type' => 'fuel_type', 'avoid_color' => 'color'];
                if (array_diff_key($preferences, $allowed + $negativeSoft) || array_diff_key($excluded, $allowed + ['before_year' => true])) {
                    throw new InvalidArgumentException();
                }
                foreach ($excluded as $field => $values) {
                    if ($field === 'before_year') {
                        $excluded[$field] = self::validate($values, self::integer(1886, 2100));
                        continue;
                    }
                    if (!is_array($values) || !array_is_list($values) || count($values) > 3) {
                        throw new InvalidArgumentException();
                    }
                    $excluded[$field] = array_map(fn ($value) => self::validate($value, $schema['properties'][$field]), $values);
                }
                foreach ($preferences as $field => $value) {
                    $property = $schema['properties'][$negativeSoft[$field] ?? $field];
                    $preferences[$field] = self::validate($value, is_array($value) && isset($allowed[$field])
                        ? ['type' => 'array', 'minItems' => 2, 'maxItems' => 2, 'items' => $property] : $property);
                }
                $this->checkRanges($arguments);
                return ['data' => $this->inventory->search($arguments, $arguments['limit'] ?? $this->inventory->maxResults(),
                    $name === 'get_lowest_priced_vehicles' ? 'price_asc' : ($arguments['sort'] ?? 'featured'),
                    $excluded, $preferences)];
            }
            return ['data' => $tool['handler']($arguments)];
        } catch (InvalidArgumentException) {
            return ['error' => ['code' => 'invalid_arguments', 'message' => 'Arguments do not satisfy this tool contract.']];
        } catch (PDOException) {
            return ['error' => ['code' => 'inventory_unavailable', 'message' => 'Public inventory is temporarily unavailable.']];
        }
    }

    public function effectiveKey(string $name, array $arguments): string
    {
        $arguments = $this->validatedArguments($name, $arguments);
        foreach (['make', 'model', 'fuel_type', 'transmission', 'color', 'vehicle_condition'] as $field) {
            if (isset($arguments[$field]) && preg_match('/^[\x20-\x7e]+$/D', $arguments[$field])) {
                $arguments[$field] = strtolower($arguments[$field]);
            }
        }
        if ($name === 'search_vehicles') {
            $arguments += ['sort' => 'featured'];
        }
        if (in_array($name, ['search_vehicles', 'get_lowest_priced_vehicles'], true)) {
            $arguments += ['limit' => $this->inventory->maxResults()];
        }
        ksort($arguments);
        return $name . json_encode($arguments, JSON_THROW_ON_ERROR);
    }

    private function validatedArguments(string $name, array $arguments): array
    {
        $schema = $this->tools[$name]['inputSchema'];
        if (array_diff_key($arguments, $schema['properties']) || array_diff($schema['required'], array_keys($arguments))) {
            throw new InvalidArgumentException();
        }
        foreach ($arguments as $key => $value) {
            $arguments[$key] = self::validate($value, $schema['properties'][$key]);
        }
        return $arguments;
    }

    private function register(string $name, string $description, array $properties, array $required, array $result, Closure $handler): void
    {
        $error = self::object([
            'code' => ['enum' => ['unknown_tool', 'invalid_arguments', 'inventory_unavailable']],
            'message' => ['type' => 'string'],
        ], ['code', 'message']);
        $this->tools[$name] = [
            'name' => $name, 'description' => $description, 'inputSchema' => self::object($properties, $required),
            'outputSchema' => ['oneOf' => [self::object(['data' => $result], ['data']), self::object(['error' => $error], ['error'])]],
            'handler' => $handler,
        ];
    }

    private static function object(array $properties, array $required = []): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false];
    }

    private static function integer(int $min, int $max): array
    {
        return ['type' => 'integer', 'minimum' => $min, 'maximum' => $max];
    }

    private static function validate(mixed $value, array $schema): mixed
    {
        switch ($schema['type']) {
            case 'array':
                if (is_array($value) && array_is_list($value) && count($value) >= $schema['minItems']
                    && count($value) <= $schema['maxItems']) {
                    $items = array_map(fn ($item) => self::validate($item, $schema['items']), $value);
                    if (count(array_unique($items)) === count($items)) {
                        return $items;
                    }
                }
                break;
            case 'integer':
                if (is_int($value) && $value >= $schema['minimum'] && $value <= $schema['maximum']) {
                    return $value;
                }
                break;
            case 'string':
                if (!is_string($value) || strlen($value) > 320 || preg_match('//u', $value) !== 1) {
                    break;
                }
                if (isset($schema['pattern']) && preg_match('~' . $schema['pattern'] . '~D', $value) === 1) {
                    return $value;
                }
                if (isset($schema['enum']) && in_array($value, $schema['enum'], true)) {
                    return $value;
                }
                if (isset($schema['maxLength']) && !preg_match('/\p{Cc}/u', $value)) {
                    $trimmed = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $value);
                    if (preg_match('/[^\s\p{Z}\p{Cf}]/u', $trimmed)
                        && preg_match('/^.{1,' . $schema['maxLength'] . '}$/usD', $trimmed)) {
                        return $trimmed;
                    }
                }
                break;
        }
        throw new InvalidArgumentException();
    }

    private function checkRanges(array $args): void
    {
        $min = $args['min_year'] ?? 1886;
        $max = $args['max_year'] ?? 2100;
        if ($min > $max || (isset($args['year']) && ($args['year'] < $min || $args['year'] > $max))
            || (isset($args['min_price'], $args['max_price'])
                && LkrPrice::cents($args['min_price']) > LkrPrice::cents($args['max_price']))) {
            throw new InvalidArgumentException();
        }
    }

    private static function status(bool $available): string
    {
        return $available ? 'available' : 'not_available_in_public_inventory';
    }

    private function compare(array $ids): array
    {
        $available = $this->inventory->details($ids);
        $listings = [];
        $differences = [];
        foreach ($ids as $index => $id) {
            $current = $available[$id] ?? null;
            $listings[] = ['id' => $id, 'status' => self::status($current !== null), 'vehicle' => $current];
            foreach (array_slice($ids, 0, $index) as $prior) {
                if ($current !== null && isset($available[$prior])) {
                    $cents = abs(LkrPrice::cents($current['price']) - LkrPrice::cents($available[$prior]['price']));
                    $differences[] = ['first_id' => $prior, 'second_id' => $id, 'amount' => LkrPrice::format($cents), 'currency' => 'LKR'];
                }
            }
        }
        return ['listings' => $listings, 'price_differences' => $differences];
    }
}
