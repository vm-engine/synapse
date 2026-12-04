<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Exceptions;

/**
 * Marker for exceptions whose message is safe to show end users in production. Anything else is
 * replaced by a generic message there; the real one stays in the log.
 */
interface UserFacing {}
