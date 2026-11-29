<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Talking to Home Assistant's REST API through the Supervisor, with the
 * token every app gets (homeassistant_api in config.yaml).
 *
 * Plain PHP streams, no curl: the app image has only PHP's core. Every call
 * gives an answer rather than throwing, because Home Assistant restarting
 * or being slow must never break a page or the background loop.
 */
final class HomeAssistant
{
    private string $base;
    private string $token;
    private float $timeout;

    public function __construct(string $base, string $token, float $timeout = 15.0)
    {
        $this->base = rtrim($base, '/');
        $this->token = $token;
        $this->timeout = $timeout;
    }

    /** The client for this app, or null when there's no token (running on a dev PC). */
    public static function fromConfig(): ?self
    {
        $token = Config::supervisorToken();
        return $token === '' ? null : new self(Config::supervisorUrl(), $token);
    }

    /**
     * One call to the API. $path starts after /api, like /states.
     *
     * @return array{ok: bool, status: int, data: mixed, error: string}
     */
    public function request(string $method, string $path, ?array $body = null, ?float $timeout = null): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => "Authorization: Bearer {$this->token}\r\nContent-Type: application/json\r\nAccept: application/json",
            'content' => $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'timeout' => $timeout ?? $this->timeout,
            // Read the answer even when it's an error, to say what went wrong
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($this->base . '/core/api' . $path, false, $context);

        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            }
        }
        if ($response === false || $status === 0) {
            return ['ok' => false, 'status' => 0, 'data' => null, 'error' => "Couldn't reach Home Assistant"];
        }
        $data = json_decode($response, true);
        if ($status >= 200 && $status < 300) {
            return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => ''];
        }
        $message = is_array($data) && isset($data['message']) ? (string) $data['message'] : trim(strip_tags($response));
        return ['ok' => false, 'status' => $status, 'data' => $data, 'error' => "Home Assistant said $status" . ($message !== '' ? ": $message" : '')];
    }

    /** @return list<array<string, mixed>>|null every entity's state, or null if Home Assistant didn't answer */
    public function states(): ?array
    {
        $result = $this->request('GET', '/states');
        return $result['ok'] && is_array($result['data']) ? $result['data'] : null;
    }

    /** @return array<string, mixed>|null one entity's state */
    public function state(string $entityId): ?array
    {
        $result = $this->request('GET', '/states/' . rawurlencode($entityId));
        return $result['ok'] && is_array($result['data']) ? $result['data'] : null;
    }

    /**
     * History of some entities between two times, as [unix time, state]
     * steps per entity. The first step of each is its state at $from.
     *
     * @param list<string> $entityIds
     * @return array<string, list<array{0: int, 1: string}>>|null
     */
    public function history(array $entityIds, int $from, int $to): ?array
    {
        if ($entityIds === []) {
            return [];
        }
        $query = http_build_query([
            'end_time' => gmdate('Y-m-d\TH:i:s\Z', $to),
            'filter_entity_id' => implode(',', $entityIds),
        ]) . '&minimal_response&no_attributes';
        $result = $this->request('GET', '/history/period/' . rawurlencode(gmdate('Y-m-d\TH:i:s\Z', $from)) . '?' . $query, null, 60.0);
        if (!$result['ok'] || !is_array($result['data'])) {
            return null;
        }
        $byEntity = array_fill_keys($entityIds, []);
        foreach ($result['data'] as $list) {
            if (!is_array($list) || $list === []) {
                continue;
            }
            // With minimal_response only the first entry names the entity
            $entityId = (string) ($list[0]['entity_id'] ?? '');
            foreach ($list as $entry) {
                $when = $entry['last_changed'] ?? $entry['last_updated'] ?? null;
                $time = is_string($when) ? strtotime($when) : false;
                if ($time !== false && $entityId !== '') {
                    $byEntity[$entityId][] = [$time, (string) ($entry['state'] ?? '')];
                }
            }
        }
        return $byEntity;
    }

    /** Create or update an entity's state, like sensor.pistil_upcoming. */
    public function setState(string $entityId, string $state, array $attributes): array
    {
        return $this->request('POST', '/states/' . rawurlencode($entityId), ['state' => $state, 'attributes' => $attributes], 10.0);
    }

    /** Remove an entity PISTIL made, such as a retired room's. */
    public function removeState(string $entityId): array
    {
        return $this->request('DELETE', '/states/' . rawurlencode($entityId), null, 10.0);
    }
}
