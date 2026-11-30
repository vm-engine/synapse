<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Robots;

/**
 * Robots directives set by page code while a request renders, for the cases a module.json rule
 * cannot express (for example a CMS item that carries its own noindex flag). Request-scoped, so
 * nothing leaks into the next request under Octane. It can only add restrictions.
 */
final class Robots
{
    private bool $noindex = false;

    private bool $nofollow = false;

    public function noindex(): static
    {
        $this->noindex = true;

        return $this;
    }

    public function nofollow(): static
    {
        $this->nofollow = true;

        return $this;
    }

    public function isNoindex(): bool
    {
        return $this->noindex;
    }

    public function isNofollow(): bool
    {
        return $this->nofollow;
    }
}
