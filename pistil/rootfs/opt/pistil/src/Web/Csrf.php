<?php

declare(strict_types=1);

namespace Pistil\Web;

use Pistil\Clock;
use Pistil\Dates;
use Pistil\Settings;

/**
 * Proof that a form was sent from one of PISTIL's own pages.
 *
 * Only Home Assistant's ingress can reach PISTIL, and its cookie keeps other
 * sites out. This is a second lock: every form carries a token made from a
 * secret only this install knows and today's date. A form left open
 * overnight still works the next day. Browsers that send Sec-Fetch-Site must
 * say the form came from the same site.
 */
final class Csrf
{
    public static function token(\PDO $pdo, ?string $day = null): string
    {
        return substr(hash_hmac('sha256', 'pistil-form|' . ($day ?? Clock::today()), self::secret($pdo)), 0, 40);
    }

    /** @throws Forbidden when the form didn't come from PISTIL */
    public static function check(\PDO $pdo, string $sent): void
    {
        $site = (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
        if ($site !== '' && $site !== 'same-origin' && $site !== 'none') {
            throw new Forbidden('That form came from somewhere else.');
        }
        $today = Clock::today();
        foreach ([$today, Dates::addDays($today, -1)] as $day) {
            if (hash_equals(self::token($pdo, $day), $sent)) {
                return;
            }
        }
        throw new Forbidden('That page was open too long. Go back, refresh it and try again.');
    }

    private static function secret(\PDO $pdo): string
    {
        $secret = Settings::meta($pdo, 'form_secret');
        if ($secret === null) {
            $secret = bin2hex(random_bytes(32));
            Settings::setMeta($pdo, 'form_secret', $secret);
        }
        return $secret;
    }
}
