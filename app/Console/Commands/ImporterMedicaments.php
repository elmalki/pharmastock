<?php

namespace App\Console\Commands;

use App\Models\MedicamentReference;
use Illuminate\Console\Command;

/** Charge le référentiel des médicaments (CSV « ; » de database/data). Relançable sans doublon. */
class ImporterMedicaments extends Command
{
    protected $signature = 'pharmastock:importer-medicaments {fichier? : chemin du CSV} {--si-vide : ne rien faire si le référentiel est déjà chargé}';

    protected $description = 'Importe ou met à jour le référentiel public des médicaments';

    public function handle(): int
    {
        // Déjà chargé : on ne relance que si la base de remboursement (prix_br) manque encore.
        if ($this->option('si-vide') && MedicamentReference::whereNotNull('prix_br')->exists()) {
            $this->line('Référentiel déjà chargé ('.MedicamentReference::count().' médicaments).');

            return self::SUCCESS;
        }

        $fichier = $this->argument('fichier') ?: database_path('data/medicaments-cnops-2014.csv');
        if (! is_readable($fichier)) {
            $this->error("Fichier introuvable : {$fichier}");

            return self::FAILURE;
        }

        $f = fopen($fichier, 'r');
        $entetes = fgetcsv($f, null, ';');
        $lot = [];
        $nb = 0;
        $maintenant = now();
        while (($ligne = fgetcsv($f, null, ';')) !== false) {
            $l = array_combine($entetes, $ligne);
            $dosage = trim($l['dosage'].' '.$l['unite_dosage']);
            $lot[] = [
                'code_ean' => $l['code_ean'] ?: null,
                'nom' => mb_substr($l['nom'], 0, 255),
                'dci' => $l['dci'] ?: null,
                'dosage' => $dosage !== '' ? mb_substr($dosage, 0, 60) : null,
                'forme' => $l['forme'] ?: null,
                'presentation' => $l['presentation'] ?: null,
                'unites_boite' => $l['unites_boite'] !== '' ? (int) $l['unites_boite'] : null,
                'ppv' => $l['ppv'] !== '' ? $l['ppv'] : null,
                'ph' => $l['ph'] !== '' ? $l['ph'] : null,
                'prix_br' => ($l['prix_br'] ?? '') !== '' ? $l['prix_br'] : null,
                'type' => $l['type'] ?: null,
                'taux_remboursement' => $l['taux_remboursement'] !== '' ? (int) $l['taux_remboursement'] : null,
                'source' => 'cnops-2014',
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ];
            if (count($lot) === 500) {
                $nb += $this->ecrire($lot);
                $lot = [];
            }
        }
        $nb += $this->ecrire($lot);
        fclose($f);

        $this->info("{$nb} médicaments importés ou mis à jour (total : ".MedicamentReference::count().').');

        return self::SUCCESS;
    }

    private function ecrire(array $lot): int
    {
        if (! $lot) {
            return 0;
        }
        $avecCode = array_values(array_filter($lot, fn ($l) => $l['code_ean']));
        $colonnes = ['nom', 'dci', 'dosage', 'forme', 'presentation', 'unites_boite', 'ppv', 'ph', 'prix_br', 'type', 'taux_remboursement', 'source', 'updated_at'];
        if ($avecCode) {
            MedicamentReference::upsert($avecCode, ['code_ean'], $colonnes);
        }
        foreach (array_filter($lot, fn ($l) => ! $l['code_ean']) as $l) {
            MedicamentReference::updateOrCreate(['code_ean' => null, 'nom' => $l['nom'], 'presentation' => $l['presentation']], $l);
        }

        return count($lot);
    }
}
