<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Where PISTIL keeps things, and how it reaches Home Assistant.
 *
 * In the app everything lives in /data, the one folder Home Assistant keeps
 * through updates and puts in backups. The PISTIL_* environment variables
 * point development and the tests somewhere else. The app never sets them.
 */
final class Config
{
    /** The folder for the database and photos. */
    public static function dataDir(): string
    {
        $dir = getenv('PISTIL_DATA_DIR');
        if ($dir !== false && $dir !== '') {
            return rtrim($dir, '/');
        }
        if (!is_dir('/data')) {
            // Anywhere else inside the app is wiped on the next update, so
            // stop rather than save grows that would quietly disappear
            throw new \RuntimeException('PISTIL needs its /data folder, and it is missing.');
        }
        return '/data';
    }

    /** The database. This path must never change (AGENTS.md, rule 1). */
    public static function dbPath(): string
    {
        return self::dataDir() . '/pistil.db';
    }

    /** Photos, in a folder per grow. This path must never change either. */
    public static function photosDir(): string
    {
        return self::dataDir() . '/photos';
    }

    /**
     * The time zone dates are kept in: Home Assistant's own, which the
     * Supervisor passes to every app as TZ. New Zealand if it's missing or
     * not one PHP knows.
     */
    public static function timezone(): string
    {
        $tz = getenv('PISTIL_TZ') ?: getenv('TZ') ?: '';
        if ($tz !== '' && in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            return $tz;
        }
        return 'Pacific/Auckland';
    }

    /** Home Assistant's API, through the Supervisor. */
    public static function supervisorUrl(): string
    {
        return rtrim(getenv('PISTIL_SUPERVISOR_URL') ?: 'http://supervisor', '/');
    }

    /** The token the Supervisor gives the app (homeassistant_api in config.yaml). */
    public static function supervisorToken(): string
    {
        return (string) (getenv('SUPERVISOR_TOKEN') ?: '');
    }
}
