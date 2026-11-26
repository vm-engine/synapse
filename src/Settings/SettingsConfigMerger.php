<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Settings;

use Illuminate\Support\Str;

/**
 * Adds each module's "Settings" backend nav entry to the compiled `synapps` config at boot; what
 * module.json already declares under the same key wins. The name is translated when the nav
 * renders ("__" prefix). ACL is not merged: the module declares an "acl.settings" block itself.
 */
final class SettingsConfigMerger
{
    public function merge(SettingsRegistry $registry): void
    {
        foreach ($registry->modules() as $module) {
            $nav = 'synapps.nav.backend.'.$module;

            $this->setIfMissing("{$nav}.name", Str::headline($module));
            $this->setIfMissing("{$nav}.icon", 'ph ph-gear');
            $this->setIfMissing("{$nav}.sub.settings", [
                'id' => 'settings',
                'name' => '__Settings',
                'route' => $module.'.settings',
                'class' => '',
                'icon' => 'ph ph-gear',
                'acl' => $module.'.settings',
            ]);
        }
    }

    private function setIfMissing(string $path, mixed $value): void
    {
        if (config($path) === null) {
            config([$path => $value]);
        }
    }
}
