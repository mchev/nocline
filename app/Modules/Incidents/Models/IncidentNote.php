<?php

namespace App\Modules\Incidents\Models;

use App\Models\User;
use Carbon\CarbonInterface;
use Database\Factories\IncidentNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Operator note on an incident timeline (what was tried, root cause, follow-up).
 *
 * @property int $id
 * @property int $incident_id
 * @property int|null $user_id
 * @property string $body
 * @property CarbonInterface $created_at
 */
#[Fillable(['incident_id', 'user_id', 'body'])]
#[UseFactory(IncidentNoteFactory::class)]
class IncidentNote extends Model
{
    /** @use HasFactory<IncidentNoteFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Incident, $this>
     */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
