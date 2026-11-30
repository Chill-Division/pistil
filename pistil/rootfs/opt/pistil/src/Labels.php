<?php

declare(strict_types=1);

namespace Pistil;

/**
 * What a checkpoint says on screen and on the Home Assistant dashboard.
 *
 * A checkpoint keeps a short name ("Harvest", "Defoliate"). Lists add the
 * cultivar, and lists that mix rooms add the room too, so a dashboard line
 * reads "Take 108 Cultivar A clones for GR2" (with how many, extra included).
 */
final class Labels
{
    /**
     * @param array<string, mixed> $c a checkpoint with kind, name, cultivar_name and room_name, and clones for clone checkpoints
     * @param bool $withRoom say which room (for lists across every room)
     */
    public static function checkpoint(array $c, bool $withRoom = false): string
    {
        $cultivar = trim((string) ($c['cultivar_name'] ?? ''));
        $room = trim((string) ($c['room_name'] ?? ''));
        $showRoom = $withRoom && $room !== '';
        $in = $showRoom ? " in $room" : '';

        switch ($c['kind']) {
            case 'clone':
                // How many to take, with the cultivar's extra: "Take 108 Cultivar A clones"
                $count = (int) ($c['clones'] ?? 0) > 0 ? (int) $c['clones'] . ' ' : '';
                return ($cultivar === '' ? "Take {$count}clones" : "Take $count$cultivar clones") . ($showRoom ? " for $room" : '');
            case 'transplant':
                return $room === '' ? 'Transplant' : "Transplant into $room";
            case 'flip':
                return $showRoom ? "Flip $room to flower" : 'Flip to flower';
            case 'harvest':
                return ($cultivar === '' ? 'Harvest' : "Harvest $cultivar") . $in;
            case 'fade':
                return $c['name'] . ($cultivar === '' ? '' : " on $cultivar") . $in;
            case 'dry':
                return ($cultivar === '' ? 'Dry finished' : "Dry finished for $cultivar") . ($showRoom ? " from $room" : '');
            case 'reset':
                return $showRoom ? "$room reset done" : 'Room reset done';
            default:
                // An extra's name can be a verb (Defoliate) or a thing
                // (Lollipop), so the cultivar goes after a dot
                return $c['name'] . ($cultivar === '' ? '' : " · $cultivar") . $in;
        }
    }
}
