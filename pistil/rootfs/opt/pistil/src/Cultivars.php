<?php

declare(strict_types=1);

namespace Pistil;

/**
 * The cultivar library: each strain's beats (rooting, vege, flower, dry,
 * plants per m², Athena Fade) and its own extra checkpoints.
 *
 * Grows copy these numbers when they're planned, so editing or retiring a
 * cultivar never changes a grow that's already planned or running.
 */
final class Cultivars
{
    /** The longest abbreviation, in letters and numbers. */
    public const ABBREVIATION_LENGTH = 10;

    /**
     * How an extra checkpoint's timing reads on the form, and the checkpoint
     * it hangs off with the sign of its offset.
     */
    public const WHEN = [
        'flower_day' => ['label' => 'Flower day', 'anchor' => 'flip', 'sign' => 1],
        'vege_day' => ['label' => 'Vege day', 'anchor' => 'transplant', 'sign' => 1],
        'before_harvest' => ['label' => 'Days before harvest', 'anchor' => 'harvest', 'sign' => -1],
        'after_harvest' => ['label' => 'Days after harvest', 'anchor' => 'harvest', 'sign' => 1],
        'after_clones' => ['label' => 'Days after taking clones', 'anchor' => 'clone', 'sign' => 1],
    ];

    /** @return list<array<string, mixed>> */
    public static function all(\PDO $pdo, bool $withRetired = false): array
    {
        $where = $withRetired ? '' : 'WHERE retired_at IS NULL';
        return Db::all($pdo, "SELECT * FROM cultivars $where ORDER BY retired_at IS NOT NULL, name COLLATE NOCASE, id");
    }

    public static function find(\PDO $pdo, int $id): ?array
    {
        return Db::one($pdo, 'SELECT * FROM cultivars WHERE id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> the cultivar's extra checkpoints */
    public static function extras(\PDO $pdo, int $cultivarId): array
    {
        return Db::all($pdo, 'SELECT * FROM cultivar_extras WHERE cultivar_id = ? ORDER BY sort_order, id', [$cultivarId]);
    }

    /** A new cultivar, filled in from the Settings page's defaults. */
    public static function blank(\PDO $pdo): array
    {
        $s = Settings::all($pdo);
        return [
            'id' => 0, 'name' => '', 'abbreviation' => '', 'notes' => '',
            'rooting_days' => $s['rooting_days'], 'vege_days' => $s['vege_days'], 'flower_days' => $s['flower_days'],
            'dry_days' => $s['dry_days'], 'plants_per_m2' => $s['plants_per_m2'], 'clone_extra_pct' => $s['clone_extra_pct'], 'fade_days' => $s['fade_days'],
            'extras' => [['name' => 'Defoliate', 'when' => 'flower_day', 'days' => $s['defoliate_day']]],
        ];
    }

    /** An extra checkpoint as the form shows it: name, when and days. */
    public static function extraForForm(array $extra): array
    {
        $offset = (int) $extra['offset_days'];
        switch ($extra['anchor']) {
            case 'flip':
                $when = 'flower_day';
                break;
            case 'transplant':
                $when = 'vege_day';
                break;
            case 'clone':
                $when = 'after_clones';
                break;
            default:
                $when = $offset < 0 ? 'before_harvest' : 'after_harvest';
        }
        return ['name' => $extra['name'], 'when' => $when, 'days' => (string) abs($offset)];
    }

    /** "Flower day 21" or "7 days before harvest", for lists. */
    public static function describeExtra(array $extra): string
    {
        $form = self::extraForForm($extra);
        $days = (int) $form['days'];
        switch ($form['when']) {
            case 'flower_day':
                return "flower day $days";
            case 'vege_day':
                return "vege day $days";
            case 'before_harvest':
                return Dates::days($days) . ' before harvest';
            case 'after_harvest':
                return Dates::days($days) . ' after harvest';
            default:
                return Dates::days($days) . ' after taking clones';
        }
    }

    /**
     * Check a cultivar form and save it. Returns its id.
     *
     * @param array<string, mixed> $input the form fields
     * @param list<array{name?: string, when?: string, days?: string}> $extras rows of the extras table, blank ones ignored
     * @throws UserError
     */
    public static function save(\PDO $pdo, array $input, array $extras, ?int $id): int
    {
        $name = Input::text($input['name'] ?? '', 60);
        // Optional, like CA for Cultivar A. Batch IDs use it in place of the name.
        $abbreviation = trim((string) ($input['abbreviation'] ?? ''));
        $values = [
            'rooting_days' => Input::int($input['rooting_days'] ?? '', 0, 120),
            'vege_days' => Input::int($input['vege_days'] ?? '', 0, 180),
            'flower_days' => Input::int($input['flower_days'] ?? '', 1, 180),
            'dry_days' => Input::int($input['dry_days'] ?? '', 0, 120),
            'plants_per_m2' => Input::number($input['plants_per_m2'] ?? '', 0, 100),
            'clone_extra_pct' => Input::int($input['clone_extra_pct'] ?? Settings::get($pdo, 'clone_extra_pct'), 0, 200),
            'fade_days' => Input::int($input['fade_days'] ?? '0', 0, 60),
        ];
        $messages = [
            'rooting_days' => 'Rooting days needs to be a whole number from 0 to 120.',
            'vege_days' => 'Vege days needs to be a whole number from 0 to 180.',
            'flower_days' => 'Flower days needs to be a whole number from 1 to 180.',
            'dry_days' => 'Dry days needs to be a whole number from 0 to 120.',
            'plants_per_m2' => 'Plants per m² needs to be a number more than 0.',
            'clone_extra_pct' => 'Extra clones needs to be a whole number from 0 to 200 percent.',
            'fade_days' => 'Athena Fade days needs to be a whole number from 0 to 60.',
        ];

        $errors = [];
        if ($name === '') {
            $errors[] = 'Give the cultivar a name.';
        } elseif (Db::value($pdo, 'SELECT id FROM cultivars WHERE name = ? COLLATE NOCASE AND retired_at IS NULL AND id != ?', [$name, $id ?? 0]) !== null) {
            $errors[] = "There's already a cultivar called $name.";
        }
        if ($abbreviation !== '' && !preg_match('/^[\p{L}\p{N}]{1,' . self::ABBREVIATION_LENGTH . '}$/u', $abbreviation)) {
            $errors[] = 'An abbreviation is letters and numbers only, up to ' . self::ABBREVIATION_LENGTH . ', like CA.';
        } elseif ($abbreviation !== '' && ($taken = Db::one($pdo, 'SELECT name, abbreviation FROM cultivars WHERE abbreviation = ? COLLATE NOCASE AND retired_at IS NULL AND id != ?', [$abbreviation, $id ?? 0])) !== null) {
            $errors[] = $taken['name'] . ' already goes by ' . $taken['abbreviation'] . '.';
        }
        foreach ($values as $key => $value) {
            if ($value === null) {
                $errors[] = $messages[$key];
            }
        }
        if ($values['fade_days'] !== null && $values['flower_days'] !== null && $values['fade_days'] > $values['flower_days']) {
            $errors[] = "Athena Fade can't start before the flip, so keep its days under the flower days.";
        }

        $cleanExtras = [];
        foreach ($extras as $extra) {
            $extraName = Input::text($extra['name'] ?? '', 60);
            if ($extraName === '') {
                continue;
            }
            $when = (string) ($extra['when'] ?? '');
            $days = Input::int($extra['days'] ?? '', 0, 365);
            if (!isset(self::WHEN[$when]) || $days === null) {
                $errors[] = "$extraName needs a number of days from 0 to 365.";
                continue;
            }
            $cleanExtras[] = [
                'name' => $extraName,
                'anchor' => self::WHEN[$when]['anchor'],
                'offset_days' => self::WHEN[$when]['sign'] * $days,
            ];
        }
        if ($errors !== []) {
            throw new UserError(implode(' ', $errors));
        }

        return Db::transaction($pdo, static function () use ($pdo, $id, $name, $abbreviation, $values, $input, $cleanExtras): int {
            $row = $values + [
                'name' => $name,
                'abbreviation' => $abbreviation,
                'notes' => Input::note($input['notes'] ?? '', 2000),
                'updated_at' => Clock::stamp(),
            ];
            $before = null;
            if ($id === null) {
                $row['created_at'] = $row['updated_at'];
                $id = Db::insert($pdo, 'cultivars', $row);
            } else {
                $before = self::find($pdo, $id);
                if ($before === null) {
                    throw new UserError("That cultivar doesn't exist any more.");
                }
                Db::update($pdo, 'cultivars', $id, $row);
            }
            Db::run($pdo, 'DELETE FROM cultivar_extras WHERE cultivar_id = ?', [$id]);
            foreach ($cleanExtras as $order => $extra) {
                Db::insert($pdo, 'cultivar_extras', $extra + ['cultivar_id' => $id, 'sort_order' => $order]);
            }
            // Batches that haven't started take a new abbreviation, as they follow the format
            if ($before !== null && (string) $before['abbreviation'] !== $abbreviation) {
                Batches::refresh($pdo, null);
            }
            return $id;
        });
    }

    /** Retire a cultivar: it leaves the lists and the plan form, and its past grows keep it. */
    public static function retire(\PDO $pdo, int $id): void
    {
        if (self::find($pdo, $id) === null) {
            throw new UserError("That cultivar doesn't exist any more.");
        }
        Db::update($pdo, 'cultivars', $id, ['retired_at' => Clock::stamp(), 'updated_at' => Clock::stamp()]);
    }

    public static function restore(\PDO $pdo, int $id): void
    {
        $cultivar = self::find($pdo, $id);
        if ($cultivar === null) {
            throw new UserError("That cultivar doesn't exist any more.");
        }
        if (Db::value($pdo, 'SELECT id FROM cultivars WHERE name = ? COLLATE NOCASE AND retired_at IS NULL AND id != ?', [$cultivar['name'], $id]) !== null) {
            throw new UserError('Another cultivar is called ' . $cultivar['name'] . ' now. Rename it first.');
        }
        Db::update($pdo, 'cultivars', $id, ['retired_at' => null, 'updated_at' => Clock::stamp()]);
    }

    /** Plants for $m2 of canopy at $perM2, rounded down (docs/spec.md). */
    public static function plants(float $m2, float $perM2): int
    {
        // The small nudge stops 0.3 x 10 (2.9999...) coming out as 2
        return (int) floor($m2 * $perM2 + 1e-9);
    }

    /**
     * The clones to take for $plants, with $extraPct more for any that don't
     * make it, rounded up: 90 plants at 20% is 108 clones, 32 is 39. The same
     * sum as js/pistil.js and the 0.2.0 database step.
     */
    public static function clones(int $plants, int $extraPct): int
    {
        return intdiv($plants * (100 + $extraPct) + 99, 100);
    }

    /** "63 days (9 weeks)", "60 days (8.6 weeks)" */
    public static function daysAndWeeks(int $days): string
    {
        $weeks = $days / 7;
        $text = Input::formatNumber($weeks, 1);
        return Dates::days($days) . ' (' . $text . ($text === '1' ? ' week)' : ' weeks)');
    }
}
