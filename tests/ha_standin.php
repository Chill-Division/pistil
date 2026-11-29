<?php

/**
 * A stand-in for Home Assistant's API through the Supervisor, so the tests
 * (and a dev PC) can try everything PISTIL asks of Home Assistant without one.
 *
 *   STANDIN_DIR=/tmp/standin php -S 127.0.0.1:8899 tests/ha_standin.php
 *
 * then run PISTIL pointed at it:
 *
 *   PISTIL_SUPERVISOR_URL=http://127.0.0.1:8899 SUPERVISOR_TOKEN=test-token ...
 *
 * STANDIN_DIR holds what it answers with, all optional:
 * - states.json: a list of state objects, as GET /api/states gives them
 * - history.json: entity id => list of [ISO time, state]
 * - down: if this file exists, every call gets a 502 (Home Assistant restarting)
 *
 * Every request is added to requests.log in the same folder, one JSON per
 * line, so tests can see what PISTIL sent.
 */

$dir = getenv('STANDIN_DIR') ?: sys_get_temp_dir() . '/pistil-standin';
if (!is_dir($dir)) {
    mkdir($dir, 0755, true);
}
$method = $_SERVER['REQUEST_METHOD'];
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $query);
$body = file_get_contents('php://input');
file_put_contents("$dir/requests.log", json_encode(['method' => $method, 'path' => $path, 'query' => $query, 'body' => json_decode($body, true)]) . "\n", FILE_APPEND);

header('Content-Type: application/json');
if (is_file("$dir/down")) {
    http_response_code(502);
    echo '{"message": "Bad gateway"}';
    return;
}
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if ($auth !== 'Bearer test-token') {
    http_response_code(401);
    echo '{"message": "401: Unauthorized"}';
    return;
}

$states = is_file("$dir/states.json") ? json_decode(file_get_contents("$dir/states.json"), true) : [];

if ($method === 'GET' && $path === '/core/api/states') {
    echo json_encode($states);
    return;
}
if (preg_match('#^/core/api/states/([a-z_]+\.[a-z0-9_]+)$#', $path, $m)) {
    $entityId = $m[1];
    if ($method === 'GET') {
        foreach ($states as $state) {
            if ($state['entity_id'] === $entityId) {
                echo json_encode($state);
                return;
            }
        }
        http_response_code(404);
        echo '{"message": "Entity not found."}';
        return;
    }
    if ($method === 'POST') {
        $data = json_decode($body, true);
        http_response_code(201);
        echo json_encode(['entity_id' => $entityId, 'state' => $data['state'] ?? '', 'attributes' => $data['attributes'] ?? []]);
        return;
    }
    if ($method === 'DELETE') {
        echo '{"message": "Entity removed."}';
        return;
    }
}
if ($method === 'GET' && preg_match('#^/core/api/history/period/(.+)$#', $path, $m)) {
    $from = strtotime($m[1]);
    $to = isset($query['end_time']) ? strtotime($query['end_time']) : time();
    $history = is_file("$dir/history.json") ? json_decode(file_get_contents("$dir/history.json"), true) : [];
    $out = [];
    foreach (explode(',', (string) ($query['filter_entity_id'] ?? '')) as $entityId) {
        $list = [];
        $before = null;
        foreach ($history[$entityId] ?? [] as [$when, $state]) {
            $time = strtotime($when);
            if ($time <= $from) {
                $before = [$when, $state];
            } elseif ($time <= $to) {
                $list[] = ['state' => $state, 'last_changed' => $when];
            }
        }
        // Like Home Assistant: the state at the start comes first, and only
        // the first entry names the entity (minimal_response)
        if ($before !== null) {
            array_unshift($list, ['state' => $before[1], 'last_changed' => $before[0]]);
        }
        if ($list !== []) {
            $list[0]['entity_id'] = $entityId;
            $out[] = $list;
        }
    }
    echo json_encode($out);
    return;
}
http_response_code(404);
echo '{"message": "Not found"}';
