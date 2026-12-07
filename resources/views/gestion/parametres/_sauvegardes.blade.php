{{-- Réglages déplacés depuis Paramètres le 07/12/2026 : affichés sur l'écran qu'ils concernent. Attend $parametres. --}}
<form method="POST" action="{{ route('gestion.parametres.update', ['section' => 'sauvegardes']) }}">
    @csrf
    @method('PUT')

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent"><i class="bi bi-archive"></i> Sauvegardes automatiques</div>
        <div class="card-body">
            <div class="row g-3">
                @php
                    $frequences = [
                        'quotidienne' => 'Quotidienne',
                        'hebdomadaire' => 'Hebdomadaire (chaque lundi)',
                        'mensuelle' => 'Mensuelle (le 1er du mois)',
                        'annuelle' => 'Annuelle (le 1er janvier)',
                    ];
                    $frequenceBase = old('frequence_sauvegarde_auto', $parametres->frequence_sauvegarde_auto);
                    $frequenceDocuments = old('frequence_sauvegarde_documents', $parametres->frequenceSauvegardeDocumentsEffective());
                @endphp
                <div class="col-md-6">
                    <label class="form-label"><i class="bi bi-database"></i> Base de données <span class="text-danger">*</span></label>
                    <select name="frequence_sauvegarde_auto" class="form-select" required>
                        @foreach ($frequences as $valeur => $libelle)
                            <option value="{{ $valeur }}" @selected($frequenceBase === $valeur)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Légère et rapide : quotidienne conseillée (vers 1 h du matin).</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label"><i class="bi bi-folder2-open"></i> Documents <span class="text-danger">*</span></label>
                    <select name="frequence_sauvegarde_documents" class="form-select" required>
                        @foreach ($frequences as $valeur => $libelle)
                            <option value="{{ $valeur }}" @selected($frequenceDocuments === $valeur)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Plus lourde : hebdomadaire conseillée (vers 2 h du matin).</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Nombre de sauvegardes à conserver, par type <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="number" name="retention_sauvegardes_nombre" class="form-control" min="1"
                               value="{{ old('retention_sauvegardes_nombre', $parametres->retention_sauvegardes_nombre) }}" required>
                        <span class="input-group-text">par type</span>
                    </div>
                    <div class="form-text">Les plus anciennes sont supprimées automatiquement, sauf les verrouillées et les importées.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Rappel « copie hors serveur » après <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="number" name="rappel_copie_externe_jours" class="form-control" min="0" max="365"
                               value="{{ old('rappel_copie_externe_jours', $parametres->rappelCopieExterneJoursEffectif()) }}" required>
                        <span class="input-group-text">jours</span>
                    </div>
                    <div class="form-text">Rappelle de télécharger une sauvegarde si aucune ne l'a été depuis ce délai. 0 = pas de rappel.</div>
                </div>
                <div class="col-12">
                    <a class="small" data-bs-toggle="collapse" href="#optionMysqldump">Option avancée : utiliser mysqldump</a>
                    <div class="collapse {{ old('mysqldump_chemin', $parametres->mysqldump_chemin) ? 'show' : '' }} mt-2" id="optionMysqldump">
                        <input type="text" name="mysqldump_chemin" class="form-control" maxlength="255"
                               value="{{ old('mysqldump_chemin', $parametres->mysqldump_chemin) }}"
                               placeholder="ex. C:\laragon\bin\mysql\mysql-8.x\bin\mysqldump.exe">
                        <div class="form-text">Laissez vide (recommandé) : la plateforme exporte elle-même la base, sans programme externe. Si renseigné, mysqldump est essayé d'abord, avec repli automatique sur l'export intégré en cas d'échec.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <button type="submit" class="btn btn-primary">Enregistrer</button>
</form>
