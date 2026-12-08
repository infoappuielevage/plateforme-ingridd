<?php

namespace App\Console\Commands;

use App\Support\Etudiants\Rattachement;
use Illuminate\Console\Command;

/**
 * Rattache en une fois tous les PV de soutenance et attestations « libres »
 * aux dossiers étudiants quand la correspondance est certaine (voir
 * App\Support\Etudiants\Rattachement) — utile après un import.
 */
class RattacherEtudiants extends Command
{
    protected $signature = 'ingridd:rattacher-etudiants';

    protected $description = 'Rattache les PV de soutenance et attestations aux dossiers étudiants (correspondances certaines uniquement)';

    public function handle(): int
    {
        $resultat = Rattachement::tout();

        $this->info($resultat['pv'].' PV et '.$resultat['attestations'].' attestation(s) rattaché(s).');

        if ($resultat['ambigus'] > 0) {
            $this->warn($resultat['ambigus'].' cas ambigus (homonymes) laissés à rattacher à la main depuis la fiche de l\'étudiant.');
        }

        return self::SUCCESS;
    }
}
