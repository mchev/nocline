<?php

namespace App\Modules\Hosts\Models;

use App\Modules\Checks\Enums\CheckType;
use App\Modules\Checks\Models\Check;
use App\Modules\Groups\Models\Group;
use App\Modules\Hosts\Concerns\HasAgentToken;
use App\Modules\Hosts\Policies\HostPolicy;
use Carbon\CarbonInterface;
use Database\Factories\HostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int|null $group_id
 * @property string $name
 * @property array<int, string>|null $tags
 * @property string|null $enrollment_token_hash
 * @property CarbonInterface|null $enrollment_expires_at
 * @property string|null $api_token_hash
 * @property CarbonInterface|null $enrolled_at
 * @property CarbonInterface|null $last_seen_at
 * @property CarbonInterface|null $archived_at
 * @property string|null $agent_version
 * @property string|null $os
 * @property string|null $color
 * @property array<string, mixed>|null $agent_meta
 * @property CarbonInterface|null $agent_meta_at
 * @property array<string, mixed>|null $health
 * @property CarbonInterface|null $health_at
 * @property bool $agent_auto_update
 * @property array<string, mixed>|null $metric_alerts
 */
#[Fillable(['group_id', 'name', 'tags', 'color', 'agent_auto_update', 'metric_alerts'])]
#[Hidden(['enrollment_token_hash', 'api_token_hash'])]
#[UseFactory(HostFactory::class)]
#[UsePolicy(HostPolicy::class)]
class Host extends Model
{
    /** @use HasFactory<HostFactory> */
    use HasAgentToken, HasFactory;

    public const ENROLLMENT_PREFIX = 'phe_';

    public const API_PREFIX = 'pha_';

    /** Minutes without a push before a host is considered offline. */
    public const OFFLINE_AFTER_MINUTES = 3;

    /** Check types that only exist to monitor this host; removed with it. */
    public const INTERNAL_CHECK_TYPES = [CheckType::Agent, CheckType::HostResources, CheckType::Service, CheckType::Container];

    protected static function booted(): void
    {
        static::deleting(function (Host $host): void {
            Check::query()
                ->where('host_id', $host->id)
                ->whereIn('type', self::INTERNAL_CHECK_TYPES)
                ->get()
                ->each
                ->delete();
        });
    }

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'agent_meta' => 'array',
            'enrollment_expires_at' => 'datetime',
            'enrolled_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'archived_at' => 'datetime',
            'agent_meta_at' => 'datetime',
            'health' => 'array',
            'health_at' => 'datetime',
            'agent_auto_update' => 'boolean',
            'metric_alerts' => 'array',
        ];
    }

    /**
     * @return HasOne<Check, $this>
     */
    public function resourcesCheck(): HasOne
    {
        return $this->hasOne(Check::class)->where('type', CheckType::HostResources);
    }

    /**
     * Services and containers reported by the agent (one check each).
     *
     * @return HasMany<Check, $this>
     */
    public function workloadChecks(): HasMany
    {
        return $this->hasMany(Check::class)->whereIn('type', [CheckType::Service, CheckType::Container]);
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * Servers still monitored (archived ones keep their history but are hidden and silent).
     *
     * @param  Builder<Host>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null
            && $this->last_seen_at->gt(now()->subMinutes(self::OFFLINE_AFTER_MINUTES));
    }

    /**
     * @return HasOne<Check, $this>
     */
    public function agentCheck(): HasOne
    {
        return $this->hasOne(Check::class)->where('type', CheckType::Agent);
    }

    /**
     * Monitors explicitly linked to this server (sites, ports, etc.), excluding the agent presence check.
     *
     * @return HasMany<Check, $this>
     */
    public function linkedChecks(): HasMany
    {
        return $this->hasMany(Check::class)->whereNotIn('type', self::INTERNAL_CHECK_TYPES);
    }
}
