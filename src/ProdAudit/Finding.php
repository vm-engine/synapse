<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit;

/** One audit result. `$hint` is printed under the message (a snippet or instruction). */
final readonly class Finding
{
    public function __construct(
        public Severity $severity,
        public string $message,
        public ?Fix $fix = null,
        public ?string $hint = null,
    ) {}

    public static function pass(string $message): self
    {
        return new self(Severity::Pass, $message);
    }

    public static function warn(string $message, ?Fix $fix = null, ?string $hint = null): self
    {
        return new self(Severity::Warn, $message, $fix, $hint);
    }

    public static function fail(string $message, ?Fix $fix = null, ?string $hint = null): self
    {
        return new self(Severity::Fail, $message, $fix, $hint);
    }
}
