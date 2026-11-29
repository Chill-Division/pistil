<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Cultivation rooms: their canopy, reset time, light and climate sensors.
 * Rooms are retired, never deleted, because past grows belong to them.
 */
final class Rooms
{
    /** The climate readings a room can have sensors for. */
    public const MEASURES = ['temperature', 'humidity', 'vpd', 'co2'];

    /** Entities that can say when a room's lights are on. */
    public const LIGHT_DOMAINS = ['light', 'switch', 'input_boolean', 'binary_sensor'];

    /** @return list<array<string, mixed>> */
    public static function all(\PDO $pdo, bool $withRetired = false): array
    {
        $where = $withRetired ? '' : 'WHERE retired_at IS NULL';
        return Db::all($pdo, "SELECT * FROM rooms $where ORDER BY retired_at IS NOT NULL, sort_order, name COLLATE NOCASE, id");
    }

    public static function find(\PDO $pdo, int $id): ?array
    {
        return Db::one($pdo, 'SELECT * FROM rooms WHERE id = ?', [$id]);
    }

    /** A blank room, as the Add a room form starts. */
    public static function blank(\PDO $pdo): array
    {
        return [
            'id' => 0, 'name' => '', 'canopy_m2' => '', 'reset_days' => Settings::get($pdo, 'reset_days'),
            'light_entity' => '', 'lights_on' => '06:00', 'vege_hours' => 18, 'flower_hours' => 12,
        ];
    }

    /**
     * Check a room form and save it. Returns the room's id.
     *
     * @param array<string, mixed> $input the form fields
     * @param array<string, list<string>> $sensors measure => entity ids
     * @throws UserError when something needs fixing
     */
    public static function save(\PDO $pdo, array $input, array $sensors, ?int $id): int
    {
        $name = Input::text($input['name'] ?? '', 40);
        $canopy = Input::number($input['canopy_m2'] ?? '', 0, 10000);
        $reset = Input::int($input['reset_days'] ?? '', 0, 60);
        $light = strtolower(trim((string) ($input['light_entity'] ?? '')));
        $lightsOn = trim((string) ($input['lights_on'] ?? '06:00'));
        $vegeHours = Input::int($input['vege_hours'] ?? '', 1, 24);
        $flowerHours = Input::int($input['flower_hours'] ?? '', 1, 24);

        $errors = [];
        if ($name === '') {
            $errors[] = 'Give the room a name, like GR2.';
        } elseif (Db::value($pdo, 'SELECT id FROM rooms WHERE name = ? COLLATE NOCASE AND retired_at IS NULL AND id != ?', [$name, $id ?? 0]) !== null) {
            $errors[] = "There's already a room called $name.";
        }
        if ($canopy === null) {
            $errors[] = 'Canopy needs to be a number of square metres, more than 0.';
        }
        if ($reset === null) {
            $errors[] = 'Reset days needs to be a whole number from 0 to 60.';
        }
        if ($light !== '' && !self::isLightEntity($light)) {
            $errors[] = "The light needs to be a light, switch, input boolean or binary sensor entity, like light.gr2_lights.";
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $lightsOn)) {
            $errors[] = 'Lights on needs to be a time like 06:00.';
        }
        if ($vegeHours === null || $flowerHours === null) {
            $errors[] = 'Light hours need to be whole numbers from 1 to 24.';
        }
        $clean = [];
        foreach (self::MEASURES as $measure) {
            $clean[$measure] = [];
            foreach ($sensors[$measure] ?? [] as $entity) {
                $entity = strtolower(trim((string) $entity));
                if ($entity === '') {
                    continue;
                }
                if (!preg_match('/^sensor\.[a-z0-9_]+$/', $entity)) {
                    $errors[] = "$entity isn't a sensor entity.";
                    continue;
                }
                $clean[$measure][$entity] = $entity;
            }
        }
        if ($errors !== []) {
            throw new UserError(implode(' ', $errors));
        }

        return Db::transaction($pdo, static function () use ($pdo, $id, $name, $canopy, $reset, $light, $lightsOn, $vegeHours, $flowerHours, $clean): int {
            $row = [
                'name' => $name,
                'canopy_m2' => $canopy,
                'reset_days' => $reset,
                'light_entity' => $light,
                'lights_on' => $lightsOn,
                'vege_hours' => $vegeHours,
                'flower_hours' => $flowerHours,
                'updated_at' => Clock::stamp(),
            ];
            if ($id === null) {
                $row['created_at'] = $row['updated_at'];
                $row['sort_order'] = (int) Db::value($pdo, 'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM rooms');
                $id = Db::insert($pdo, 'rooms', $row);
            } else {
                if (self::find($pdo, $id) === null) {
                    throw new UserError("That room doesn't exist any more.");
                }
                Db::update($pdo, 'rooms', $id, $row);
            }
            Db::run($pdo, 'DELETE FROM room_sensors WHERE room_id = ?', [$id]);
            foreach ($clean as $measure => $entities) {
                foreach ($entities as $entity) {
                    Db::insert($pdo, 'room_sensors', ['room_id' => $id, 'measure' => $measure, 'entity_id' => $entity]);
                }
            }
            return $id;
        });
    }

    /** Retire a room. Refused while it still has a grow that isn't finished. */
    public static function retire(\PDO $pdo, int $id): void
    {
        $room = self::find($pdo, $id);
        if ($room === null) {
            throw new UserError("That room doesn't exist any more.");
        }
        foreach (Grows::forRoom($pdo, $id) as $grow) {
            if ($grow['cancelled_at'] === null && !Grows::isFinished($pdo, (int) $grow['id'])) {
                throw new UserError($room['name'] . ' still has ' . $grow['code'] . ' planned or growing. Finish or cancel it first.');
            }
        }
        Db::update($pdo, 'rooms', $id, ['retired_at' => Clock::stamp(), 'updated_at' => Clock::stamp()]);
    }

    public static function restore(\PDO $pdo, int $id): void
    {
        $room = self::find($pdo, $id);
        if ($room === null) {
            throw new UserError("That room doesn't exist any more.");
        }
        if (Db::value($pdo, 'SELECT id FROM rooms WHERE name = ? COLLATE NOCASE AND retired_at IS NULL AND id != ?', [$room['name'], $id]) !== null) {
            throw new UserError('Another room is called ' . $room['name'] . ' now. Rename it first.');
        }
        Db::update($pdo, 'rooms', $id, ['retired_at' => null, 'updated_at' => Clock::stamp()]);
    }

    /** @return array<string, list<string>> measure => entity ids */
    public static function sensors(\PDO $pdo, int $roomId): array
    {
        $byMeasure = array_fill_keys(self::MEASURES, []);
        foreach (Db::all($pdo, 'SELECT measure, entity_id FROM room_sensors WHERE room_id = ? ORDER BY id', [$roomId]) as $row) {
            $byMeasure[$row['measure']][] = $row['entity_id'];
        }
        return $byMeasure;
    }

    public static function isLightEntity(string $entityId): bool
    {
        return (bool) preg_match('/^(' . implode('|', self::LIGHT_DOMAINS) . ')\.[a-z0-9_]+$/', $entityId);
    }

    /** "10 m²" */
    public static function area(float $m2): string
    {
        return Input::formatNumber($m2) . ' m²';
    }
}
