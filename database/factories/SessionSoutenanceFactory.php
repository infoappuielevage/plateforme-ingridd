<?php

namespace Database\Factories;

use App\Models\SessionSoutenance;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SessionSoutenance> */
class SessionSoutenanceFactory extends Factory
{
    protected $model = SessionSoutenance::class;

    public function definition(): array
    {
        $debut = fake()->dateTimeBetween('-1 year', '+1 year');

        return [
            'type' => fake()->randomElement(array_keys(SessionSoutenance::TYPES)),
            'date_debut' => $debut,
            'date_fin' => (clone $debut)->modify('+5 days'),
            'programme_document_id' => null,
            'liste_attestations_document_id' => null,
        ];
    }
}
