<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Settings;

use Illuminate\Support\Facades\Route;
use VmEngine\Synapse\Livewire\SettingsPage;

/**
 * Registers a module's settings page. Call it once from the module's routes/web.backend.php:
 * names, URLs and middleware come from the surrounding group, so no backend prefix is written here.
 */
final class SettingsRoutes
{
    public static function register(string $module): void
    {
        if (! app(SettingsRegistry::class)->hasModule($module)) {
            return;
        }

        Route::livewire('settings', SettingsPage::class)->name('settings')->defaults('module', $module);
    }
}
