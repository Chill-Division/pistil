<?php

declare(strict_types=1);

namespace Pistil\Web;

/** A request PISTIL won't act on (a form without its token). Shown as a 403. */
final class Forbidden extends \RuntimeException
{
}
