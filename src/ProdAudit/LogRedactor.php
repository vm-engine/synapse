<?php

declare(strict_types=1);

namespace VmEngine\Synapse\ProdAudit;

use RuntimeException;

/**
 * Redacts credentials line by line (streamed, so big logs are fine). Redaction is idempotent, so
 * "lines affected" is 0 once a file is clean. Bearer runs first so its token is gone before the
 * generic key/value rule sees "Authorization: Bearer ...".
 */
final class LogRedactor
{
    private const PATTERNS = [
        '/(Bearer\s+)[A-Za-z0-9\-._~+\/]+=*/i',
        '/\b((?:pass(?:word|wd)?|pwd|secret|token|api[_-]?key|authorization)["\']?\s*[=:]\s*["\']?)[^\s"\'&,;}]+/i',
        '/base64:[A-Za-z0-9+\/]{40,}={0,2}/',
        '/((?:laravel_session|XSRF-TOKEN|remember_web_[a-f0-9]+)=)[^;\s"\']+/',
    ];

    public function redactLine(string $line): string
    {
        foreach (self::PATTERNS as $pattern) {
            $line = preg_replace($pattern, '${1}[REDACTED]', $line) ?? $line;
        }

        return preg_replace_callback(
            '/\b(?:\d[ -]?){12,18}\d\b/',
            fn (array $match): string => $this->passesLuhn($match[0]) ? '[REDACTED]' : $match[0],
            $line,
        ) ?? $line;
    }

    public function countAffectedLines(string $path): int
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return 0;
        }

        $count = 0;

        while (($line = fgets($handle)) !== false) {
            if ($this->redactLine($line) !== $line) {
                $count++;
            }
        }

        fclose($handle);

        return $count;
    }

    /**
     * Rewrites the file in place and returns the number of lines changed. The redacted copy goes to a
     * temp file first, then is copied over the original: copy() keeps the original's inode, owner and
     * mode, so the web server user can still append to it.
     * ponytail: a failure mid-copy can truncate the log; fine for logs, add a rename if it ever matters.
     */
    public function redactFile(string $path): int
    {
        $temp = $path.'.redacting';
        $in = fopen($path, 'rb');
        $out = fopen($temp, 'wb');

        if ($in === false || $out === false) {
            throw new RuntimeException("Could not open {$path} for redaction.");
        }

        $changed = 0;

        while (($line = fgets($in)) !== false) {
            $redacted = $this->redactLine($line);
            $changed += $redacted === $line ? 0 : 1;
            fwrite($out, $redacted);
        }

        fclose($in);
        fclose($out);

        $copied = copy($temp, $path);
        @unlink($temp);

        if (! $copied) {
            throw new RuntimeException("Could not write the redacted log over {$path}.");
        }

        return $changed;
    }

    private function passesLuhn(string $candidate): bool
    {
        $digits = (string) preg_replace('/\D/', '', $candidate);
        $sum = 0;

        foreach (array_reverse(str_split($digits)) as $index => $digit) {
            $value = (int) $digit * ($index % 2 === 1 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return $sum % 10 === 0;
    }
}
