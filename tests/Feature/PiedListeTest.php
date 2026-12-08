<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pied des tableaux de listes (07/12/2026) : total, lignes par page au choix. */
class PiedListeTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_total_et_le_choix_par_page_saffichent(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->count(10)->create();

        $this->actingAs($admin)->get(route('gestion.utilisateurs.index'))
            ->assertOk()
            ->assertSee('1–8 sur', false)
            ->assertSee('par page');

        $this->actingAs($admin)->get(route('gestion.utilisateurs.index', ['par_page' => 25]))
            ->assertOk()
            ->assertViewHas('utilisateurs', fn ($u) => $u->perPage() === 25)
            ->assertSee('1–11 sur', false);
    }

    public function test_une_valeur_par_page_hors_liste_est_ignoree(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('gestion.utilisateurs.index', ['par_page' => 100000]))
            ->assertOk()
            ->assertViewHas('utilisateurs', fn ($u) => $u->perPage() === 8);
    }
}
