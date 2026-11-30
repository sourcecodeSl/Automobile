<?php
declare(strict_types=1);

final class PublicInventory
{
    public function __construct(private PDO $db, private int $maxResults)
    {
        if ($maxResults < 1 || $maxResults > 25) {
            throw new InvalidArgumentException('Invalid inventory result cap');
        }
    }

    public function available(int $limit): array
    {
        if ($limit < 1 || $limit > $this->maxResults) {
            throw new InvalidArgumentException('Inventory limit out of range');
        }
        $list = $this->db->prepare(
            'SELECT id, title, make, model, year, mileage, fuel_type, transmission, engine_cc,
                    color, vehicle_condition, CAST(price AS CHAR) AS price, status, cover_key
             FROM assistant_public_vehicles ORDER BY sort_order DESC, id DESC LIMIT :limit'
        );
        $list->bindValue(':limit', $limit, PDO::PARAM_INT);
        $list->execute();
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
        if (!is_string($key)) {
            return false;
        }
        $directory = getenv('AUTOMOBILE_LOCAL_API') === '1' ? '(?:sale_vehicles|local-demo)' : 'sale_vehicles';
        return preg_match('~^backend/uploads/' . $directory . '/[a-zA-Z0-9_-]+\.(?:jpe?g|png|webp)$~D', $key) === 1;
    }
}
