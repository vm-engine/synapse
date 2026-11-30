<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Console\Commands;

use Illuminate\Console\Command;
use VmEngine\Synapse\Theme\ThemeTokens;

class SynAppsThemeTokens extends Command
{
    protected $signature = 'synapps:theme:tokens';

    protected $description = 'Show the resolved design tokens (theme.json defaults + synapps/config/theme.token.json) and any invalid values';

    public function handle(ThemeTokens $tokens): int
    {
        $resolved = $tokens->resolved();
        $problems = $tokens->problems();

        foreach ($problems as $problem) {
            $this->components->warn($problem);
        }

        if ($resolved['light'] === [] && $resolved['dark'] === []) {
            $this->components->info('No design tokens are configured: nothing is added to the page.');

            return $problems === [] ? self::SUCCESS : self::FAILURE;
        }

        $this->printBlock(':root', $resolved['light']);
        $this->printBlock('.dark', $resolved['dark']);

        return $problems === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @param  array<string, string>  $variables */
    private function printBlock(string $selector, array $variables): void
    {
        if ($variables === []) {
            return;
        }

        $this->line($selector);

        foreach ($variables as $name => $value) {
            $this->line("  {$name}: {$value}");
        }
    }
}
