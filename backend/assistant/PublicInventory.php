<?php
declare(strict_types=1);

final class PublicInventory
{
    private const SORTS = [
        'featured' => 'sort_order DESC, id DESC',
        'price_asc' => 'assistant_public_vehicles.price ASC, id ASC',
        'price_desc' => 'assistant_public_vehicles.price DESC, id ASC',
        'year_desc' => 'year IS NULL, year DESC, id ASC',
        'mileage_asc' => 'mileage IS NULL, mileage ASC, id ASC',
    ];

    public function __construct(private PDO $db, private int $maxResults)
    {
        if ($maxResults < 1 || $maxResults > 25) {
            throw new InvalidArgumentException('Invalid inventory result cap');
        }
    }

    public function available(int $limit): array
    {
        return $this->search([], $limit, 'featured');
    }

    public function maxResults(): int
    {
        return $this->maxResults;
    }

    public static function sortNames(): array
    {
        return array_keys(self::SORTS);
    }

    public function search(array $filters, int $limit, string $sort, array $excluded = [], array $preferences = []): array
    {
        $bindings = [];
        $conditions = [];
        foreach (['make', 'model', 'fuel_type', 'transmission', 'color', 'vehicle_condition'] as $field) {
            if (isset($filters[$field])) {
                $conditions[] = "BINARY LOWER($field) = BINARY LOWER(?)";
                $bindings[] = $filters[$field];
            }
        }
        $ranges = [
            'min_price' => 'price >= CAST(? AS DECIMAL(14,2))',
            'max_price' => 'price <= CAST(? AS DECIMAL(14,2))',
            'year' => 'year = ?', 'min_year' => 'year >= ?', 'max_year' => 'year <= ?',
            'max_mileage' => 'mileage <= ?', 'engine_cc' => 'engine_cc = ?',
        ];
        foreach ($ranges as $key => $condition) {
            if (isset($filters[$key])) {
                $conditions[] = $condition;
                $bindings[] = $filters[$key];
            }
        }
        $priority = [];
        $priorityValues = [];
        if (isset($excluded['before_year'])) {
            $conditions[] = 'year >= ?';
            $bindings[] = $excluded['before_year'];
        }
        foreach (['make', 'model', 'fuel_type', 'transmission', 'color', 'vehicle_condition'] as $field) {
            foreach ($excluded[$field] ?? [] as $value) {
                $conditions[] = "BINARY LOWER($field) <> BINARY LOWER(?)";
                $bindings[] = $value;
            }
            if (isset($preferences[$field])) {
                $values = (array) $preferences[$field];
                $placeholders = implode(', ', array_fill(0, count($values), 'BINARY LOWER(?)'));
                $priority[] = "CASE WHEN BINARY LOWER($field) IN ($placeholders) THEN 1 ELSE 0 END";
                array_push($priorityValues, ...$values);
            }
        }
        foreach (['fuel_type', 'color'] as $field) {
            if (isset($preferences["avoid_$field"])) {
                $priority[] = "CASE WHEN BINARY LOWER($field) <> BINARY LOWER(?) THEN 1 ELSE 0 END";
                $priorityValues[] = $preferences["avoid_$field"];
            }
        }
        array_push($bindings, ...$priorityValues);
        return $this->listings($conditions, $bindings, $limit, $sort, priority: $priority);
    }

    public function details(array $ids): array
    {
        if ($ids === [] || count($ids) > 25) {
            throw new InvalidArgumentException('Invalid listing ID count');
        }
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        return array_column($this->listings(["id IN ($marks)"], $ids, count($ids), 'featured', 25), null, 'id');
    }

    public function isAvailable(int $id): bool
    {
        $statement = $this->db->prepare('SELECT id FROM assistant_public_vehicles WHERE id = ?');
        $statement->execute([$id]);
        return $statement->fetchColumn() !== false;
    }

    public function distinct(string $field, ?string $make, int $limit, array $candidates = []): array
    {
        $cap = $candidates === [] ? $this->maxResults : 2;
        if (!in_array($field, ['make', 'model'], true) || $limit < 1 || $limit > $cap || count($candidates) > 80) {
            throw new InvalidArgumentException('Invalid inventory enumeration');
        }
        $where = "$field IS NOT NULL AND TRIM($field) <> ''";
        $bindings = [];
        if ($make !== null) {
            $where .= ' AND BINARY LOWER(make) = BINARY LOWER(?)';
            $bindings[] = $make;
        }
        if ($candidates !== []) {
            $placeholders = implode(', ', array_fill(0, count($candidates), '?'));
            $where .= " AND BINARY LOWER($field) IN ($placeholders)";
            array_push($bindings, ...$candidates);
        }
        $statement = $this->query("SELECT MIN(BINARY $field) AS label FROM assistant_public_vehicles
            WHERE $where GROUP BY BINARY LOWER($field) ORDER BY BINARY LOWER($field) ASC LIMIT ?", [...$bindings, $limit]);
        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    public function summary(?string $make): array
    {
        $where = $make === null ? '' : ' WHERE BINARY LOWER(make) = BINARY LOWER(?)';
        $statement = $this->query('SELECT COUNT(*) AS total, CAST(MIN(price) AS CHAR) AS minimum,
            CAST(MAX(price) AS CHAR) AS maximum FROM assistant_public_vehicles' . $where, $make === null ? [] : [$make]);
        $row = $statement->fetch();
        return ['count' => (int) $row['total'], 'min_price' => $row['minimum'], 'max_price' => $row['maximum'], 'currency' => 'LKR'];
    }

    private function query(string $sql, array $values): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        foreach (array_values($values) as $offset => $value) {
            $statement->bindValue($offset + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();
        return $statement;
    }

    private function listings(array $conditions, array $bindings, int $limit, string $sort, ?int $cap = null,
        array $priority = []): array
    {
        if ($limit < 1 || $limit > ($cap ?? $this->maxResults) || !isset(self::SORTS[$sort])) {
            throw new InvalidArgumentException('Inventory limit out of range');
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $order = self::SORTS[$sort];
        if ($priority !== []) {
            $order = '(' . implode(' + ', $priority) . ') DESC, ' . $order;
        }
        $list = $this->query(
            'SELECT id, title, make, model, year, mileage, fuel_type, transmission, engine_cc,
                    color, vehicle_condition, CAST(price AS CHAR) AS price, status, cover_key
             FROM assistant_public_vehicles' . $where . ' ORDER BY ' . $order . ' LIMIT ?',
            [...$bindings, $limit]
        );
        $gallery = $this->db->prepare(
            'SELECT id, image_key FROM assistant_public_images WHERE vehicle_id = ?
             ORDER BY sort_order ASC, id ASC LIMIT 6'
        );
        $results = [];
        foreach ($list->fetchAll() as $vehicle) {
            $id = (int) $vehicle['id'];
            $gallery->execute([$id]);
            $images = [];
            foreach ($gallery->fetchAll() as $image) {
                if (self::isPublicImageKey($image['image_key'])) {
                    $images[] = '/backend/api/assistant-media.php?image=' . (int) $image['id'];
                }
            }
            $vehicle['id'] = $id;
            $vehicle['priceCurrency'] = 'LKR';
            $vehicle['coverUrl'] = self::isPublicImageKey($vehicle['cover_key'])
                ? '/backend/api/assistant-media.php?cover=' . $id : null;
            $vehicle['galleryUrls'] = $images;
            unset($vehicle['cover_key']);
            $results[] = $vehicle;
        }
        return $results;
    }

    public function imageKey(bool $isCover, int $id): ?string
    {
        $query = $isCover
            ? 'SELECT cover_key FROM assistant_public_vehicles WHERE id = ?'
            : 'SELECT image_key FROM assistant_public_images WHERE id = ?';
        $statement = $this->db->prepare($query);
        $statement->execute([$id]);
        $key = $statement->fetchColumn();
        return self::isPublicImageKey($key) ? $key : null;
    }

    private static function isPublicImageKey(mixed $key): bool
    {
        // The local fixture reuses the marketing hero. It is not a photo of the listed vehicle.
        if (!is_string($key) || $key === 'backend/uploads/local-demo/vehicle.png') {
            return false;
        }
        $directory = getenv('AUTOMOBILE_LOCAL_API') === '1' ? '(?:sale_vehicles|local-demo)' : 'sale_vehicles';
        return preg_match('~^backend/uploads/' . $directory . '/[a-zA-Z0-9_-]+\.(?:jpe?g|png|webp)$~D', $key) === 1;
    }
}
