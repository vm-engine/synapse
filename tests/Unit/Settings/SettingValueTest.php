<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use VmEngine\Synapse\Resources\Field;
use VmEngine\Synapse\Settings\SettingValue;

it('casts what dbconf() stores to the field type', function (Field $field, mixed $stored, mixed $expected) {
    expect(SettingValue::cast($field, $stored))->toBe($expected);
})->with([
    'toggle "1"' => [fn () => Field::toggle('on'), '1', true],
    'toggle "0"' => [fn () => Field::toggle('on')->default(true), '0', false],
    'toggle "" (how dbconf() stores false)' => [fn () => Field::toggle('on')->default(true), '', false],
    'toggle unset uses the default' => [fn () => Field::toggle('on')->default(true), null, true],
    'number integer' => [fn () => Field::number('vat'), '11', 11],
    'number decimal' => [fn () => Field::number('vat'), '12.5', 12.5],
    'number not numeric uses the default' => [fn () => Field::number('vat')->default(11), 'abc', 11],
    'select numeric id' => [fn () => Field::select('issuer', [2 => 'Two']), '2', 2],
    'select code' => [fn () => Field::select('currency', ['IDR' => 'Rupiah']), 'IDR', 'IDR'],
    'select leading zero stays a string' => [fn () => Field::select('code', ['007' => 'Bond']), '007', '007'],
    'text empty uses the default' => [fn () => Field::text('name')->default('My Shop'), '', 'My Shop'],
    'text' => [fn () => Field::text('name'), 'Corner Shop', 'Corner Shop'],
    'date unparsable uses the default' => [fn () => Field::date('opens_on'), 'not a date', null],
]);

it('casts a stored date to CarbonImmutable', function () {
    $date = SettingValue::cast(Field::date('opens_on'), '2026-11-24');

    expect($date)->toBeInstanceOf(CarbonImmutable::class)
        ->and($date?->format('Y-m-d'))->toBe('2026-11-24');
});

it('encodes form values the way it reads them back', function (Field $field, mixed $value, string $stored) {
    expect(SettingValue::encode($field, $value))->toBe($stored)
        ->and(SettingValue::encode($field, SettingValue::cast($field, $stored)))->toBe($stored);
})->with([
    'toggle on' => [fn () => Field::toggle('on'), true, '1'],
    'toggle off' => [fn () => Field::toggle('on'), false, '0'],
    'number' => [fn () => Field::number('vat'), '12.5', '12.5'],
    'select' => [fn () => Field::select('issuer', [2 => 'Two']), '2', '2'],
    'date string' => [fn () => Field::date('opens_on'), '2026-11-24', '2026-11-24'],
    'text' => [fn () => Field::text('name'), 'Corner Shop', 'Corner Shop'],
]);

it('encodes an empty value as an empty string', function () {
    expect(SettingValue::encode(Field::number('vat'), null))->toBe('')
        ->and(SettingValue::encode(Field::date('opens_on'), ''))->toBe('');
});
