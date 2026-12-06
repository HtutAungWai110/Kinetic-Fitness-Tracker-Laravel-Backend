<?php

declare(strict_types=1);

namespace App\Services\Calories;

/**
 * Describes one optional key a client may send in `activity_logs.metadata`.
 *
 * The catalog exposes these fields through `GET /api/activities/catalog` so a
 * client can build the activity form, and the activity requests reuse them to
 * validate the same keys and ranges on write.
 */
final readonly class MetadataField
{
    /**
     * @param  list<string>|null  $allowed
     */
    private function __construct(
        public string $key,
        public string $label,
        public string $type,
        public ?string $unit = null,
        public bool $required = false,
        public ?float $min = null,
        public ?float $max = null,
        public ?array $allowed = null,
    ) {}

    public static function number(
        string $key,
        string $label,
        ?string $unit = null,
        ?float $min = null,
        ?float $max = null,
    ): self {
        return new self($key, $label, 'number', $unit, false, $min, $max);
    }

    public static function integer(
        string $key,
        string $label,
        ?string $unit = null,
        ?float $min = null,
        ?float $max = null,
    ): self {
        return new self($key, $label, 'integer', $unit, false, $min, $max);
    }

    public static function boolean(string $key, string $label): self
    {
        return new self($key, $label, 'boolean');
    }

    /**
     * @param  list<string>  $allowed
     */
    public static function choice(string $key, string $label, array $allowed): self
    {
        return new self($key, $label, 'string', null, false, null, null, $allowed);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type,
            'unit' => $this->unit,
            'required' => $this->required,
            'min' => $this->min,
            'max' => $this->max,
            'allowed' => $this->allowed,
        ];
    }
}
