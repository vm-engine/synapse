<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit\Checks;

use VmEngine\Synapse\ProdAudit\Check;
use VmEngine\Synapse\ProdAudit\EnvFile;
use VmEngine\Synapse\ProdAudit\Finding;
use VmEngine\Synapse\ProdAudit\Fix;

/** Secure session cookie and a safe same_site. HSTS is SecureHeaders' job and is always registered. */
final class SessionCheck implements Check
{
    public function __construct(private readonly EnvFile $env) {}

    public function name(): string
    {
        return 'Session and cookies';
    }

    public function run(): array
    {
        $secure = $this->env->get('SESSION_SECURE_COOKIE') ?? (config('session.secure') === true ? 'true' : 'false');

        $findings = [
            strtolower($secure) === 'true'
                ? Finding::pass('SESSION_SECURE_COOKIE is true')
                : Finding::fail(
                    'SESSION_SECURE_COOKIE is not true: session cookies can travel over plain http',
                    $this->env->exists() ? new Fix('Set SESSION_SECURE_COOKIE=true in .env', fn () => $this->env->set('SESSION_SECURE_COOKIE', 'true')) : null,
                ),
        ];

        $sameSite = strtolower((string) config('session.same_site'));

        $findings[] = in_array($sameSite, ['lax', 'strict'], true)
            ? Finding::pass('session same_site is '.$sameSite)
            : Finding::warn('session same_site is not lax or strict', hint: "Set SESSION_SAME_SITE=lax (or 'same_site' in config/session.php).");

        return $findings;
    }
}
