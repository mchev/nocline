<?php

namespace App\Modules\Wallboard\Support;

use Illuminate\Validation\Rule;

/**
 * Per-wallboard display settings (what to show, density, focus mode, sound on new incident).
 */
final class WallboardOptions
{
    public const DENSITIES = ['auto', 'compact'];

    /** @var array{show_sites: bool, show_servers: bool, focus_problems: bool, density: string, sound: bool} */
    public const DEFAULTS = [
        'show_sites' => true,
        'show_servers' => true,
        'focus_problems' => false,
        'density' => 'auto',
        'sound' => false,
    ];

    /**
     * @param  array<string, mixed>|null  $stored
     * @return array{show_sites: bool, show_servers: bool, focus_problems: bool, density: string, sound: bool}
     */
    public static function resolve(?array $stored): array
    {
        $options = self::DEFAULTS;

        foreach (['show_sites', 'show_servers', 'focus_problems', 'sound'] as $key) {
            if (array_key_exists($key, $stored ?? [])) {
                $options[$key] = (bool) $stored[$key];
            }
        }

        if (in_array($stored['density'] ?? null, self::DENSITIES, true)) {
            $options['density'] = $stored['density'];
        }

        return $options;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'options' => ['sometimes', 'array'],
            'options.show_sites' => ['sometimes', 'boolean'],
            'options.show_servers' => ['sometimes', 'boolean'],
            'options.focus_problems' => ['sometimes', 'boolean'],
            'options.sound' => ['sometimes', 'boolean'],
            'options.density' => ['sometimes', Rule::in(self::DENSITIES)],
        ];
    }
}
