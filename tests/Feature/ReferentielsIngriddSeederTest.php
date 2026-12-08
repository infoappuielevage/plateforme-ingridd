<?php

namespace Tests\Feature;

use App\Models\Filiere;
use App\Models\Parametre;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ReferentielsIngriddSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Données de référence réelles d'INGRIDD (08/12/2026). */
class ReferentielsIngriddSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_base_neuve_recoit_la_configuration_reelle(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(8, Filiere::query()->count());
        $this->assertTrue(Filiere::query()->where('code', 'ACHAT-LOG')->exists());
        $this->assertTrue(Role::query()->where('slug', 'secretariat')->first()->permissions['etudiants']['create']);
        $this->assertFalse(Role::query()->where('slug', 'comptabilite')->first()->permissions['sessions_deliberation']['create']);
        $this->assertSame('GestionINGRIDD', Parametre::query()->first()->nom_application);

        // Les deux comptes administrateurs d'INGRIDD, jamais avec « password » ;
        // plus de compte générique admin@ingridd.local.
        foreach (['ouiyasirene@gmail.com', 'ingridd.info@gmail.com'] as $email) {
            $admin = User::query()->where('email', $email)->firstOrFail();
            $this->assertSame(User::ROLE_ADMIN, $admin->role);
            $this->assertFalse(Hash::check('password', $admin->password));
        }
        $this->assertFalse(User::query()->where('email', 'admin@ingridd.local')->exists());
    }

    public function test_rejouer_ne_modifie_rien_de_ce_qui_existe(): void
    {
        $this->seed(DatabaseSeeder::class);
        Filiere::query()->where('code', 'CE')->update(['libelle' => 'Communication (renommée)']);
        Role::query()->where('slug', 'secretariat')->first()->update(['permissions' => ['documents' => ['view' => true]]]);
        $admin = User::query()->where('email', 'ouiyasirene@gmail.com')->first();
        $admin->forceFill(['password' => Hash::make('MonSecret2026!')])->save();

        $this->seed(DatabaseSeeder::class);
        $this->seed(ReferentielsIngriddSeeder::class);

        $this->assertSame('Communication (renommée)', Filiere::query()->where('code', 'CE')->value('libelle'));
        $this->assertSame(['documents' => ['view' => true]], Role::query()->where('slug', 'secretariat')->first()->permissions);
        $this->assertTrue(Hash::check('MonSecret2026!', $admin->fresh()->password));
        $this->assertSame(2, User::query()->where('role', User::ROLE_ADMIN)->count());
        $this->assertSame(8, Filiere::query()->count());
    }
}
