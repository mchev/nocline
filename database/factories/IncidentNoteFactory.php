<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Incidents\Models\IncidentNote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IncidentNote>
 */
class IncidentNoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'incident_id' => Incident::factory(),
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
