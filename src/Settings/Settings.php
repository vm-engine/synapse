<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Settings;

use Illuminate\Support\Str;
use VmEngine\Synapse\Resources\Field;

/**
 * A module's typed settings, declared once and listed in module.json "settings". Every value is
 * stored through dbconf() under "{module}.{key}.{field}" ("{module}.{field}" when key() is null),
 * so a module adopts this over the dbconf() keys it already uses, with no data migration.
 */
abstract class Settings
{
    /** The module id, e.g. "pm". */
    abstract public static function module(): string;

    /** The middle key segment, e.g. "invoice"; null stores the fields straight under the module. */
    public static function key(): ?string
    {
        return null;
    }

    /** "pm.invoice" (or "pm"): the dotted prefix of every key this class declares. */
    final public static function prefix(): string
    {
        $key = static::key();

        return static::module().($key === null ? '' : '.'.$key);
    }

    /** The panel title on the settings page. */
    public function label(): string
    {
        return Str::headline(static::key() ?? static::module());
    }

    /** @return list<Field> text, textarea, number, select, date or toggle fields, read with setting() */
    abstract public function fields(): array;

    /** @return list<Field> toggles, read with feature() */
    public function features(): array
    {
        return [];
    }
}
