<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Validation d'un fichier déposé — remplace l'ancienne règle Laravel
 * `mimetypes:` (07/12/2026, erreurs constatées en production sur les écrans
 * États financiers et Gestion des dépenses : des fichiers Excel valides
 * étaient refusés avec la liste brute des types MIME pour tout message).
 *
 * Cause : `mimetypes:` se fie UNIQUEMENT au type détecté par le serveur
 * (extension PHP fileinfo + base "magic" du système). Selon l'hébergement et
 * le logiciel qui a produit le fichier, un .xlsx/.xls parfaitement valide
 * peut y être reconnu comme application/octet-stream, application/zip,
 * application/vnd.ms-office, application/CDFV2... et donc refusé.
 *
 * Contrôle en deux temps :
 *  1. L'EXTENSION doit faire partie de la liste autorisée (toujours).
 *  2. Le CONTENU doit correspondre : soit le type détecté par le serveur est
 *     dans la liste officielle (cas normal, inchangé), soit — si la détection
 *     du serveur se trompe — la SIGNATURE binaire du fichier correspond à
 *     son extension (ex. un .xlsx commence par "PK", un .xls par l'en-tête
 *     OLE D0 CF 11 E0, un PDF contient "%PDF"...). Un fichier renommé (ex.
 *     un .exe rebaptisé .xlsx) reste donc refusé.
 */
class FichierAutorise implements ValidationRule
{
    /** Formats bâtis sur une archive ZIP (Office récent, LibreOffice, ZIP). */
    protected const FAMILLE_ZIP = ['docx', 'xlsx', 'xlsm', 'pptx', 'odt', 'ods', 'odp', 'zip'];

    /** Formats Office anciens (conteneur OLE / "Compound File"). */
    protected const FAMILLE_OLE = ['doc', 'xls', 'ppt'];

    /** Formats texte. */
    protected const FAMILLE_TEXTE = ['txt', 'csv'];

    /**
     * @param  array<int, string>  $extensions  extensions acceptées (sans le point)
     * @param  array<int, string>  $mimes  types MIME "officiels" acceptés tels quels
     */
    public function __construct(
        protected array $extensions,
        protected array $mimes = [],
    ) {
        $this->extensions = array_values(array_unique(array_map('strtolower', $extensions)));
    }

    /**
     * Raccourci pour les imports (ex. ['xlsx', 'xls', 'xlsm', 'ods']).
     *
     * @param  array<int, string>  $extensions
     */
    public static function pourExtensions(array $extensions): self
    {
        return new self($extensions, \App\Support\TypesFichiers::mimesPourExtensions($extensions));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return; // déjà signalé par les règles `required`/`file`
        }

        $nom = $value->getClientOriginalName();
        $extension = strtolower((string) $value->getClientOriginalExtension());
        $formats = $this->libelleFormats();

        if ($extension === '' || ! in_array($extension, $this->extensions, true)) {
            $fail("Le fichier « {$nom} » n'est pas dans un format accepté. Formats acceptés : {$formats}.");

            return;
        }

        $mimeDetecte = strtolower((string) $value->getMimeType());

        if (in_array($mimeDetecte, array_map('strtolower', $this->mimes), true)) {
            return;
        }

        if (! $this->signatureCorrespond($value->getRealPath(), $extension)) {
            $fail("Le fichier « {$nom} » semble endommagé, ou son contenu ne correspond pas à son extension (.{$extension}). Ouvrez-le puis réenregistrez-le au format .{$extension} avant de le déposer à nouveau.");
        }
    }

    /** Liste lisible des formats acceptés, ex. "PDF, DOCX, XLSX". */
    public function libelleFormats(): string
    {
        return implode(', ', array_map('strtoupper', $this->extensions));
    }

    protected function signatureCorrespond(string|false $chemin, string $extension): bool
    {
        if (! $chemin || ! is_readable($chemin)) {
            return false;
        }

        $debut = (string) file_get_contents($chemin, false, null, 0, 8192);

        if ($debut === '') {
            return false;
        }

        if (in_array($extension, self::FAMILLE_ZIP, true)) {
            return $this->estZip($debut);
        }

        if (in_array($extension, self::FAMILLE_OLE, true)) {
            // Un .xls peut aussi être un tableau HTML/texte exporté par un
            // logiciel tiers (relevés bancaires ou Mobile Money, par exemple) :
            // accepté s'il s'agit bien de texte sans code exécutable.
            return str_starts_with($debut, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")
                || ($extension === 'xls' && $this->estTexteSain($debut));
        }

        if (in_array($extension, self::FAMILLE_TEXTE, true)) {
            return $this->estTexteSain($debut);
        }

        return match ($extension) {
            'pdf' => str_contains(substr($debut, 0, 1024), '%PDF'),
            'png' => str_starts_with($debut, "\x89PNG\r\n\x1A\n"),
            'jpg', 'jpeg' => str_starts_with($debut, "\xFF\xD8\xFF"),
            'webp' => str_starts_with($debut, 'RIFF') && substr($debut, 8, 4) === 'WEBP',
            default => false,
        };
    }

    protected function estZip(string $debut): bool
    {
        return str_starts_with($debut, "PK\x03\x04")
            || str_starts_with($debut, "PK\x05\x06")
            || str_starts_with($debut, "PK\x07\x08");
    }

    /** Texte (UTF-8, Windows-1252 ou UTF-16 avec BOM) sans code PHP. */
    protected function estTexteSain(string $debut): bool
    {
        if (stripos($debut, '<?php') !== false || stripos($debut, '<?=') !== false) {
            return false;
        }

        // "Texte Unicode" d'Excel : UTF-16 avec BOM, donc des octets nuls normaux.
        if (str_starts_with($debut, "\xFF\xFE") || str_starts_with($debut, "\xFE\xFF")) {
            return true;
        }

        return ! str_contains($debut, "\0");
    }
}
