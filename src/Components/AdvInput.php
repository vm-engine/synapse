<?php

declare(strict_types=1);

namespace VmEngine\Synapse\Components;

use Illuminate\Support\Str;
use Illuminate\View\Component;
use InvalidArgumentException;

class AdvInput extends Component
{
    /** @var array<string, string> Preset name => regex source matching one character */
    public const PRESETS = [
        'digits' => '[0-9]',
        'alpha' => '[A-Za-z]',
        'alphanumeric' => '[A-Za-z0-9]',
        'hex' => '[0-9A-Fa-f]',
    ];

    /** Effective maximum length: `length` wins over `maxlength`. */
    public ?int $limit;

    public string $counterId;

    /**
     * @param  string|null  $allow  Preset (digits, alpha, alphanumeric, hex) or a literal list of allowed characters
     * @param  string|null  $pattern  Regex source tested against each character (must also pass $allow)
     * @param  int|null  $maxlength  Maximum number of characters
     * @param  int|null  $length  Exact number of characters required (wins over $maxlength)
     * @param  bool  $counter  Show a character counter
     * @param  string|null  $case  'upper' or 'lower', applied as the user types
     * @param  bool  $trim  Trim surrounding whitespace on blur
     */
    public function __construct(
        public ?string $allow = null,
        public ?string $pattern = null,
        public ?int $maxlength = null,
        public ?int $length = null,
        public bool $counter = false,
        public ?string $case = null,
        public bool $trim = false,
    ) {
        if ($case !== null && ! in_array($case, ['upper', 'lower'], true)) {
            throw new InvalidArgumentException("adv-input: case must be 'upper' or 'lower', got '{$case}'.");
        }

        if ($pattern !== null && @preg_match('~^(?:'.str_replace('~', '\~', $pattern).')$~u', '') === false) {
            throw new InvalidArgumentException("adv-input: invalid pattern '{$pattern}'.");
        }

        $this->limit = $length ?? $maxlength;
        $this->counterId = 'adv-input-counter-'.Str::lower(Str::random(8));
    }

    /** Regex source matching ONE allowed character, or null when `allow` is not set. */
    public function allowRegex(): ?string
    {
        if ($this->allow === null || $this->allow === '') {
            return null;
        }

        return self::PRESETS[$this->allow] ?? '['.addcslashes($this->allow, '\\]^-[').']';
    }

    /**
     * Config handed to Alpine.data('synapseAdvInput').
     *
     * @return array{allow: ?string, pattern: ?string, case: ?string, max: ?int, exact: bool, trim: bool, left: string, model: ?string}
     */
    public function config(?string $model): array
    {
        return [
            'allow' => $this->allowRegex(),
            'pattern' => $this->pattern,
            'case' => $this->case,
            'max' => $this->limit,
            'exact' => $this->length !== null,
            'trim' => $this->trim,
            'left' => __('left'),
            'model' => $model !== null && $model !== '' ? $model : null,
        ];
    }

    /**
     * Attributes the component adds to the <input> itself. No native `maxlength`: the browser would cut a
     * paste to N raw characters BEFORE the filter runs, so rejected characters ("1234 5678 …") would use up
     * the budget. The JS filter enforces the limit after filtering instead.
     *
     * @return array<string, int|string>
     */
    public function inputAttributes(): array
    {
        return array_filter([
            'inputmode' => $this->allow === 'digits' ? 'numeric' : null,
            'aria-describedby' => $this->counter ? $this->counterId : null,
        ], static fn ($value): bool => $value !== null);
    }

    public function render()
    {
        return view('synapse::components.adv-input');
    }
}
