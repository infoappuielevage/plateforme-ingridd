<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un type de document divers — voir le docblock de la migration
 * 2026_10_31_000008_create_types_autres_documents_table.php pour le
 * contexte complet. MIROIR volontaire de App\Models\TypeFicheRenseignement,
 * à l'exception du champ `code` (absent ici, voir le docblock de la
 * migration des types pour la raison).
 */
class TypeAutreDocument extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'types_autres_documents';

    protected $fillable = [
        'libelle',
        'lie_a_filiere',
        'ordre',
        'actif',
    ];

    protected function casts(): array
    {
        return [
            'lie_a_filiere' => 'boolean',
            'ordre' => 'integer',
            'actif' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    public function autresDocuments(): HasMany
    {
        return $this->hasMany(AutreDocument::class);
    }

    /**
     * Crée les cases manquantes pour ce type — appelée après création,
     * modification (réactivation) ou restauration (voir
     * App\Http\Controllers\TypeAutreDocumentController), même principe que
     * App\Models\TypeFicheRenseignement::synchroniserCasesRetroactives().
     *
     * Deux branches selon `lie_a_filiere` (voir le docblock de la migration
     * de cette table) : une case PAR FILIÈRE ACTIVE, ou UNE SEULE case
     * générique (`filiere_id = null`).
     */
    public function synchroniserCasesRetroactives(): void
    {
        if (! $this->actif) {
            return;
        }

        if (! $this->lie_a_filiere) {
            if (AutreDocument::query()->where('type_autre_document_id', $this->id)->whereNull('filiere_id')->exists()) {
                return;
            }

            AutreDocument::create([
                'type_autre_document_id' => $this->id,
                'filiere_id' => null,
                'document_id' => null,
            ]);

            return;
        }

        Filiere::query()->where('actif', true)->each(function (Filiere $filiere) {
            if (AutreDocument::query()
                ->where('type_autre_document_id', $this->id)
                ->where('filiere_id', $filiere->id)
                ->exists()) {
                return;
            }

            AutreDocument::create([
                'type_autre_document_id' => $this->id,
                'filiere_id' => $filiere->id,
                'document_id' => null,
            ]);
        });
    }

    /**
     * Pendant de synchroniserCasesRetroactives() pour une NOUVELLE filière
     * sur tous les types déjà existants — appelée depuis
     * App\Models\Filiere::booted() (même principe que
     * App\Models\TypeFicheRenseignement::synchroniserPourFiliere()).
     */
    public static function synchroniserPourFiliere(Filiere $filiere): void
    {
        self::query()->where('actif', true)->where('lie_a_filiere', true)->each(function (self $type) use ($filiere) {
            if (AutreDocument::query()
                ->where('type_autre_document_id', $type->id)
                ->where('filiere_id', $filiere->id)
                ->exists()) {
                return;
            }

            AutreDocument::create([
                'type_autre_document_id' => $type->id,
                'filiere_id' => $filiere->id,
                'document_id' => null,
            ]);
        });
    }
}
