<?php

/**
 * The Home Assistant side: the client (src/HomeAssistant.php), the entities
 * PISTIL keeps there (src/HaSensors.php) and the background loop that sends
 * them (src/Worker.php), all against the stand-in.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Checkpoints;
use Pistil\Clock;
use Pistil\Db;
use Pistil\HaSensors;
use Pistil\HomeAssistant;
use Pistil\Rooms;
use Pistil\Schedule;
use Pistil\Settings;
use Pistil\Worker;

$dir = startStandin();
$ha = HomeAssistant::fromConfig();
checkTrue('With a token there is a client', $ha instanceof HomeAssistant);

// --- The client ---------------------------------------------------------------------------
file_put_contents("$dir/states.json", json_encode([['entity_id' => 'light.gr2', 'state' => 'on', 'attributes' => []]]));
check('Reads every state', array_column($ha->states(), 'entity_id'), ['light.gr2']);
check('Reads one state', $ha->state('light.gr2')['state'], 'on');
check('An unknown entity is null', $ha->state('light.nope'), null);
$wrong = new HomeAssistant(getenv('PISTIL_SUPERVISOR_URL'), 'wrong-token');
$denied = $wrong->request('GET', '/states');
check('A refused token says so', [$denied['ok'], $denied['status'], $denied['error']], [false, 401, 'Home Assistant said 401: 401: Unauthorized']);
$nowhere = (new HomeAssistant('http://127.0.0.1:9', 'x', 2.0))->request('GET', '/states');
check('Nothing answering is a plain error, not a crash', [$nowhere['ok'], $nowhere['error']], [false, "Couldn't reach Home Assistant"]);
putenv('SUPERVISOR_TOKEN');
check('Without a token (a dev PC) there is no client', HomeAssistant::fromConfig(), null);
putenv('SUPERVISOR_TOKEN=test-token');

// --- The entities --------------------------------------------------------------------------
at('2026-11-28');
$pdo = freshDb();
$gr2 = makeRoom($pdo);
$a = makeCultivar($pdo);
$b = makeCultivar($pdo, ['name' => 'Cultivar B', 'flower_days' => '56', 'plants_per_m2' => '6', 'fade_days' => '0'], []);
$grow = planGrow($pdo, ['room_id' => $gr2, 'start' => 'date', 'start_date' => '2026-12-01', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '6'], ['cultivar_id' => $b, 'canopy_m2' => '4']]]);
makeRoom($pdo, ['name' => 'Grow Room 3']);
at('2026-12-15');
foreach (['clone', 'transplant'] as $kind) {
    foreach (Checkpoints::forGrow($pdo, $grow) as $c) {
        if ($c['kind'] === $kind) {
            Checkpoints::complete($pdo, (int) $c['id'], $c['planned_date'], Schedule::MOVE, 'Sam');
        }
    }
}
$entities = HaSensors::build($pdo, Clock::today());
check('One entity for upcoming checkpoints and one per room', array_keys($entities), ['sensor.pistil_upcoming', 'sensor.pistil_gr2', 'sensor.pistil_grow_room_3']);
$up = $entities['sensor.pistil_upcoming'];
check('Upcoming counts what is overdue or due within 7 days', [$up['state'], $up['attributes']['overdue'], $up['attributes']['today']], ['1', 1, 0]);
$first = $up['attributes']['checkpoints'][0];
check('The first listed is the overdue flip, said for the dashboard', [$first['when'], $first['label'], $first['room'], $first['grow']], ['Overdue 4 days', 'Flip GR2 to flower', 'GR2', 'GR2 #1']);
checkTrue('Every listed checkpoint has a date, when and label', count(array_filter($up['attributes']['checkpoints'], static fn (array $c): bool => isset($c['date'], $c['when'], $c['label'], $c['days']))) === count($up['attributes']['checkpoints']));
checkTrue('The list stops 30 days out', max(array_column($up['attributes']['checkpoints'], 'days')) <= 30);
$room = $entities['sensor.pistil_gr2'];
check("A room's state is its stage", $room['state'], 'Vege day 14');
check('with its grow, plants and cultivars', [$room['attributes']['grow'], $room['attributes']['plants'], array_column($room['attributes']['cultivars'], 'name')], ['GR2 #1', 78, ['Cultivar A', 'Cultivar B']]);
check('and its next checkpoint', [$room['attributes']['next_checkpoint'], $room['attributes']['next_checkpoint_when']], ['Flip to flower', 'Overdue 4 days']);
check('An empty room says so', $entities['sensor.pistil_grow_room_3']['state'], 'Empty');
check('Every entity has a friendly name', array_map(static fn (array $e): string => $e['attributes']['friendly_name'], array_values($entities)), ['PISTIL upcoming checkpoints', 'PISTIL GR2', 'PISTIL Grow Room 3']);
checkTrue('The attributes stay well under the 16 KB Home Assistant records', strlen(json_encode($entities)) < 16000, (string) strlen(json_encode($entities)));

check('Entity ids from room names', [HaSensors::slug('GR2'), HaSensors::slug('Grow Room 3'), HaSensors::slug('Kūmara  Room!'), HaSensors::slug('---')], ['gr2', 'grow_room_3', 'kumara_room', '']);
check('Two rooms with the same slug get different ids', HaSensors::entityIdForRoom(['name' => 'GR-2', 'id' => 9], ['sensor.pistil_gr_2' => true]), 'sensor.pistil_gr_2_9');
check('A room called Upcoming does not take the upcoming entity', HaSensors::entityIdForRoom(['name' => 'Upcoming', 'id' => 4], ['sensor.pistil_upcoming' => true]), 'sensor.pistil_upcoming_4');
check('A room named only with symbols still gets an id', HaSensors::entityIdForRoom(['name' => '***', 'id' => 5]), 'sensor.pistil_room');

// --- Sending them --------------------------------------------------------------------------
@unlink("$dir/requests.log");
$result = HaSensors::push($pdo, $ha, Clock::today());
check('All three are sent', $result, ['sent' => 3, 'removed' => 0, 'error' => '']);
$posts = array_values(array_filter(standinRequests($dir), static fn (array $r): bool => $r['method'] === 'POST'));
check('as POSTs to /api/states', array_column($posts, 'path'), ['/core/api/states/sensor.pistil_upcoming', '/core/api/states/sensor.pistil_gr2', '/core/api/states/sensor.pistil_grow_room_3']);
check('with the state and attributes', [$posts[1]['body']['state'], $posts[1]['body']['attributes']['grow']], ['Vege day 14', 'GR2 #1']);
Rooms::retire($pdo, (int) Db::value($pdo, "SELECT id FROM rooms WHERE name = 'Grow Room 3'"));
@unlink("$dir/requests.log");
$result = HaSensors::push($pdo, $ha, Clock::today());
check("A retired room's entity is removed from Home Assistant", [$result['removed'], array_values(array_filter(standinRequests($dir), static fn (array $r): bool => $r['method'] === 'DELETE'))[0]['path']], [1, '/core/api/states/sensor.pistil_grow_room_3']);

$card = HaSensors::dashboardCard();
checkTrue('The dashboard card reads the upcoming entity', strpos($card, "state_attr('sensor.pistil_upcoming', 'checkpoints')") !== false);
checkTrue('The dashboard card has no tabs (YAML would refuse it)', strpos($card, "\t") === false);
check('The dashboard card starts as YAML should', substr($card, 0, 15), 'type: markdown
');
check("It comes in Home Assistant's own look, and PISTIL's rose for a dark or light dashboard", array_keys(HaSensors::CARD_LOOKS), ['plain', 'rose-dark', 'rose-light']);
checkTrue("Home Assistant's own look has its title and no colours", strpos($card, 'title: Coming up in PISTIL') !== false && strpos($card, '<font') === false);
foreach (['rose-dark' => ['#F472B6', '#F4978E'], 'rose-light' => ['#BE185D', '#B42318']] as $look => [$rose, $late]) {
    $rosy = HaSensors::dashboardCard($look);
    check("The $look card uses PISTIL's rose, and its overdue red", [substr_count($rosy, $rose), substr_count($rosy, $late), strpos($rosy, '<ha-icon icon="mdi:flower-outline"></ha-icon>') !== false, strpos($rosy, "\t") === false, substr($rosy, 0, 15)],
        [2, 1, true, true, "type: markdown\n"]);
}

// --- The background loop -----------------------------------------------------------------------
$now = Clock::now()->getTimestamp();
@unlink("$dir/requests.log");
$did = Worker::run($pdo, $ha, $now);
check('The first pass sends the entities and runs the climate job', [isset($did['sensors']), isset($did['climate']), $did['sensors']['ok']], [true, true, true]);
check('A pass a minute later does nothing', Worker::run($pdo, $ha, $now + 60), []);
Worker::markStale($pdo);
check('A change on a page makes the next pass send them', array_keys(Worker::run($pdo, $ha, $now + 120)), ['sensors']);
check('After 5 minutes they are sent again anyway (Home Assistant may have restarted)', array_keys(Worker::run($pdo, $ha, $now + 120 + 300)), ['sensors']);
check('After 10 minutes the climate job runs again', isset(Worker::run($pdo, $ha, $now + 601 + 300)['climate']), true);
check('No Home Assistant (a dev PC), nothing to do', Worker::run($pdo, null, $now), []);

touch("$dir/down");
Worker::markStale($pdo);
$did = Worker::run($pdo, $ha, $now + 2000);
check('Home Assistant down: the job fails softly', [$did['sensors']['ok'], $did['sensors']['error']], [false, 'Home Assistant said 502: Bad gateway']);
check('and the error is kept for the Settings page', Settings::meta($pdo, 'error_sensors'), 'Home Assistant said 502: Bad gateway');
check('and the entities stay marked to send', Settings::meta($pdo, 'ha_stale'), '1');
unlink("$dir/down");
$did = Worker::run($pdo, $ha, $now + 2060);
check('Once it is back they go out on the next pass', [$did['sensors']['ok'], Settings::meta($pdo, 'error_sensors')], [true, '']);

finish();
