<?php

namespace App\Modules\Incidents\Models;

use App\Models\User;
use App\Modules\Checks\Models\Check;
use App\Modules\Incidents\Enums\IncidentResolution;
use App\Modules\Incidents\Policies\IncidentPolicy;
use Carbon\CarbonInterface;
use Database\Factories\IncidentFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $check_id
 * @property string $title
 * @property CarbonInterface $started_at
 * @property CarbonInterface|null $acknowledged_at
 * @property int|null $acknowledged_by
 * @property CarbonInterface|null $resolved_at
 * @property int|null $resolved_by
 * @property IncidentResolution|null $resolution
 * @property int|null $caused_by_incident_id
 * @property string|null $last_error
 */
#[UseFactory(IncidentFactory::class)]
#[UsePolicy(IncidentPolicy::class)]
class Incident extends Model
{
    /** @use HasFactory<IncidentFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
            'resolution' => IncidentResolution::class,
        ];
    }

    /**
     * @param  Builder<Incident>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    public function isOpen(): bool
    {
        return $this->resolved_at === null;
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged_at !== null;
    }

    /**
     * @return BelongsTo<Check, $this>
     */
    public function check(): BelongsTo
    {
        return $this->belongsTo(Check::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * Root-cause incident when this one was opened while a check it depends on was already down.
     *
     * @return BelongsTo<Incident, $this>
     */
    public function causedBy(): BelongsTo
    {
        return $this->belongsTo(Incident::class, 'caused_by_incident_id');
    }

    /**
     * @return HasMany<Incident, $this>
     */
    public function consequences(): HasMany
    {
        return $this->hasMany(Incident::class, 'caused_by_incident_id');
    }

    /**
     * @return HasMany<IncidentNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(IncidentNote::class)->oldest();
    }
}
