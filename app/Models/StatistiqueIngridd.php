<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Document INGRIDD" (demande explicite du client, "un menu pour Document
 * INGRIDD") — une case (voir le docblock de la migration
 * 2026_10_29_000004_create_statistiques_ingridd_table.php) pour le fichier
 * de statistiques INGRIDD d'UNE année académique. Pas de SoftDeletes, MÊME
 * PRINCIPE que App\Models\EnseignantFichier/PvSoutenanceFichier : la case
 * elle-même n'est jamais supprimée, seul le document qu'elle pointe peut
 * être remplacé/retiré.
 */
class StatistiqueIngridd extends Model
{
    protected $table = 'statistiques_ingridd';

    protected $fillable = [
        'annee_academique_id',
        'document_id',
        'created_by',
    ];

    public function anneeAcademique(): BelongsTo
    {
        return $this->belongsTo(AnneeAcademique::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function estRemplie(): bool
    {
        return $this->document_id !== null;
    }

    /**
     * Crée la case manquante pour chaque année académique active qui n'en a
     * pas encore — demande explicite du client (une case par année,
     * toujours disponible) : appelée depuis App\Models\AnneeAcademique::booted()
     * pour une NOUVELLE année (une seule ligne à créer) ET depuis
     * App\Http\Controllers\StatistiqueIngriddController::index() en filet de
     * sécurité (ex. une année créée avant l'introduction de ce volet).
     */
    public static function synchroniserPourAnnee(AnneeAcademique $anneeAcademique): void
    {
        self::query()->firstOrCreate(['annee_academique_id' => $anneeAcademique->id]);
    }
}
