<?php

/**
 * Rooms and the cultivar library (src/Rooms.php, src/Cultivars.php): what
 * the forms accept and refuse, sensors, retiring, and reading form numbers
 * (src/Input.php).
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Cultivars;
use Pistil\Db;
use Pistil\Grows;
use Pistil\Input;
use Pistil\Rooms;
use Pistil\UserError;
use Pistil\Web\EntityPicker;

at('2026-11-15');
$pdo = freshDb();

// --- Reading numbers ---------------------------------------------------------------------
check('A whole number', Input::int('14', 0, 120), 14);
check('Spaces around a number are fine', Input::int(' 14 ', 0, 120), 14);
check('Out of range is refused', Input::int('121', 0, 120), null);
check('Text is refused', Input::int('ten', 0, 120), null);
check('A decimal is not a whole number', Input::int('1.5', 0, 120), null);
check('A decimal number', Input::number('10.5', 0, 100), 10.5);
check('A comma as the decimal point', Input::number('10,5', 0, 100), 10.5);
check('Zero is refused when it has to be more than 0', Input::number('0', 0, 100), null);
check('Text is not a number', Input::number('lots', 0, 100), null);
check('Exponents are refused', Input::number('1e3', 0, 10000), null);
check('Text is trimmed and spaces squashed', Input::text("  GR \n 2 ", 40), 'GR 2');
check('Text is cut on a character, not a byte', Input::text('Kōwhai', 2), 'Kō');
check('Numbers are written without trailing zeros', [Input::formatNumber(10.0), Input::formatNumber(10.5), Input::formatNumber(2.25)], ['10', '10.5', '2.25']);

// --- Rooms -------------------------------------------------------------------------------------
$room = makeRoom($pdo, ['light_entity' => 'switch.gr2_lights'], ['temperature' => ['sensor.gr2_temp', 'sensor.gr2_temp_2'], 'humidity' => ['sensor.gr2_rh'], 'vpd' => [''], 'co2' => []]);
$saved = Rooms::find($pdo, $room);
check('A room saves its numbers', [$saved['name'], (float) $saved['canopy_m2'], (int) $saved['reset_days']], ['GR2', 10.0, 2]);
check('and its light', $saved['light_entity'], 'switch.gr2_lights');
check('and its sensors, with blanks left out', Rooms::sensors($pdo, $room), ['temperature' => ['sensor.gr2_temp', 'sensor.gr2_temp_2'], 'humidity' => ['sensor.gr2_rh'], 'vpd' => [], 'co2' => []]);
$roomError = static function (array $over, array $sensors = []) use ($pdo): string {
    try {
        Rooms::save($pdo, $over + ['name' => 'GR5', 'canopy_m2' => '10', 'reset_days' => '2', 'light_entity' => '', 'lights_on' => '06:00', 'vege_hours' => '18', 'flower_hours' => '12'], $sensors, null);
        return '';
    } catch (UserError $e) {
        return $e->getMessage();
    }
};
check('A room needs a name', $roomError(['name' => ' ']), 'Give the room a name, like GR2.');
check('Room names are unique', $roomError(['name' => 'gr2']), "There's already a room called gr2.");
check('Canopy must be more than 0', $roomError(['canopy_m2' => '0']), 'Canopy needs to be a number of square metres, more than 0.');
check('Reset days are 0 to 60', $roomError(['reset_days' => '61']), 'Reset days needs to be a whole number from 0 to 60.');
check('The light must be a light-like entity', $roomError(['light_entity' => 'sensor.gr2_par']), 'The light needs to be a light, switch, input boolean or binary sensor entity, like light.gr2_lights.');
check('Lights on is a time', $roomError(['lights_on' => '25:00']), 'Lights on needs to be a time like 06:00.');
check('Light hours are 1 to 24', $roomError(['vege_hours' => '0']), 'Light hours need to be whole numbers from 1 to 24.');
check('Sensors must be sensor entities', $roomError([], ['temperature' => ['switch.heater']]), "switch.heater isn't a sensor entity.");
check('Several problems are listed together', $roomError(['name' => '', 'canopy_m2' => 'x']), 'Give the room a name, like GR2. Canopy needs to be a number of square metres, more than 0.');
Rooms::save($pdo, ['name' => 'GR2', 'canopy_m2' => '12', 'reset_days' => '3', 'light_entity' => '', 'lights_on' => '18:00', 'vege_hours' => '18', 'flower_hours' => '12'], [], $room);
check('Editing a room keeps its name and changes its numbers', [(float) Rooms::find($pdo, $room)['canopy_m2'], Rooms::find($pdo, $room)['lights_on']], [12.0, '18:00']);
check('Editing a room with no sensors clears them', Rooms::sensors($pdo, $room)['temperature'], []);
check('Area reads in m²', Rooms::area(12.5), '12.5 m²');

// Retiring
$a = makeCultivar($pdo);
$grow = planGrow($pdo, ['room_id' => $room, 'start' => 'date', 'start_date' => '2026-12-01', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '4']]]);
checkThrows("A room with a grow on can't be retired", static fn () => Rooms::retire($pdo, $room), UserError::class, 'GR2 still has GR2 #1 planned or growing');
Grows::cancel($pdo, $grow, 'Sam');
Rooms::retire($pdo, $room);
check('A room with only cancelled grows can be retired', Rooms::find($pdo, $room)['retired_at'] !== null, true);
check('Retired rooms leave the list', array_column(Rooms::all($pdo), 'name'), []);
check('but are kept', array_column(Rooms::all($pdo, true), 'name'), ['GR2']);
$other = makeRoom($pdo);
check('Its name can be used again', Rooms::find($pdo, $other)['name'], 'GR2');
checkThrows("and then it can't come back until renamed", static fn () => Rooms::restore($pdo, $room), UserError::class, 'Rename it first');

// --- Cultivars ---------------------------------------------------------------------------------
$blank = Cultivars::blank($pdo);
check('A new cultivar starts from the defaults', [$blank['rooting_days'], $blank['flower_days'], $blank['plants_per_m2']], ['14', '63', '9']);
check('with Defoliate on flower day 21', $blank['extras'], [['name' => 'Defoliate', 'when' => 'flower_day', 'days' => '21']]);
$extras = Cultivars::extras($pdo, $a);
check('Extras are saved as anchor and offset', [$extras[0]['name'], $extras[0]['anchor'], (int) $extras[0]['offset_days']], ['Defoliate', 'flip', 21]);
$c = Cultivars::save($pdo, ['name' => 'Cultivar C', 'rooting_days' => '14', 'vege_days' => '7', 'flower_days' => '60', 'dry_days' => '10', 'plants_per_m2' => '9', 'fade_days' => '10'], [
    ['name' => 'Defoliate', 'when' => 'flower_day', 'days' => '21'],
    ['name' => 'Second defoliation', 'when' => 'flower_day', 'days' => '42'],
    ['name' => 'Check trichomes', 'when' => 'before_harvest', 'days' => '5'],
    ['name' => 'Pot up', 'when' => 'after_clones', 'days' => '10'],
    ['name' => '', 'when' => 'flower_day', 'days' => ''],
], null);
$extras = Cultivars::extras($pdo, $c);
check('Blank extra rows are ignored', count($extras), 4);
check('Days before harvest are a negative offset', [$extras[2]['anchor'], (int) $extras[2]['offset_days']], ['harvest', -5]);
check('Extras read back for the form the way they were typed', array_map([Cultivars::class, 'extraForForm'], $extras), [
    ['name' => 'Defoliate', 'when' => 'flower_day', 'days' => '21'],
    ['name' => 'Second defoliation', 'when' => 'flower_day', 'days' => '42'],
    ['name' => 'Check trichomes', 'when' => 'before_harvest', 'days' => '5'],
    ['name' => 'Pot up', 'when' => 'after_clones', 'days' => '10'],
]);
check('and read well in a list', array_map([Cultivars::class, 'describeExtra'], $extras), ['flower day 21', 'flower day 42', '5 days before harvest', '10 days after taking clones']);
$cultivarError = static function (array $over, array $extras = []) use ($pdo): string {
    try {
        Cultivars::save($pdo, $over + ['name' => 'Cultivar Z', 'rooting_days' => '14', 'vege_days' => '7', 'flower_days' => '60', 'dry_days' => '10', 'plants_per_m2' => '9', 'fade_days' => '0'], $extras, null);
        return '';
    } catch (UserError $e) {
        return $e->getMessage();
    }
};
check('A cultivar needs a name', $cultivarError(['name' => '']), 'Give the cultivar a name.');
check('Cultivar names are unique', $cultivarError(['name' => 'cultivar c']), "There's already a cultivar called cultivar c.");
check('Flower days are 1 to 180', $cultivarError(['flower_days' => '0']), 'Flower days needs to be a whole number from 1 to 180.');
check('Plants per m² must be more than 0', $cultivarError(['plants_per_m2' => '0']), 'Plants per m² needs to be a number more than 0.');
check("Athena Fade can't be longer than flower", $cultivarError(['fade_days' => '61']), 'Athena Fade days needs to be a whole number from 0 to 60.');
check("Athena Fade can't start before the flip", $cultivarError(['flower_days' => '20', 'fade_days' => '30']), "Athena Fade can't start before the flip, so keep its days under the flower days.");
check('An extra needs its days', $cultivarError([], [['name' => 'Lollipop', 'when' => 'flower_day', 'days' => '']]), 'Lollipop needs a number of days from 0 to 365.');
check('Weeks for flower days', [Cultivars::daysAndWeeks(63), Cultivars::daysAndWeeks(60), Cultivars::daysAndWeeks(7)], ['63 days (9 weeks)', '60 days (8.6 weeks)', '7 days (1 week)']);
Cultivars::retire($pdo, $c);
checkTrue('A retired cultivar leaves the library list', !in_array('Cultivar C', array_column(Cultivars::all($pdo), 'name'), true));
Cultivars::restore($pdo, $c);
checkTrue('and can come back', in_array('Cultivar C', array_column(Cultivars::all($pdo), 'name'), true));

// --- Abbreviations and extra clones ---------------------------------------------------------------------
$refused = static function (array $over) use ($pdo): string {
    try {
        makeCultivar($pdo, $over);
        return '';
    } catch (UserError $e) {
        return $e->getMessage();
    }
};
check('An abbreviation is letters and numbers', $refused(['name' => 'Cultivar V', 'abbreviation' => 'C V']), 'An abbreviation is letters and numbers only, up to 10, like CA.');
check('up to 10 of them', $refused(['name' => 'Cultivar V', 'abbreviation' => 'ABCDEFGHIJK']), 'An abbreviation is letters and numbers only, up to 10, like CA.');
$withAbbr = makeCultivar($pdo, ['name' => 'Cultivar W', 'abbreviation' => 'CW']);
check('It is kept as typed', Cultivars::find($pdo, $withAbbr)['abbreviation'], 'CW');
check("Two cultivars in use can't share one, whatever its capitals", $refused(['name' => 'Cultivar V', 'abbreviation' => 'cw']), 'Cultivar W already goes by CW.');
check('A cultivar can go without one', Cultivars::find($pdo, makeCultivar($pdo, ['name' => 'Cultivar X']))['abbreviation'], '');
check('Extra clones start at the Settings default, 20%', (int) Cultivars::find($pdo, $withAbbr)['clone_extra_pct'], 20);
check('or can be set', (int) Cultivars::find($pdo, makeCultivar($pdo, ['name' => 'Cultivar Y', 'clone_extra_pct' => '35']))['clone_extra_pct'], 35);
check('but not past 200%', $refused(['name' => 'Cultivar V', 'clone_extra_pct' => '250']), 'Extra clones needs to be a whole number from 0 to 200 percent.');

// --- The room form's lists of lights and sensors ------------------------------------------------------
check('A long reading is cut to one decimal place', EntityPicker::reading('23.2322387695312'), '23.2');
check('and rounded, not just cut', EntityPicker::reading('22.1776910400391'), '22.2');
check('One place stays as it is', EntityPicker::reading('28.0'), '28.0');
check('Two places become one', EntityPicker::reading('1.12'), '1.1');
check('A whole number stays whole', EntityPicker::reading('912'), '912');
check('A tiny minus rounds to a plain 0.0', EntityPicker::reading('-0.04'), '0.0');
check('Below zero still reads below zero', EntityPicker::reading('-3.456'), '-3.5');
check('A number in e notation is cut too', EntityPicker::reading('1.5e-5'), '0.0');
check('Words stay as they are', [EntityPicker::reading('unavailable'), EntityPicker::reading('on'), EntityPicker::reading('')], ['unavailable', 'on', '']);
$groups = EntityPicker::group([
    ['entity_id' => 'sensor.gr1_midroom_temperature', 'state' => '23.2322387695312', 'attributes' => ['friendly_name' => 'GR1 Midroom Temperature', 'unit_of_measurement' => '°C', 'device_class' => 'temperature']],
    ['entity_id' => 'sensor.gr1_door_temperature', 'state' => '28.0', 'attributes' => ['friendly_name' => 'GR1 Door Temperature', 'unit_of_measurement' => '°C', 'device_class' => 'temperature']],
    ['entity_id' => 'sensor.gr1_humidity', 'state' => 'unavailable', 'attributes' => ['friendly_name' => 'GR1 Humidity', 'unit_of_measurement' => '%', 'device_class' => 'humidity']],
    ['entity_id' => 'sensor.gr1_vpd', 'state' => '1.0473', 'attributes' => ['friendly_name' => 'GR1 VPD', 'unit_of_measurement' => 'kPa']],
    ['entity_id' => 'sensor.gr1_co2', 'state' => '912', 'attributes' => ['friendly_name' => 'GR1 CO2', 'unit_of_measurement' => 'ppm', 'device_class' => 'carbon_dioxide']],
    ['entity_id' => 'switch.gr1_lights', 'state' => 'on', 'attributes' => ['friendly_name' => 'GR1 Lights']],
]);
check('The room form lists each reading as it shows it, sorted by name', array_map(static fn (array $list): array => array_column($list, 'state', 'entity_id'), $groups), [
    'light' => ['switch.gr1_lights' => 'on'],
    'temperature' => ['sensor.gr1_door_temperature' => '28.0', 'sensor.gr1_midroom_temperature' => '23.2'],
    'humidity' => ['sensor.gr1_humidity' => 'unavailable'],
    'vpd' => ['sensor.gr1_vpd' => '1.0'],
    'co2' => ['sensor.gr1_co2' => '912'],
]);

finish();
