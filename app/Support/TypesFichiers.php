<?php

namespace App\Support;

use App\Models\Parametre;
use App\Rules\FichierAutorise;

/**
 * Catalogue des familles de formats de fichiers acceptées pour un document —
 * voir Administration > Paramètres (section "Types de fichiers acceptés") et
 * App\Http\Controllers\ParametresController.
 *
 * DOCBLOCK CORRIGÉ ICI : renvoyait vers App\Filament\Resources\
 * DocumentResource::form() — Filament a depuis été entièrement retiré du
 * projet. Utilisé aujourd'hui par mimesPour() ci-dessous pour construire la
 * règle de validation `mimetypes:` des formulaires d'upload classiques (voir
 * par ex. App\Http\Controllers\DocumentController), pas par un composant
 * Filament.
 *
 * Volontairement une liste blanche FERMÉE de familles pré-approuvées plutôt
 * qu'une saisie libre de types MIME : l'admin peut activer/désactiver des
 * familles depuis l'interface sans toucher au code, mais ajouter une famille
 * entièrement nouvelle (ex. audio/vidéo) reste un changement de code — sur
 * un outil d'archivage, accepter n'importe quel type sur simple déclaration
 * texte affaiblirait la protection qu'une liste blanche est censée apporter.
 */
class TypesFichiers
{
    /*
     * `extensions` (ajout du 07/12/2026) : la validation passe désormais par
     * App\Rules\FichierAutorise, qui contrôle l'EXTENSION du fichier puis,
     * si le type MIME détecté par le serveur n'est pas dans `mimes`, la
     * SIGNATURE réelle du contenu. Cause du bug corrigé : sur l'hébergement
     * (Bluehost), la détection MIME du serveur ne reconnaissait pas certains
     * fichiers Excel parfaitement valides (renvoyés comme
     * application/octet-stream, application/vnd.ms-office, CDFV2...), et
     * l'ancienne règle `mimetypes:` les refusait avec un message illisible.
     */
    public const CATEGORIES = [
        'documents' => [
            'label' => 'Documents (PDF, Word, LibreOffice)',
            'extensions' => ['pdf', 'doc', 'docx', 'odt'],
            'mimes' => [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.oasis.opendocument.text',
            ],
        ],
        'tableurs' => [
            'label' => 'Tableurs (Excel, LibreOffice)',
            'extensions' => ['xls', 'xlsx', 'xlsm', 'ods'],
            'mimes' => [
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-excel.sheet.macroEnabled.12',
                'application/vnd.oasis.opendocument.spreadsheet',
            ],
        ],
        'presentations' => [
            'label' => 'Présentations (PowerPoint, LibreOffice)',
            'extensions' => ['ppt', 'pptx', 'odp'],
            'mimes' => [
                'application/vnd.ms-powerpoint',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'application/vnd.oasis.opendocument.presentation',
            ],
        ],
        'texte' => [
            'label' => 'Texte brut / CSV',
            'extensions' => ['txt', 'csv'],
            'mimes' => [
                'text/plain',
                'text/csv',
                'application/csv',
                'text/x-csv',
            ],
        ],
        'images' => [
            'label' => 'Images (PNG, JPEG, WebP)',
            'extensions' => ['png', 'jpg', 'jpeg', 'webp'],
            'mimes' => [
                'image/png',
                'image/jpeg',
                'image/webp',
            ],
        ],
        'archives' => [
            'label' => 'Archives ZIP',
            'extensions' => ['zip'],
            'mimes' => [
                'application/zip',
            ],
        ],
    ];

    /** @return array<int, string> */
    public static function toutesLesCles(): array
    {
        return array_keys(self::CATEGORIES);
    }

    /** @return array<string, string> pour la case à cocher du formulaire Paramètres (clé => libellé) */
    public static function optionsPourFormulaire(): array
    {
        return collect(self::CATEGORIES)->map(fn (array $categorie) => $categorie['label'])->all();
    }

    /**
     * @param  array<int, string>|null  $categories  clés de self::CATEGORIES ; null ou vide = toutes (comportement par défaut)
     * @return array<int, string> types MIME à passer à la règle de validation Laravel `mimetypes:...`
     */
    public static function mimesPour(?array $categories): array
    {
        $categories = ! empty($categories) ? $categories : self::toutesLesCles();

        return collect(self::CATEGORIES)
            ->only($categories)
            ->flatMap(fn (array $categorie) => $categorie['mimes'])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>|null  $categories  clés de self::CATEGORIES ; null ou vide = toutes
     * @return array<int, string> extensions acceptées (minuscules, sans le point)
     */
    public static function extensionsPour(?array $categories): array
    {
        $categories = ! empty($categories) ? $categories : self::toutesLesCles();

        return collect(self::CATEGORIES)
            ->only($categories)
            ->flatMap(fn (array $categorie) => $categorie['extensions'])
            ->values()
            ->all();
    }

    /**
     * Types MIME "officiels" correspondant à une liste d'extensions — utilisé
     * pour les imports Excel, qui n'acceptent qu'une poignée d'extensions
     * précises plutôt qu'une famille entière.
     *
     * @param  array<int, string>  $extensions
     * @return array<int, string>
     */
    public static function mimesPourExtensions(array $extensions): array
    {
        $extensions = array_map('strtolower', $extensions);

        return collect(self::CATEGORIES)
            ->filter(fn (array $categorie) => array_intersect($categorie['extensions'], $extensions) !== [])
            ->flatMap(fn (array $categorie) => $categorie['mimes'])
            ->values()
            ->all();
    }

    /**
     * Règle de validation à poser sur le champ `fichier` d'un dépôt de
     * document — remplace l'ancienne règle `mimetypes:` (voir le commentaire
     * au-dessus de self::CATEGORIES pour la raison).
     *
     * @param  array<int, string>|null  $categories  null = réglage de Administration > Paramètres
     */
    public static function regle(?array $categories = null): FichierAutorise
    {
        $categories ??= Parametre::actuel()->typesFichiersAutorisesEffectifs();

        return new FichierAutorise(self::extensionsPour($categories), self::mimesPour($categories));
    }
}
