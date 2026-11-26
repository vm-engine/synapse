<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Livewire;

use DateTimeInterface;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use VmEngine\Synapse\Events\SettingsSaved;
use VmEngine\Synapse\Resources\Field;
use VmEngine\Synapse\Services\DbConfig;
use VmEngine\Synapse\Settings\Settings;
use VmEngine\Synapse\Settings\SettingsRegistry;
use VmEngine\Synapse\Settings\SettingValue;

/**
 * The generated settings page of one module: a panel per Settings class, each saved on its own.
 * Values go through dbconf(), so inside a tenant the page edits that tenant's values; only fields
 * that changed are written, which keeps the untouched ones following the central value.
 * Permissions: "{module}.settings.read" to view, "{module}.settings.update" to save or reset.
 */
class SettingsPage extends Component
{
    #[Locked]
    public string $module = '';

    /** @var array<string, array<string, mixed>> panel id => field name => form value */
    public array $data = [];

    public function mount(string $module): void
    {
        $this->module = $module;
        abort_if($this->panels() === [], 404);
        abort_unless($this->allows('read'), 403);
        synav()->setActiveMenu($module.'.settings');

        foreach ($this->panels() as $panel) {
            $this->load($panel);
        }
    }

    /** @return list<Settings> */
    public function panels(): array
    {
        return $this->registry()->forModule($this->module);
    }

    /** "shop.checkout" becomes "shop-checkout": the panel's key under `data`, free of dots. */
    public function panelId(Settings $panel): string
    {
        return str_replace('.', '-', $panel::prefix());
    }

    /**
     * A panel's fields, then its features (the view puts those under a "Features" heading).
     *
     * @return list<array{features: bool, inputs: list<array{field: Field, key: string, id: string, setting: string}>}>
     */
    public function sections(Settings $panel): array
    {
        return array_values(array_filter([
            ['features' => false, 'inputs' => $this->inputs($panel, $panel->fields())],
            ['features' => true, 'inputs' => $this->inputs($panel, $panel->features())],
        ], fn (array $section): bool => $section['inputs'] !== []));
    }

    /** @return list<array{value: string, label: string}> adv-select options, values as strings */
    public function optionsFor(Field $field): array
    {
        $options = [];

        foreach ($field->options() as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        return $options;
    }

    public function inTenant(): bool
    {
        return $this->dbConfig()->tenantId() !== null;
    }

    /** Inside a tenant: whether the tenant has its own value for this setting. */
    public function overridden(string $setting): bool
    {
        return $this->inTenant() && $this->dbConfig()->hasOwn(Str::before($setting, '.'), Str::after($setting, '.'));
    }

    public function canUpdate(): bool
    {
        return $this->allows('update');
    }

    public function save(string $panelId): void
    {
        abort_unless($this->allows('update'), 403);

        $panel = $this->panel($panelId);
        $fields = [...$panel->fields(), ...$panel->features()];
        [$rules, $attributes] = $this->rules($panelId, $fields);

        /** @var array<string, mixed> $validated */
        $validated = $this->validate($rules, [], $attributes)['data'][$panelId] ?? [];
        $changes = [];

        foreach ($fields as $field) {
            $setting = $panel::prefix().'.'.$field->name;
            $old = SettingValue::encode($field, $this->registry()->typed($setting));
            $new = SettingValue::encode($field, $validated[$field->name] ?? null);

            if ($new !== $old) {
                dbconf([$setting => $new]);
                $changes[$setting] = ['old' => $old, 'new' => $new];
            }
        }

        $this->load($panel);
        $this->saved($panel, $changes);
    }

    /** Inside a tenant: drop the tenant's own value so the setting follows the central one again. */
    public function resetToGlobal(string $setting): void
    {
        abort_unless($this->allows('update') && $this->inTenant(), 403);

        try {
            $entry = $this->registry()->entry($setting);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        abort_unless($this->module === $entry['settings']::module(), 404);

        $old = SettingValue::encode($entry['field'], $this->registry()->typed($setting));
        $this->dbConfig()->forget(Str::before($setting, '.'), Str::after($setting, '.'));
        $new = SettingValue::encode($entry['field'], $this->registry()->typed($setting));

        $this->load($entry['settings']);
        $this->saved($entry['settings'], [$setting => ['old' => $old, 'new' => $new]]);
    }

    public function render(): View
    {
        return view('synapse::livewire.settings-page');
    }

    /** @param  array<string, array{old: string, new: string}>  $changes */
    private function saved(Settings $panel, array $changes): void
    {
        if ($changes !== []) {
            SettingsSaved::dispatch($this->module, $panel::prefix(), $changes, $this->dbConfig()->tenantId());
        }

        $this->dispatch('notify', variant: 'success', title: __('Success'), message: __('Settings saved.'));
    }

    /** Fill the panel's form state from the typed values: Y-m-d for dates, strings for selects (adv-select matches exactly). */
    private function load(Settings $panel): void
    {
        foreach ([...$panel->fields(), ...$panel->features()] as $field) {
            $value = $this->registry()->typed($panel::prefix().'.'.$field->name);

            $this->data[$this->panelId($panel)][$field->name] = match (true) {
                $value instanceof DateTimeInterface => $value->format('Y-m-d'),
                $field->type === 'select' => is_scalar($value) ? (string) $value : null,
                default => $value,
            };
        }
    }

    /**
     * @param  list<Field>  $fields
     * @return list<array{field: Field, key: string, id: string, setting: string}>
     */
    private function inputs(Settings $panel, array $fields): array
    {
        $panelId = $this->panelId($panel);

        return array_map(fn (Field $field): array => [
            'field' => $field,
            'key' => "data.{$panelId}.{$field->name}",
            'id' => "f-data-{$panelId}-{$field->name}",
            'setting' => $panel::prefix().'.'.$field->name,
        ], $fields);
    }

    /**
     * @param  list<Field>  $fields
     * @return array{0: array<string, list<mixed>>, 1: array<string, string>} the rules and the field labels for messages
     */
    private function rules(string $panelId, array $fields): array
    {
        $rules = [];
        $attributes = [];

        foreach ($fields as $field) {
            $path = "data.{$panelId}.{$field->name}";
            $attributes[$path] = $field->label;
            $rules[$path] = [
                $field->required ? 'required' : 'nullable',
                ...match ($field->type) {
                    'number' => ['numeric'],
                    'date' => ['date'],
                    'toggle' => ['boolean'],
                    'select' => [Rule::in(array_map('strval', array_keys($field->options())))],
                    default => ['string'],
                },
                ...$field->rules,
            ];
        }

        return [$rules, $attributes];
    }

    private function panel(string $panelId): Settings
    {
        foreach ($this->panels() as $panel) {
            if ($this->panelId($panel) === $panelId) {
                return $panel;
            }
        }

        abort(404);
    }

    /** @param  'read'|'update'  $verb */
    private function allows(string $verb): bool
    {
        // synapps-auth answers "{module}.settings.{verb}" in User::can(); without an auth package
        // nothing grants it, so the page stays closed.
        $user = auth()->user();

        return $user instanceof Authorizable && $user->can("{$this->module}.settings.{$verb}");
    }

    private function registry(): SettingsRegistry
    {
        return app(SettingsRegistry::class);
    }

    private function dbConfig(): DbConfig
    {
        /** @var DbConfig */
        return app('dbconf');
    }
}
