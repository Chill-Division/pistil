<?php

declare(strict_types=1);

namespace Pistil;

/**
 * The entities PISTIL keeps in Home Assistant, for dashboards and
 * automations:
 *
 * - sensor.pistil_upcoming: how many checkpoints are overdue or due in the
 *   next 7 days, with the next 30 days of them in its attributes
 * - sensor.pistil_<room> for each room: where its grow is up to
 *
 * They're made through the REST API, so Home Assistant forgets them when it
 * restarts. The background loop sends them every few minutes, which costs
 * nothing when they haven't changed (Home Assistant ignores a state that's
 * the same as before).
 */
final class HaSensors
{
    public const UPCOMING = 'sensor.pistil_upcoming';

    /** How far ahead the dashboard list looks, and how many it holds. */
    private const LOOK_AHEAD_DAYS = 30;
    private const MAX_LISTED = 25;

    /**
     * Every entity, worked out from the database.
     *
     * @return array<string, array{state: string, attributes: array<string, mixed>}>
     */
    public static function build(\PDO $pdo, string $today): array
    {
        $upcoming = Checkpoints::upcoming($pdo, $today, self::LOOK_AHEAD_DAYS);
        $listed = [];
        $overdue = $dueToday = $week = 0;
        foreach ($upcoming as $c) {
            $days = Dates::diff($today, $c['planned_date']);
            $overdue += $days < 0 ? 1 : 0;
            $dueToday += $days === 0 ? 1 : 0;
            $week += $days <= 7 ? 1 : 0;
            if (count($listed) < self::MAX_LISTED) {
                $listed[] = [
                    'date' => $c['planned_date'],
                    'days' => $days,
                    'when' => Dates::due($c['planned_date'], $today),
                    'label' => Labels::checkpoint($c, true),
                    'room' => $c['room_name'],
                    'grow' => $c['grow_code'],
                    'cultivar' => $c['cultivar_name'],
                    'batch' => $c['batch_id'],
                    'kind' => $c['kind'],
                ];
            }
        }
        $entities = [
            self::UPCOMING => [
                'state' => (string) $week,
                'attributes' => [
                    'friendly_name' => 'PISTIL upcoming checkpoints',
                    'icon' => 'mdi:calendar-check',
                    'overdue' => $overdue,
                    'today' => $dueToday,
                    'next_7_days' => $week,
                    'checkpoints' => $listed,
                ],
            ],
        ];

        $taken = [self::UPCOMING => true];
        foreach (Overview::rooms($pdo, $today) as $view) {
            $room = $view['room'];
            $entityId = self::entityIdForRoom($room, $taken);
            $taken[$entityId] = true;
            $entities[$entityId] = self::roomEntity($view, $today);
        }
        return $entities;
    }

    /**
     * Send every entity to Home Assistant, and remove any PISTIL made before
     * that's gone now (a retired room).
     *
     * @return array{sent: int, removed: int, error: string}
     */
    public static function push(\PDO $pdo, HomeAssistant $ha, string $today): array
    {
        $entities = self::build($pdo, $today);
        $sent = 0;
        $error = '';
        foreach ($entities as $entityId => $entity) {
            $result = $ha->setState($entityId, $entity['state'], $entity['attributes']);
            if ($result['ok']) {
                $sent++;
            } elseif ($error === '') {
                $error = $result['error'];
            }
        }
        $removed = 0;
        $before = json_decode((string) Settings::meta($pdo, 'ha_entities', '[]'), true) ?: [];
        foreach (array_diff($before, array_keys($entities)) as $gone) {
            if ($ha->removeState($gone)['ok']) {
                $removed++;
            }
        }
        if ($error === '') {
            Settings::setMeta($pdo, 'ha_entities', json_encode(array_keys($entities)));
        }
        return ['sent' => $sent, 'removed' => $removed, 'error' => $error];
    }

    /** sensor.pistil_gr2 for GR2. Another room with the same slug gets its id on the end. */
    public static function entityIdForRoom(array $room, array $taken = []): string
    {
        $slug = self::slug((string) $room['name']);
        $entityId = 'sensor.pistil_' . ($slug === '' ? 'room' : $slug);
        if (isset($taken[$entityId])) {
            $entityId .= '_' . $room['id'];
        }
        return $entityId;
    }

    /** Lower case letters, numbers and underscores, the way Home Assistant writes entity ids. */
    public static function slug(string $text): string
    {
        $text = strtolower(strtr($text, [
            'ā' => 'a', 'ē' => 'e', 'ī' => 'i', 'ō' => 'o', 'ū' => 'u', 'Ā' => 'a', 'Ē' => 'e', 'Ī' => 'i', 'Ō' => 'o', 'Ū' => 'u',
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ö' => 'o', 'ä' => 'a', 'ñ' => 'n',
        ]));
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $text), '_');
    }

    /** The looks the Settings page offers for the dashboard card. */
    public const CARD_LOOKS = [
        'plain' => "Home Assistant's own",
        'rose-dark' => "PISTIL's rose, for a dark dashboard",
        'rose-light' => "PISTIL's rose, for a light dashboard",
    ];

    /**
     * PISTIL's rose and its overdue red, as the app uses them in each theme
     * (css/pistil.css). A Markdown card can't tell which theme it's shown
     * in, so there's one card for each.
     */
    private const CARD_COLOURS = [
        'rose-dark' => ['rose' => '#F472B6', 'late' => '#F4978E'],
        'rose-light' => ['rose' => '#BE185D', 'late' => '#B42318'],
    ];

    /**
     * The ready-made card for a dashboard (Settings page): a Markdown card
     * listing what's coming up. Needs nothing installed. The rose looks use
     * <font color> and <ha-icon>, which Home Assistant's Markdown card
     * allows, so they need nothing installed either.
     */
    public static function dashboardCard(string $look = 'plain'): string
    {
        if (!isset(self::CARD_COLOURS[$look])) {
            return <<<'YAML'
                type: markdown
                title: Coming up in PISTIL
                content: |-
                  {%- set items = state_attr('sensor.pistil_upcoming', 'checkpoints') or [] %}
                  {%- for c in items[:8] %}
                  - **{{ c.when }}** · {{ c.label }}
                  {%- else %}
                  Nothing due in the next 30 days.
                  {%- endfor %}
                YAML;
        }
        ['rose' => $rose, 'late' => $late] = self::CARD_COLOURS[$look];
        return <<<YAML
            type: markdown
            content: |-
              {%- set items = state_attr('sensor.pistil_upcoming', 'checkpoints') or [] %}
              ### <font color="$rose"><ha-icon icon="mdi:flower-outline"></ha-icon> Coming up in PISTIL</font>
              {%- for c in items[:8] %}
              - <font color="{{ '$late' if c.days < 0 else '$rose' }}">**{{ c.when }}**</font> · {{ c.label }}
              {%- else %}
              Nothing due in the next 30 days.
              {%- endfor %}
            YAML;
    }

    /** A room's entity: its stage as the state, the rest as attributes. */
    private static function roomEntity(array $view, string $today): array
    {
        $room = $view['room'];
        $attributes = [
            'friendly_name' => 'PISTIL ' . $room['name'],
            'icon' => 'mdi:flower-outline',
            'room' => $room['name'],
            'canopy_m2' => (float) $room['canopy_m2'],
        ];
        $state = 'Empty';
        if ($view['grow'] !== null) {
            $stage = $view['stage'];
            $state = $stage['short'];
            $harvest = $view['harvests'] === [] ? null : max(array_column($view['harvests'], 'planned_date'));
            $attributes += [
                'grow' => $view['grow']['code'],
                'stage' => $stage['key'],
                'stage_label' => $stage['label'],
                'day' => $stage['day'],
                'days_in_stage' => $stage['of'],
                'progress' => $stage['progress'] === null ? null : (int) round($stage['progress'] * 100),
                'plants' => Grows::plantCount($view['cultivars']),
                'cultivars' => array_map(static fn (array $c): array => [
                    'name' => $c['name'],
                    'batch' => $c['batch_id'],
                    'canopy_m2' => (float) $c['canopy_m2'],
                    'plants' => (int) $c['plants'],
                ], $view['cultivars']),
                'harvest_date' => $harvest,
                'days_to_harvest' => $harvest === null ? null : Dates::diff($today, $harvest),
                'room_ready' => $view['grow']['end_date'],
            ];
            if ($view['next'] !== null) {
                $attributes += [
                    'next_checkpoint' => Labels::checkpoint($view['next']),
                    'next_checkpoint_date' => $view['next']['planned_date'],
                    'next_checkpoint_when' => Dates::due($view['next']['planned_date'], $today),
                ];
            }
        }
        if ($view['climate'] !== null) {
            $climate = ['date' => $view['climate']['date']];
            foreach (['on' => 'lights_on', 'off' => 'lights_off'] as $light => $key) {
                $p = $view['climate'][$light] ?? null;
                $climate[$key] = $p === null ? null : [
                    'temperature' => $p['temp_avg'] === null ? null : (float) $p['temp_avg'],
                    'humidity' => $p['rh_avg'] === null ? null : (float) $p['rh_avg'],
                    'vpd' => $p['vpd_avg'] === null ? null : (float) $p['vpd_avg'],
                    'co2' => $p['co2_avg'] === null ? null : (float) $p['co2_avg'],
                ];
            }
            $attributes['climate'] = $climate;
        }
        return ['state' => $state, 'attributes' => $attributes];
    }
}
