<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit\Checks;

use Closure;
use Illuminate\Support\Facades\Http;
use Throwable;
use VmEngine\Synapse\ProdAudit\Check;
use VmEngine\Synapse\ProdAudit\Finding;

/**
 * Probes http://<APP_URL host> for a redirect to https and prints the snippet for the detected web
 * server. Report-only: server config is never edited. Both seams are injectable for tests.
 */
final class WebServerCheck implements Check
{
    private const SNIPPETS = [
        'apache' => "# public/.htaccess, above the Laravel rules\nRewriteCond %{HTTPS} off\nRewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]",
        'nginx' => "server {\n    listen 80;\n    server_name example.com;\n    return 301 https://\$host\$request_uri;\n}",
        'caddy' => 'Caddy redirects http to https automatically for any site with a hostname: nothing to add.',
    ];

    private const LOCAL_SIGNALS = ['/etc/nginx' => 'nginx', '/etc/apache2' => 'apache', '/etc/httpd' => 'apache', '/etc/caddy' => 'caddy'];

    /**
     * @param  (Closure(string): ?array{status: int, location: ?string, server: ?string})|null  $probe
     * @param  (Closure(): list<string>)|null  $signals
     */
    public function __construct(private readonly ?Closure $probe = null, private readonly ?Closure $signals = null) {}

    public function name(): string
    {
        return 'Web server (http to https)';
    }

    public function run(): array
    {
        $url = (string) config('app.url');

        if ($url === '') {
            return [Finding::warn('APP_URL is empty: cannot check the http to https redirect', hint: $this->hint([]))];
        }

        $httpUrl = (string) preg_replace('#^https://#i', 'http://', $url);
        $result = ($this->probe ?? $this->httpProbe(...))($httpUrl);
        $hint = $this->hint($this->detect($result['server'] ?? null));

        if ($result === null) {
            return [Finding::warn("Could not reach {$httpUrl} to check the https redirect", hint: $hint)];
        }

        $redirects = in_array($result['status'], [301, 302, 307, 308], true)
            && str_starts_with(strtolower((string) $result['location']), 'https://');

        return [$redirects
            ? Finding::pass('http redirects to https')
            : Finding::fail("{$httpUrl} does not redirect to https", hint: $hint)];
    }

    /** @return array{status: int, location: ?string, server: ?string}|null */
    private function httpProbe(string $url): ?array
    {
        try {
            $response = Http::timeout(3)->withoutRedirecting()->get($url);
        } catch (Throwable) {
            return null;
        }

        return [
            'status' => $response->status(),
            'location' => $response->header('Location') ?: null,
            'server' => $response->header('Server') ?: null,
        ];
    }

    /** @return list<string> */
    private function detect(?string $serverHeader): array
    {
        $found = [];

        foreach (['nginx', 'apache', 'caddy', 'litespeed'] as $name) {
            if (stripos((string) $serverHeader, $name) !== false) {
                $found[] = $name === 'litespeed' ? 'apache' : $name;
            }
        }

        if ($found === []) {
            $found = $this->signals !== null ? ($this->signals)() : $this->localSignals();
        }

        return array_values(array_unique($found));
    }

    /** @return list<string> */
    private function localSignals(): array
    {
        $found = [];

        foreach (self::LOCAL_SIGNALS as $dir => $name) {
            if (is_dir($dir)) {
                $found[] = $name;
            }
        }

        return $found;
    }

    /** @param  list<string>  $servers */
    private function hint(array $servers): string
    {
        $names = $servers === [] ? array_keys(self::SNIPPETS) : $servers;
        $lines = [$servers === [] ? 'Web server not detected: all snippets shown.' : 'Detected: '.implode(', ', $servers)];

        foreach ($names as $name) {
            $lines[] = '';
            $lines[] = $name.':';
            $lines[] = self::SNIPPETS[$name];
        }

        return implode("\n", $lines);
    }
}
