<?php

namespace App\Modules\Alertes\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $incident_id
 * @property int $channel_id
 * @property string $kind
 * @property string $dedupe_key
 * @property string $status
 * @property string|null $error
 * @property CarbonInterface|null $sent_at
 * @property CarbonInterface $created_at
 */
class AlertDelivery extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<NotificationChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(NotificationChannel::class, 'channel_id');
    }
}
