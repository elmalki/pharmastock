<?php

namespace App\Console\Commands;

use App\Models\Vente;
use App\Services\Dwayno;
use Illuminate\Console\Command;

/** Renvoie à Dwayno les ventes reconnues qui n'ont pas pu partir (Dwayno injoignable au moment de la vente). */
class DwaynoEnvoyer extends Command
{
    protected $signature = 'pharmastock:dwayno-envoyer {--limite=200}';

    protected $description = 'Renvoie à Dwayno les ventes en attente (points ou relevé mutuelle)';

    public function handle(Dwayno $dwayno): int
    {
        if (! $dwayno->actif()) {
            $this->warn('Liaison Dwayno non configurée.');

            return self::SUCCESS;
        }
        $ok = 0;
        $echecs = 0;
        Vente::whereNotNull('dwayno_client_id')->whereNull('dwayno_envoye_le')->orderBy('id')
            ->limit((int) $this->option('limite'))->get()
            ->each(function (Vente $v) use ($dwayno, &$ok, &$echecs) {
                $dwayno->envoyerVente($v) ? $ok++ : $echecs++;
            });
        $this->info("{$ok} vente(s) envoyée(s), {$echecs} en attente.");

        return self::SUCCESS;
    }
}
