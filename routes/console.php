<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Renvoi des ventes reconnues que Dwayno n'a pas reçues (si un planificateur tourne ; sinon, renvoi à chaque nouvelle vente).
\Illuminate\Support\Facades\Schedule::command('pharmastock:dwayno-envoyer')->everyTenMinutes()->withoutOverlapping();

// Journal de sécurité : conservation bornée.
\Illuminate\Support\Facades\Schedule::call(fn () => \App\Models\JournalSecurite::where('created_at', '<', now()->subDays(config('securite.journal_jours')))->delete())
    ->dailyAt('04:10')->name('purger-journal-securite')->withoutOverlapping();
