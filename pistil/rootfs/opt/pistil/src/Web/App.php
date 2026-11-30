<?php

declare(strict_types=1);

namespace Pistil\Web;

use Pistil\Clock;
use Pistil\Config;
use Pistil\Db;
use Pistil\Log;
use Pistil\UserError;
use Pistil\WhatsNew;

use const Pistil\VERSION;

/**
 * Every request starts here (public/index.php). Pages are chosen by ?p=,
 * so every address stays at the same depth under Home Assistant's ingress
 * path and relative links always work. GET shows a page (Pages), POST does
 * something (Actions) and then goes to a page, so a refresh never does it
 * twice.
 */
final class App
{
    public static function run(): void
    {
        require_once dirname(__DIR__) . '/helpers.php';
        Http::securityHeaders();
        $page = Http::get('p', 'today');
        Log::context((Http::method() === 'POST' ? 'action ' : 'page ') . preg_replace('/[^a-z-]/', '', $page), Http::user());
        Log::catchPhpWarnings();

        // The watchdog's check (config.yaml): PHP is answering
        if ($page === 'health') {
            header('Content-Type: text/plain');
            echo 'ok';
            return;
        }

        View::share('version', VERSION);
        View::share('today', Clock::today());
        View::share('token', '');
        try {
            $pdo = Db::open(Config::dbPath());
        } catch (\Throwable $e) {
            $ref = Log::exception($e, "The database wouldn't open");
            $message = $e instanceof UserError ? $e->getMessage() : "PISTIL couldn't open its database.";
            View::page('error', ['title' => 'Something went wrong', 'message' => $message, 'ref' => $ref], 500);
            return;
        }
        View::share('token', Csrf::token($pdo));
        View::share('whatsNew', null);
        if (Http::method() !== 'POST' && !in_array($page, ['photo', 'logs-download'], true)) {
            // After an update, the first page anyone opens shows what changed
            // (pages only, not the photos and downloads they load)
            try {
                View::share('whatsNew', WhatsNew::toShow($pdo));
            } catch (\Throwable $e) {
                Log::exception($e, "What's new couldn't be worked out");
            }
        }

        try {
            if (Http::method() === 'POST') {
                Csrf::check($pdo, Http::post('_token'));
                Actions::handle($pdo, $page);
            } else {
                Pages::handle($pdo, $page);
            }
        } catch (Forbidden $e) {
            Log::warning('A form was refused: ' . $e->getMessage(), ['sec_fetch_site' => (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')]);
            self::fail($page, 403, $e->getMessage());
        } catch (NotFound $e) {
            self::fail($page, 404, $e->getMessage());
        } catch (UserError $e) {
            self::fail($page, 400, $e->getMessage());
        } catch (\Throwable $e) {
            $ref = Log::exception($e);
            self::fail($page, 500, 'Something went wrong there.', $ref);
        }
    }

    private static function fail(string $page, int $status, string $message, string $ref = ''): void
    {
        if (headers_sent()) {
            return;
        }
        if (str_starts_with($page, 'api-') || isset($_SERVER['HTTP_X_PISTIL_FETCH'])) {
            Http::json(['ok' => false, 'error' => $message . ($ref !== '' ? " Reference $ref." : ''), 'ref' => $ref], $status);
            return;
        }
        View::page('error', ['title' => $status === 404 ? 'Not found' : 'That didn\'t work', 'message' => $message, 'ref' => $ref], $status);
    }
}
