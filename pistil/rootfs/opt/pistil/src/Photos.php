<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Photos of a grow. The phone does the heavy lifting before upload
 * (js/photos.js): it shrinks the photo to 1920 pixels on the long side,
 * makes a small thumbnail, and drops the location data. This class checks
 * what arrives really is a JPEG of a sensible size, files it under
 * /data/photos/<grow id>/ and serves it back.
 *
 * The app image has no image library, on purpose (it's small and has
 * nothing to update). getimagesize() is part of PHP's core.
 */
final class Photos
{
    /** The biggest files accepted: the photo and its thumbnail. */
    public const MAX_BYTES = 8 * 1024 * 1024;
    public const MAX_THUMB_BYTES = 512 * 1024;

    /** The most pixels on a side. The phone sends 1920 (or fewer) and 480. */
    public const MAX_SIDE = 6000;
    public const MAX_THUMB_SIDE = 1024;

    /**
     * File a photo and its thumbnail (temporary paths, like PHP's uploads)
     * against a grow. Returns the photo's id.
     *
     * @param string $takenAt when it was taken, Y-m-d\TH:i:s local, from the photo itself where it says
     * @throws UserError when it isn't a photo PISTIL can keep
     */
    public static function store(\PDO $pdo, int $growId, ?int $growCultivarId, string $takenAt, string $caption, string $user, string $file, string $thumb): int
    {
        $grow = Grows::find($pdo, $growId);
        if ($grow === null) {
            throw new UserError("That grow doesn't exist any more.");
        }
        if ($grow['cancelled_at'] !== null) {
            throw new UserError('That grow was cancelled, so it takes no more photos.');
        }
        if ($growCultivarId !== null && Db::value($pdo, 'SELECT id FROM grow_cultivars WHERE id = ? AND grow_id = ?', [$growCultivarId, $growId]) === null) {
            $growCultivarId = null;
        }
        [$width, $height] = self::checkJpeg($file, self::MAX_BYTES, self::MAX_SIDE, 'The photo');
        self::checkJpeg($thumb, self::MAX_THUMB_BYTES, self::MAX_THUMB_SIDE, 'The thumbnail');

        $folder = Config::photosDir() . '/' . $growId;
        if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
            throw new \RuntimeException("Can't make the photo folder $folder");
        }
        // A name nobody can guess, and nothing from the upload in it
        $name = Clock::now()->format('Ymd-His') . '-' . bin2hex(random_bytes(6));
        $relative = "$growId/$name.jpg";
        $relativeThumb = "$growId/$name-t.jpg";
        $bytes = filesize($file) + filesize($thumb);
        if (!self::place($file, Config::photosDir() . '/' . $relative) || !self::place($thumb, Config::photosDir() . '/' . $relativeThumb)) {
            @unlink(Config::photosDir() . '/' . $relative);
            throw new \RuntimeException("Couldn't save the photo in $folder");
        }

        try {
            return Db::transaction($pdo, static function () use ($pdo, $growId, $growCultivarId, $takenAt, $caption, $user, $relative, $relativeThumb, $width, $height, $bytes): int {
                $id = Db::insert($pdo, 'photos', [
                    'grow_id' => $growId,
                    'grow_cultivar_id' => $growCultivarId,
                    'taken_at' => self::takenAt($takenAt),
                    'caption' => Input::text($caption, 200),
                    'file' => $relative,
                    'thumb' => $relativeThumb,
                    'width' => $width,
                    'height' => $height,
                    'bytes' => $bytes,
                    'uploaded_at' => Clock::stamp(),
                    'uploaded_by' => $user,
                ]);
                Events::log($pdo, 'photo.added', $growId, "photo:$id", [], $user);
                return $id;
            });
        } catch (\Throwable $e) {
            @unlink(Config::photosDir() . '/' . $relative);
            @unlink(Config::photosDir() . '/' . $relativeThumb);
            throw $e;
        }
    }

    public static function find(\PDO $pdo, int $id): ?array
    {
        return Db::one($pdo, 'SELECT p.*, gc.name AS cultivar_name FROM photos p LEFT JOIN grow_cultivars gc ON gc.id = p.grow_cultivar_id WHERE p.id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> a grow's photos, oldest first */
    public static function forGrow(\PDO $pdo, int $growId): array
    {
        return Db::all($pdo, 'SELECT p.*, gc.name AS cultivar_name FROM photos p LEFT JOIN grow_cultivars gc ON gc.id = p.grow_cultivar_id WHERE p.grow_id = ? ORDER BY p.taken_at, p.id', [$growId]);
    }

    /** The file on disk for a photo, or its thumbnail. */
    public static function path(array $photo, bool $thumb = false): string
    {
        return Config::photosDir() . '/' . ($thumb ? $photo['thumb'] : $photo['file']);
    }

    public static function setCaption(\PDO $pdo, int $id, string $caption): void
    {
        if (self::find($pdo, $id) === null) {
            throw new UserError("That photo doesn't exist any more.");
        }
        Db::update($pdo, 'photos', $id, ['caption' => Input::text($caption, 200)]);
    }

    public static function delete(\PDO $pdo, int $id, string $user): void
    {
        $photo = self::find($pdo, $id);
        if ($photo === null) {
            return;
        }
        Db::transaction($pdo, static function () use ($pdo, $photo, $id, $user): void {
            Db::run($pdo, 'DELETE FROM photos WHERE id = ?', [$id]);
            Events::log($pdo, 'photo.deleted', (int) $photo['grow_id'], "photo:$id", [], $user);
        });
        @unlink(self::path($photo));
        @unlink(self::path($photo, true));
    }

    /** @return array{count: int, bytes: int} every photo kept, and their size */
    public static function totals(\PDO $pdo): array
    {
        $row = Db::one($pdo, 'SELECT COUNT(*) AS count, COALESCE(SUM(bytes), 0) AS bytes FROM photos');
        return ['count' => (int) $row['count'], 'bytes' => (int) $row['bytes']];
    }

    /** "1.2 GB", "340 MB", "85 KB" */
    public static function size(int $bytes): string
    {
        if ($bytes >= 1024 ** 3) {
            return number_format($bytes / 1024 ** 3, 1) . ' GB';
        }
        if ($bytes >= 1024 ** 2) {
            return number_format($bytes / 1024 ** 2, $bytes >= 100 * 1024 ** 2 ? 0 : 1) . ' MB';
        }
        return $bytes === 0 ? '0 KB' : max(1, (int) round($bytes / 1024)) . ' KB';
    }

    /**
     * The local time a photo was taken, with its offset. The phone sends
     * what the photo says (no offset, it's the camera's local time). If
     * that's missing, unreadable or in the future, it's now.
     */
    public static function takenAt(string $value): string
    {
        $zone = new \DateTimeZone(date_default_timezone_get());
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $value)) {
            $when = \DateTimeImmutable::createFromFormat(strlen($value) === 16 ? 'Y-m-d\TH:i' : 'Y-m-d\TH:i:s', $value, $zone);
            if ($when !== false && $when <= Clock::now()->modify('+1 day') && $when->format('Y') >= '2000') {
                return $when->format('Y-m-d\TH:i:sP');
            }
        }
        return Clock::stamp();
    }

    /**
     * Check $path is a JPEG within the limits. Returns its width and height.
     *
     * @return array{0: int, 1: int}
     */
    private static function checkJpeg(string $path, int $maxBytes, int $maxSide, string $what): array
    {
        $size = is_file($path) ? filesize($path) : false;
        if ($size === false || $size === 0) {
            throw new UserError("$what didn't arrive. Try again.");
        }
        if ($size > $maxBytes) {
            throw new UserError("$what is too big. Take it again, or pick a smaller one.");
        }
        // The first bytes, not the name, say what a file is
        $start = (string) file_get_contents($path, false, null, 0, 3);
        $info = @getimagesize($path);
        if ($start !== "\xFF\xD8\xFF" || $info === false || $info[2] !== IMAGETYPE_JPEG) {
            throw new UserError("$what isn't a JPEG. Take it with the camera, or save it as a JPEG first.");
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] > $maxSide || $info[1] > $maxSide) {
            throw new UserError("$what is too many pixels across. Take it again, or pick a smaller one.");
        }
        return [(int) $info[0], (int) $info[1]];
    }

    /** Move an uploaded file into place (copy for anything that isn't an upload, like the tests' files). */
    private static function place(string $from, string $to): bool
    {
        $ok = is_uploaded_file($from) ? move_uploaded_file($from, $to) : copy($from, $to);
        if ($ok) {
            @chmod($to, 0644);
        }
        return $ok;
    }
}
