<?php

/**
 * Photos (src/Photos.php): only real JPEGs of a sensible size are kept, under
 * a name nobody can guess, with the date from the photo itself; deleting
 * removes the files; and which grow day a photo shows.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Config;
use Pistil\Db;
use Pistil\Grows;
use Pistil\Photos;
use Pistil\Stage;
use Pistil\UserError;

/** A tiny real JPEG (1 x 1, grey), with its size in the header changed to $width x $height. */
function jpeg(int $width = 2560, int $height = 1920, int $padTo = 0): string
{
    $bytes = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
    $sof = strpos($bytes, "\xFF\xC2");
    $bytes = substr_replace($bytes, pack('n', $height) . pack('n', $width), $sof + 5, 4);
    if ($padTo > strlen($bytes)) {
        // Padding after the end-of-image marker, so it's still a JPEG
        $bytes .= str_repeat("\0", $padTo - strlen($bytes));
    }
    $path = tempnam($GLOBALS['TEST_DATA_DIR'], 'jpg');
    file_put_contents($path, $bytes);
    return $path;
}

at('2026-12-20 10:00');
$pdo = freshDb();
$room = makeRoom($pdo);
$grow = planGrow($pdo, ['room_id' => $room, 'start' => 'date', 'start_date' => '2026-12-01', 'vege_days' => '8', 'rows' => [['cultivar_id' => makeCultivar($pdo), 'canopy_m2' => '10']]]);
$gc = (int) Grows::cultivars($pdo, $grow)[0]['id'];

// --- Keeping a photo ------------------------------------------------------------------------
$id = Photos::store($pdo, $grow, $gc, '2026-12-19T14:32:05', '  Canopy  looking  even ', 'Sam', jpeg(), jpeg(480, 360));
$photo = Photos::find($pdo, $id);
check('The photo is kept with its size', [(int) $photo['width'], (int) $photo['height']], [2560, 1920]);
check('and the time from the photo, in NZ time', $photo['taken_at'], '2026-12-19T14:32:05+13:00');
check('and its caption tidied', $photo['caption'], 'Canopy looking even');
check('and who added it', $photo['uploaded_by'], 'Sam');
check('and which cultivar it shows', $photo['cultivar_name'], 'Cultivar A');
checkTrue('Its name is made up, not taken from the upload', (bool) preg_match('#^\d+/\d{8}-\d{6}-[0-9a-f]{12}\.jpg$#', $photo['file']), $photo['file']);
checkTrue('Both files are in the grow\'s photo folder', is_file(Photos::path($photo)) && is_file(Photos::path($photo, true)) && strpos(Photos::path($photo), Config::photosDir() . "/$grow/") === 0);
check('Adding it is in the history', Pistil\Events::forGrow($pdo, $grow)[0]['action'], 'photo.added');
check('A cultivar from another grow is dropped, not trusted', (int) Photos::find($pdo, Photos::store($pdo, $grow, 99999, '', '', 'Sam', jpeg(), jpeg(480, 360)))['grow_cultivar_id'], 0);

// --- When it was taken ------------------------------------------------------------------------
check('No date in the photo: now', Photos::takenAt(''), '2026-12-20T10:00:00+13:00');
check('A date in the future: now', Photos::takenAt('2027-03-01T10:00:00'), '2026-12-20T10:00:00+13:00');
check('Rubbish: now', Photos::takenAt("2026-12-19'; DROP TABLE photos"), '2026-12-20T10:00:00+13:00');
check('Minutes without seconds are fine', Photos::takenAt('2026-12-19T08:15'), '2026-12-19T08:15:00+13:00');
check('A camera with its clock at 1970: now', Photos::takenAt('1970-01-01T00:00:00'), '2026-12-20T10:00:00+13:00');

// --- What's refused --------------------------------------------------------------------------
$png = tempnam($GLOBALS['TEST_DATA_DIR'], 'png');
file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
$text = tempnam($GLOBALS['TEST_DATA_DIR'], 'txt');
file_put_contents($text, '<?php echo "not a photo";');
$refused = static function (string $file, string $thumb, int $growId = 0) use ($pdo, $grow): string {
    try {
        Photos::store($pdo, $growId ?: $grow, null, '', '', 'Sam', $file, $thumb);
        return '';
    } catch (UserError $e) {
        return $e->getMessage();
    }
};
$before = (int) Db::value($pdo, 'SELECT COUNT(*) FROM photos');
check('A PNG is refused', $refused($png, jpeg(480, 360)), "The photo isn't a JPEG. Take it with the camera, or save it as a JPEG first.");
check('A script named like a photo is refused', $refused($text, jpeg(480, 360)), "The photo isn't a JPEG. Take it with the camera, or save it as a JPEG first.");
check('A file over 8 MB is refused', $refused(jpeg(2560, 1920, Photos::MAX_BYTES + 1), jpeg(480, 360)), 'The photo is too big. Take it again, or pick a smaller one.');
check('Too many pixels is refused', $refused(jpeg(7000, 5000), jpeg(480, 360)), 'The photo is too many pixels across. Take it again, or pick a smaller one.');
check('A thumbnail as big as a photo is refused', $refused(jpeg(), jpeg(2560, 1920)), 'The thumbnail is too many pixels across. Take it again, or pick a smaller one.');
check('A missing file is refused', $refused($GLOBALS['TEST_DATA_DIR'] . '/nothing.jpg', jpeg(480, 360)), "The photo didn't arrive. Try again.");
check('A grow that does not exist', $refused(jpeg(), jpeg(480, 360), 99999), "That grow doesn't exist any more.");
check('Nothing refused was kept', (int) Db::value($pdo, 'SELECT COUNT(*) FROM photos'), $before);
check('and no files were left behind', count(glob(Config::photosDir() . "/$grow/*")), $before * 2);
Grows::cancel($pdo, $grow, 'Sam');
check('A cancelled grow takes no more photos', $refused(jpeg(), jpeg(480, 360)), 'That grow was cancelled, so it takes no more photos.');

// --- Captions, deleting and totals --------------------------------------------------------------------
Photos::setCaption($pdo, $id, 'Day 18, even canopy');
check('A caption can be changed', Photos::find($pdo, $id)['caption'], 'Day 18, even canopy');
$totals = Photos::totals($pdo);
check('Totals count every photo', $totals['count'], 2);
$paths = [Photos::path($photo), Photos::path($photo, true)];
Photos::delete($pdo, $id, 'Sam');
check('Deleting removes the photo', Photos::find($pdo, $id), null);
check('and both its files', [is_file($paths[0]), is_file($paths[1])], [false, false]);
check('and says so in the history', Pistil\Events::forGrow($pdo, $grow)[0]['action'], 'photo.deleted');
Photos::delete($pdo, $id, 'Sam');
check('Deleting twice is harmless', Photos::totals($pdo)['count'], 1);
check('Sizes read well', [Photos::size(0), Photos::size(500), Photos::size(85 * 1024), Photos::size(int_from(1.5 * 1024 ** 2)), Photos::size(340 * 1024 ** 2), Photos::size(int_from(1.2 * 1024 ** 3))], ['0 KB', '1 KB', '85 KB', '1.5 MB', '340 MB', '1.2 GB']);

// --- Which day a photo shows ---------------------------------------------------------------------------
$checkpoints = [
    ['kind' => 'clone', 'planned_date' => '2026-11-17'], ['kind' => 'transplant', 'planned_date' => '2026-12-01'],
    ['kind' => 'flip', 'planned_date' => '2026-12-09'], ['kind' => 'harvest', 'planned_date' => '2027-02-10'],
];
check('Before the clones', Stage::dayOf($checkpoints, '2026-11-10'), null);
check('While the clones root', Stage::dayOf($checkpoints, '2026-11-20'), 'Clones day 3');
check('In vege', Stage::dayOf($checkpoints, '2026-12-05'), 'Vege day 4');
check('On the flip day', Stage::dayOf($checkpoints, '2026-12-09'), 'Flower day 0');
check('In flower', Stage::dayOf($checkpoints, '2027-01-01'), 'Flower day 23');
check('On harvest day', Stage::dayOf($checkpoints, '2027-02-10'), 'Flower day 63');
check('After the harvest', Stage::dayOf($checkpoints, '2027-02-12'), 'After harvest');

function int_from(float $value): int
{
    return (int) round($value);
}

finish();
