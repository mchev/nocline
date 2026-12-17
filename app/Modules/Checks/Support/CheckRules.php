<?php

namespace App\Modules\Checks\Support;

use App\Modules\Checks\Enums\CheckCategory;
use App\Modules\Checks\Enums\CheckExecution;
use App\Modules\Checks\Enums\CheckType;
use Illuminate\Validation\Rule;

/**
 * Validation rules for a check payload, shared by the web form and the REST API.
 */
final class CheckRules
{
    /** Longest expected ping period of a heartbeat check (30 days); other checks stop at one day. */
    public const HEARTBEAT_MAX_INTERVAL_SEC = 2592000;

    /**
     * Partial update of the options JSON: keys sent empty are removed, keys not sent are kept.
     *
     * @param  array<string, mixed>|null  $current
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    public static function mergeConfig(?array $current, array $incoming): array
    {
        $merged = $current ?? [];

        foreach ($incoming as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                unset($merged[$key]);
            } else {
                $merged[$key] = $value;
            }
        }

        return $merged;
    }

    /**
     * Secrets are never sent back to the browser: a blank field keeps the stored value, `clear` wipes them.
     *
     * @param  array<string, mixed>|null  $current
     * @param  array<string, mixed>  $incoming
     * @return array<string, string>|null
     */
    public static function mergeCredentials(?array $current, array $incoming): ?array
    {
        if ((bool) ($incoming['clear'] ?? false)) {
            return null;
        }

        $merged = $current ?? [];

        $filled = fn (string $key): bool => is_string($incoming[$key] ?? null) && $incoming[$key] !== '';

        if ($filled('bearer_token')) {
            $merged = ['bearer_token' => $incoming['bearer_token']];
        } elseif ($filled('username')) {
            unset($merged['bearer_token']);
            $merged['username'] = $incoming['username'];

            if ($filled('password')) {
                $merged['password'] = $incoming['password'];
            }
        }

        return $merged === [] ? null : $merged;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function make(mixed $type = null, ?CheckType $currentType = null): array
    {
        $isHeartbeat = $type === CheckType::Heartbeat->value;

        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(CheckType::selectable($currentType))],
            'target' => ['required_unless:type,agent,heartbeat', 'nullable', 'string', 'max:500'],
            'group_id' => ['nullable', 'integer', 'exists:groups,id'],
            'host_id' => ['nullable', 'integer', 'exists:hosts,id', 'required_if:type,agent'],
            'depends_on_check_id' => ['nullable', 'integer', 'exists:checks,id'],
            'interval_sec' => ['integer', 'min:30', 'max:'.($isHeartbeat ? self::HEARTBEAT_MAX_INTERVAL_SEC : 86400)],
            'timeout_sec' => ['integer', 'min:1', 'max:60'],
            'failure_threshold' => ['integer', 'min:1', 'max:10'],
            'config' => ['nullable', 'array'],
            'config.keyword' => ['nullable', 'string', 'max:255'],
            'config.expected_status' => ['nullable', 'integer', 'between:100,599'],
            'config.latency_alert_ms' => ['nullable', 'integer', 'min:100', 'max:120000'],
            'config.latency_sustain' => ['nullable', 'integer', 'min:1', 'max:20'],
            'config.grace_sec' => ['nullable', 'integer', 'between:0,'.self::HEARTBEAT_MAX_INTERVAL_SEC],
            'config.method' => ['nullable', Rule::in(HttpCheckOptions::METHODS)],
            'config.headers' => ['nullable', 'array', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                foreach (array_keys((array) $value) as $name) {
                    if (! is_string($name) || ! preg_match('/^[A-Za-z0-9!#$%&\'*+.^_`|~-]{1,100}$/', $name)) {
                        $fail(__('Header names may only contain letters, digits and dashes.'));

                        return;
                    }
                }
            }],
            'config.headers.*' => ['nullable', 'string', 'max:2000'],
            'config.body' => ['nullable', 'string', 'max:10000'],
            'config.follow_redirects' => ['nullable', 'boolean'],
            'config.verify_tls' => ['nullable', 'boolean'],
            'config.keyword_mode' => ['nullable', 'in:present,absent'],
            'config.json_path' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-]+(\.[A-Za-z0-9_\-]+)*$/'],
            'config.json_expected' => ['nullable', 'string', 'max:255'],
            'credentials' => ['nullable', 'array'],
            'credentials.username' => ['nullable', 'string', 'max:255'],
            'credentials.password' => ['nullable', 'string', 'max:255'],
            'credentials.bearer_token' => ['nullable', 'string', 'max:4000'],
            'credentials.clear' => ['nullable', 'boolean'],
            'category' => ['sometimes', Rule::enum(CheckCategory::class)],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:50'],
            'enabled' => ['boolean'],
            'execution' => [Rule::enum(CheckExecution::class)],
            'quorum' => ['in:any,majority,all'],
        ];
    }
}
