<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Something the person using PISTIL can fix, like a room with no canopy or a
 * date that doesn't exist. The message is shown to them as it is, so write it
 * for a grower: plain words, no semicolons or dashes.
 */
final class UserError extends \RuntimeException
{
}
