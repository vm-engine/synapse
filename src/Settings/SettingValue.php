<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Settings;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Stringable;
use Throwable;
use VmEngine\Synapse\Resources\Field;

/**
 * Converts between what dbconf() stores (a string, or null when nothing is stored) and a setting's
 * typed value. An empty or unreadable stored value means the field default.
 */
final class SettingValue
{
    public static function cast(Field $field, mixed $stored): mixed
    {
        if ($field->type === 'toggle') {
            $bool = $stored === null ? null : filter_var($stored, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

            return $bool ?? (bool) $field->default;
        }

        if ($stored === null || $stored === '') {
            return self::default($field);
        }

        return match ($field->type) {
            'number' => is_numeric($stored) ? $stored + 0 : self::default($field),
            'select' => filter_var($stored, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE) ?? (is_scalar($stored) ? (string) $stored : self::default($field)),
            'date' => self::date($stored) ?? self::default($field),
            default => is_scalar($stored) ? (string) $stored : self::default($field),
        };
    }

    /** The string dbconf() stores for a form value: "1"/"0" for toggles, Y-m-d for dates, "" when empty. */
    public static function encode(Field $field, mixed $value): string
    {
        return match (true) {
            $field->type === 'toggle' => filter_var($value, FILTER_VALIDATE_BOOL) ? '1' : '0',
            $value === null || $value === '' => '',
            $field->type === 'date' => self::date($value)?->format('Y-m-d') ?? '',
            $value instanceof Stringable || is_scalar($value) => (string) $value,
            default => '',
        };
    }

    private static function default(Field $field): mixed
    {
        return $field->type === 'date' ? self::date($field->default) : $field->default;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
