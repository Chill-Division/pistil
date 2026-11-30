<?php

declare(strict_types=1);

namespace Pistil\Web;

/**
 * Sorts Home Assistant's entities into the lists the room form offers: what
 * can be a room's light, and which sensors read temperature, humidity, VPD
 * and CO2. Going by what each entity says it measures (device class and
 * unit), with its name as a hint for VPD, which has no device class.
 */
final class EntityPicker
{
    /**
     * @param list<array<string, mixed>> $states as GET /api/states gives them
     * @return array<string, list<array{entity_id: string, name: string, state: string, unit: string}>>
     */
    public static function group(array $states): array
    {
        $groups = ['light' => [], 'temperature' => [], 'humidity' => [], 'vpd' => [], 'co2' => []];
        foreach ($states as $state) {
            $entityId = (string) ($state['entity_id'] ?? '');
            $attributes = is_array($state['attributes'] ?? null) ? $state['attributes'] : [];
            $item = [
                'entity_id' => $entityId,
                'name' => (string) ($attributes['friendly_name'] ?? $entityId),
                'state' => self::reading((string) ($state['state'] ?? '')),
                'unit' => (string) ($attributes['unit_of_measurement'] ?? ''),
            ];
            foreach (self::kinds($entityId, $attributes) as $kind) {
                $groups[$kind][] = $item;
            }
        }
        foreach ($groups as &$list) {
            usort($list, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']) ?: strcmp($a['entity_id'], $b['entity_id']));
        }
        return $groups;
    }

    /** @return list<string> which lists an entity belongs in */
    /**
     * A reading as the room form shows it, so it's easy to tell the sensors
     * apart. Home Assistant sends every digit it has (23.2322387695312), so
     * a number with decimals is cut to one place (23.2). Whole numbers (912)
     * and words (on, unavailable) stay as they are.
     */
    public static function reading(string $state): string
    {
        if (!is_numeric($state) || strpbrk($state, '.eE') === false) {
            return $state;
        }
        // Adding 0.0 turns -0.0 (from something like -0.04) into a plain 0.0
        return number_format(round((float) $state, 1) + 0.0, 1, '.', '');
    }

    public static function kinds(string $entityId, array $attributes): array
    {
        $domain = strstr($entityId, '.', true);
        if (in_array($domain, ['light', 'switch', 'input_boolean', 'binary_sensor'], true)) {
            return ['light'];
        }
        if ($domain !== 'sensor') {
            return [];
        }
        $class = (string) ($attributes['device_class'] ?? '');
        $unit = (string) ($attributes['unit_of_measurement'] ?? '');
        $text = strtolower($entityId . ' ' . ($attributes['friendly_name'] ?? ''));
        $kinds = [];
        if ($class === 'temperature' || $unit === '°C' || $unit === '°F') {
            $kinds[] = 'temperature';
        }
        if ($class === 'humidity' || ($unit === '%' && preg_match('/humid|\brh\b|_rh\b/', $text))) {
            $kinds[] = 'humidity';
        }
        if (strpos($text, 'vpd') !== false && in_array($unit, ['kPa', 'hPa', 'mbar', 'Pa', ''], true)) {
            $kinds[] = 'vpd';
        }
        if ($class === 'carbon_dioxide' || ($unit === 'ppm' && strpos($text, 'co2') !== false)) {
            $kinds[] = 'co2';
        }
        return $kinds;
    }
}
