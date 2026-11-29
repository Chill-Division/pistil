<?php

declare(strict_types=1);

namespace Pistil\Web;

/**
 * Page templates (views/*.php). A template is plain PHP and HTML. It gets
 * the variables it's given, plus anything shared with every page (the form
 * token, the version, the menu).
 */
final class View
{
    /** @var array<string, mixed> */
    private static array $shared = [];

    public static function share(string $key, $value): void
    {
        self::$shared[$key] = $value;
    }

    /** @return mixed */
    public static function get(string $key)
    {
        return self::$shared[$key] ?? null;
    }

    /** A template's HTML. */
    public static function render(string $template, array $vars = []): string
    {
        $file = dirname(__DIR__, 2) . '/views/' . $template . '.php';
        if (!preg_match('/^[a-z_\/]+$/', $template) || !is_file($file)) {
            throw new \InvalidArgumentException("No template called $template");
        }
        extract(self::$shared + $vars, EXTR_SKIP);
        ob_start();
        try {
            include $file;
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }

    /**
     * Send a whole page: the template inside the layout (app bar and menu).
     *
     * @param array<string, mixed> $vars title (browser tab), nav (menu item to mark), and the template's own
     */
    public static function page(string $template, array $vars = [], int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        $vars['content'] = self::render($template, $vars);
        echo self::render('layout', $vars);
    }
}
