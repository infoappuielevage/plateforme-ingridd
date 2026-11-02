<?php

namespace Database\Factories;

use App\Models\NoteInformation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<NoteInformation> */
class NoteInformationFactory extends Factory
{
    protected $model = NoteInformation::class;

    public function definition(): array
    {
        $dateNote = fake()->dateTimeBetween('-1 year', 'now');

        return [
            'annee' => (int) $dateNote->format('Y'),
            'numero_ordre' => (string) fake()->unique()->numberBetween(1, 100000),
            'date_note' => $dateNote->format('Y-m-d'),
            'destinataire_service' => fake()->randomElement(['Tout le personnel', 'Enseignants', 'Secrétariat', 'Direction générale']),
            'objet' => fake()->sentence(8),
            'observation' => fake()->optional()->sentence(),
            'created_by' => null,
        ];
    }
}
