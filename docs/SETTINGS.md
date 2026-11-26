# Settings (typed, tenant-aware)

A **Settings** class declares a module's user-changeable settings and feature flags once: their type, default, validation and help text. From that, Synapse renders the module's settings page, and code reads typed values with `setting()` and `feature()`.

Values are stored through `dbconf()`, in the same `group.key` rows a module already uses, so adopting this needs no data migration and old `dbconf()` calls keep working. Inside a tenant, every value can be overridden per tenant (see [Tenants and dbconf()](#tenants-and-dbconf)).

It's opt-in and additive. A module without a `settings` key in `module.json` behaves exactly as before, and hand-written settings pages keep working.

## Declaring settings

```php
namespace SynApps\Modules\Shop\Settings;

use VmEngine\Synapse\Resources\Field;
use VmEngine\Synapse\Settings\Settings;

final class CheckoutSettings extends Settings
{
    public static function module(): string
    {
        return 'shop';
    }

    public static function key(): ?string
    {
        return 'checkout';             // values live under "shop.checkout.*"
    }

    public function label(): string
    {
        return __('shop::settings.checkout'); // the panel title
    }

    public function fields(): array
    {
        return [
            Field::text('store_name')->default('My Shop')->description('Shown on invoices'),
            Field::number('vat')->default(11)->required()->rules(['min:0', 'max:100']),
            Field::select('currency', ['IDR' => 'Rupiah', 'USD' => 'US Dollar'])->default('IDR'),
            Field::select('warehouse', fn (): array => Warehouse::query()->pluck('name', 'id')->all()),
            Field::date('opens_on'),
            Field::toggle('guest_checkout')->default(true),
        ];
    }

    public function features(): array
    {
        return [Field::toggle('reviews')->label('Product reviews')->description('Let customers rate products')];
    }
}
```

- **Keys.** A setting's key is `{module}.{key}.{field}`. When `key()` returns `null` (the default), it is `{module}.{field}`. Modules, keys and field names must be `snake_case`, with no dots.
- **Field types.** The `Field` API is the one Resources use. Settings allow `text`, `textarea`, `number`, `select`, `date` and `toggle`. Relation types need a model, so they're rejected; a record picker is a `select` whose options come from the database.
- **`description()`** shows muted help text under the input, linked to it for screen readers. Resource forms honour it too.
- **Lazy options.** `Field::select()` also takes a closure. It runs only when the page renders or validates, at most once per request, never when a value is read.
- **One key space.** Fields and features share one key space within a class, and features must be toggles.

A module can declare several classes, for example `key()` `invoice` and `documents`. Each becomes its own panel on the page.

## Registering

1. List the classes in `module.json`, together with an `acl.settings` block. synapps-auth reads permissions from `module.json`, and `synapps:module:validate` warns when the block is missing:

   ```json
   {
       "settings": ["SynApps\\Modules\\Shop\\Settings\\CheckoutSettings"],
       "acl": {
           "settings": { "label": "Shop settings", "create": 0, "read": 1, "update": 1, "delete": 0 }
       }
   }
   ```

2. Register the page in `routes/web.backend.php`. The surrounding group supplies the URL and the name prefix:

   ```php
   use VmEngine\Synapse\Settings\SettingsRoutes;

   SettingsRoutes::register('shop'); // → /{backend}/shop/settings, route name "{backend}.shop.settings"
   ```

3. Run `php artisan synapps:config`. A "Settings" entry is added under the module's backend menu, unless `module.json` already declares `nav.backend.shop.sub.settings`.

`synapps:module:validate` also reports these problems:
- a class it cannot load;
- an invalid declaration, such as a dotted name, a duplicate name, a relation type, a feature that isn't a toggle, or a select without options;
- a class whose `module()` is another module's id.

## Reading values

```php
setting('shop.checkout.vat');            // 11 (int) until someone saves another value
setting('shop.checkout.vat', central: true); // the central value, even inside a tenant
feature('shop.checkout.reviews');        // bool
```

```blade
@feature('shop.checkout.reviews')
    <livewire:shop::reviews />
@endfeature
```

| Type | `setting()` returns | Stored as |
|---|---|---|
| toggle | `bool` (`'1'`, `'0'` and `''` are read the way `dbconf()` has always stored booleans) | `'1'` / `'0'` |
| number | `int` or `float` | the number as a string |
| select | `int` for a numeric value (record ids), otherwise `string` | the option key |
| date | `Carbon\CarbonImmutable` | `Y-m-d` |
| text, textarea | `string` | the text |

- **Defaults.** Nothing stored, an empty value, or a value that can't be read (for example `'abc'` for a number) returns the field's `default()`.
- **Undeclared keys.** `setting()` and `feature()` throw `InvalidArgumentException` for an undeclared key or for the other kind (a feature read with `setting()`, or the reverse). Untyped values keep using `dbconf()`.
- **Writing from code.** Use `dbconf(['shop.checkout.vat' => '12'])`.

## The settings page

- **Layout.** There is one panel per Settings class: its fields, then its features under a "Features" heading, each with an inline Save button.
- **Permissions.** Viewing requires `$user->can('{module}.settings.read')`, and saving requires `{module}.settings.update`. synapps-auth answers both. Without an auth package nothing grants them, so the page stays closed.
- **Saving** validates each field by its type plus `required()` and `rules()`, and writes **only the fields that changed**.
- **Event.** After a save or a reset, `VmEngine\Synapse\Events\SettingsSaved` fires with:
  - `module`;
  - `prefix` (e.g. `shop.checkout`);
  - `changes` (`full key => ['old' => …, 'new' => …]`, stored strings);
  - `tenantId`.

  An auth or audit package can log it.

## Tenants and dbconf()

`dbconf()` is tenant-aware. The `configs` table has a `tenant_id` column, and `0` is the central (global) row.

- **Reading.** `dbconf('group.key')` inside a tenant reads the tenant's own row, then the central row, then the default. A tenant row holding `NULL` counts as not set.
- **Writing.** `dbconf(['group.key' => $value])` inside a tenant writes the tenant's row.
- **`central: true`** (as the last argument) always reads or writes the central row: `dbconf('group.key', central: true)`, `dbconf([...], central: true)`.
- **`DbConfig::forget($group, $key)`** deletes the current scope's row. Inside a tenant, that means "use the central value again".
- **`DbConfig::hasOwn($group, $key)`** tells whether the current scope has its own row.
- **`DbConfig::tenantId()`** returns the active tenant, or `null`.

The active tenant comes from the `VmEngine\Synapse\Contracts\ConfigTenant` contract (`id(): ?int`). Synapse binds `NoConfigTenant`, which always answers `null`, and synapps-tenancy binds its own. `dbconf()` never needs tenancy to work:

| Situation | Behaviour |
|---|---|
| synapps-tenancy not installed | Everything is central, exactly as before. |
| Tenancy installed but not set up, or a central request | The binding answers `null`, so everything is central. |
| The tenant resolver throws | Reads fall back to the central row (reported once per process); writes rethrow, so a broken tenant context never overwrites a central value. |
| The `tenant_id` migration hasn't run yet | `dbconf()` uses the old queries and behaves exactly as before. |

On the settings page inside a tenant, a field without a tenant value is marked "Using the global value". A field the tenant changed gets a "Reset to global" button. Because only changed fields are saved, untouched fields keep following the central value.

**Upgrade note:** inside a tenant, every `dbconf()` write becomes per tenant. That includes counters, such as document numbering, which then start from the central value until the tenant has its own row. Write with `central: true` for anything that must stay global.

## Adopting it in an existing module

Pick `module()` and `key()` so the full keys match the `dbconf()` keys the module already uses. For example, synmod-pm's `pm.invoice.vat_percentage` is `module()` `pm`, `key()` `invoice`, field `vat_percentage`. Existing values are picked up as they are. Old `dbconf()` calls keep working, and they can move to `setting()` gradually.
