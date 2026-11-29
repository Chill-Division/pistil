<?php

declare(strict_types=1);

namespace Pistil\Web;

/**
 * The request and response: reading form fields, who's asking, redirects
 * and the headers every page sends.
 */
final class Http
{
    /**
     * Who's using PISTIL. Home Assistant's ingress says, in headers only it
     * can set (nginx lets nothing else reach the app).
     */
    public static function user(): string
    {
        foreach (['HTTP_X_REMOTE_USER_DISPLAY_NAME', 'HTTP_X_REMOTE_USER_NAME'] as $header) {
            $name = trim((string) ($_SERVER[$header] ?? ''));
            if ($name !== '') {
                return self::safeName($name);
            }
        }
        return getenv('PISTIL_DEV_USER') ?: 'Someone';
    }

    public static function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public static function get(string $key, string $default = ''): string
    {
        $value = $_GET[$key] ?? $default;
        return is_string($value) ? $value : $default;
    }

    public static function post(string $key, string $default = ''): string
    {
        $value = $_POST[$key] ?? $default;
        return is_string($value) ? $value : $default;
    }

    /** @return array<mixed> a POSTed list or table, like rows[0][cultivar_id] */
    public static function postArray(string $key): array
    {
        $value = $_POST[$key] ?? [];
        return is_array($value) ? $value : [];
    }

    public static function getInt(string $key): int
    {
        return (int) self::get($key, '0');
    }

    public static function postInt(string $key): int
    {
        return (int) self::post($key, '0');
    }

    /**
     * Where to go back to after a form: a relative "?p=..." address from the
     * form, or $fallback. Anything else (another site) is ignored.
     */
    public static function back(string $fallback): string
    {
        $back = self::post('back', self::get('back'));
        return preg_match('/^\?p=[a-z-]+(&[a-z_]+=[A-Za-z0-9_.%-]*)*$/', $back) ? $back : $fallback;
    }

    /** Go to a page after a form, so a refresh doesn't send it twice. */
    public static function redirect(string $url): void
    {
        if (!preg_match('/^\?p=/', $url)) {
            $url = '?p=today';
        }
        header('Location: ' . $url, true, 303);
    }

    /** $url with "&ok=..." on the end, for the message at the top of the next page. */
    public static function withMessage(string $url, string $code, array $params = []): string
    {
        return $url . '&' . http_build_query(['ok' => $code] + $params, '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** The headers every page sends. */
    public static function securityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        // Everything ships with the app, so it works on a box with no internet.
        // No framing rules: Home Assistant shows PISTIL in a frame.
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'");
    }

    /**
     * A Home Assistant user's name as it's kept: printable characters only,
     * at most 60.
     */
    private static function safeName(string $name): string
    {
        $name = (string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $name);
        return \Pistil\Input::text($name, 60) ?: 'Someone';
    }
}
