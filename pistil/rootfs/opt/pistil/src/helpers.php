<?php

/**
 * Small helpers for the page templates in views/. They're plain functions,
 * not in the Pistil namespace, so templates can call e() and url() without
 * any use lines.
 */

declare(strict_types=1);

use Pistil\Web\Icons;
use Pistil\Web\View;

/** Escape text for HTML, between tags and inside quoted attributes. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * A link to a page, always relative ("?p=grow&id=3"). Home Assistant shows
 * PISTIL under a deep ingress address, so a link starting with / would leave
 * it.
 */
function url(string $page, array $params = []): string
{
    return '?' . http_build_query(['p' => $page] + $params, '', '&', PHP_QUERY_RFC3986);
}

/** The hidden form field every POST form needs (see Web\Csrf). */
function token_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(View::get('token')) . '">';
}

/** An inline SVG icon (see Web\Icons). */
function icon(string $name, string $class = ''): string
{
    return Icons::svg($name, $class);
}

/**
 * A piece of a page from views/partials/, with only the variables given (and
 * the shared ones like today and the form token). Each runs in its own
 * scope, so a partial can never overwrite the page's own variables.
 */
function partial(string $name, array $vars = []): string
{
    return View::render('partials/' . $name, $vars);
}

/** "1 plant" or "5 plants" */
function plural(int $count, string $one, string $many): string
{
    return $count . ' ' . ($count === 1 ? $one : $many);
}
