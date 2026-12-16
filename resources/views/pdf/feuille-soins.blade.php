<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Relevé de délivrance {{ $vente->n_facture }}</title>
<style>
    @page { margin: 12mm 10mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #111; }
    h1 { font-size: 13px; margin: 0 0 2px; }
    .muted { color: #555; }
    .bloc { border: 1px solid #999; padding: 5px 6px; margin-top: 6px; }
    .grille td { padding: 1px 4px 1px 0; vertical-align: top; }
    table.lignes { width: 100%; border-collapse: collapse; margin-top: 6px; }
    table.lignes th, table.lignes td { border: 1px solid #999; padding: 3px; }
    table.lignes th { background: #eee; font-size: 8px; text-align: left; }
    .n { text-align: right; white-space: nowrap; }
    .totaux td { padding: 2px 4px; }
    .fort { font-weight: bold; font-size: 11px; }
    .cachet { height: 60px; border: 1px dashed #999; margin-top: 8px; padding: 4px; }
</style>
</head>
<body>
    <table style="width:100%"><tr>
        <td>
            <h1>{{ $officine['nom'] }}</h1>
            @if($officine['pharmacien'])<div>{{ $officine['pharmacien'] }}</div>@endif
            @if($officine['adresse'])<div class="muted">{{ $officine['adresse'] }}</div>@endif
            <div class="muted">
                @if($officine['tel'])Tél. {{ $officine['tel'] }} @endif
                @if($officine['inpe']) · INPE {{ $officine['inpe'] }} @endif
                @if($officine['ice']) · ICE {{ $officine['ice'] }} @endif
            </div>
        </td>
        <td style="text-align:right; vertical-align:top">
            <div class="fort">Relevé de délivrance</div>
            <div>Vente n° {{ $vente->n_facture }}</div>
            <div>{{ \Illuminate\Support\Carbon::parse($vente->date)->format('d/m/Y') }}</div>
        </td>
    </tr></table>

    <div class="bloc">
        <table class="grille">
            <tr><td class="muted">Organisme</td><td><b>{{ $pec->organisme->nom }}</b> — {{ $pec->mode === 'tiers_payant' ? 'tiers payant' : 'remboursement au patient' }} ({{ rtrim(rtrim(number_format($pec->taux, 2, ',', ''), '0'), ',') }} %)</td></tr>
            <tr><td class="muted">Patient</td><td>{{ $pec->patient_nom ?: '—' }} @if($pec->beneficiaire) ({{ $pec->beneficiaire === 'assure' ? 'assuré' : $pec->beneficiaire }}) @endif</td></tr>
            <tr><td class="muted">Immatriculation</td><td>{{ $pec->immatriculation ?: '—' }} @if($pec->cin) · CIN {{ $pec->cin }} @endif</td></tr>
            <tr><td class="muted">Prescripteur</td><td>{{ $pec->medecin_nom ?: '—' }} @if($pec->medecin_inpe) · INPE {{ $pec->medecin_inpe }} @endif @if($pec->date_ordonnance) · ordonnance du {{ $pec->date_ordonnance->format('d/m/Y') }} @endif</td></tr>
            @if($pec->code_fse)<tr><td class="muted">Code FSE</td><td>{{ \Illuminate\Support\Str::limit($pec->code_fse, 80) }}</td></tr>@endif
        </table>
    </div>

    <table class="lignes">
        <thead><tr>
            <th>Désignation</th><th>Code</th><th class="n">Qté</th><th class="n">Prix</th><th class="n">Base</th><th class="n">Montant</th><th class="n">Part org.</th>
        </tr></thead>
        <tbody>
        @foreach($pec->lignes ?? [] as $l)
            <tr>
                <td>{{ $l['designation'] }}@unless($l['couvert']) <span class="muted">(non remboursable)</span>@endunless</td>
                <td>{{ $l['code'] }}</td>
                <td class="n">{{ rtrim(rtrim(number_format($l['qte'], 2, ',', ''), '0'), ',') }}</td>
                <td class="n">{{ number_format($l['prix'], 2, ',', ' ') }}</td>
                <td class="n">{{ $l['couvert'] ? number_format($l['base'], 2, ',', ' ') : '—' }}</td>
                <td class="n">{{ number_format($l['montant'], 2, ',', ' ') }}</td>
                <td class="n">{{ number_format($l['part_organisme'], 2, ',', ' ') }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="totaux" style="width:55%; margin-left:45%; margin-top:6px">
        <tr><td>Total délivré</td><td class="n">{{ number_format($pec->montant_total, 2, ',', ' ') }} DH</td></tr>
        <tr><td>Base remboursable</td><td class="n">{{ number_format($pec->montant_remboursable, 2, ',', ' ') }} DH</td></tr>
        <tr><td class="fort">Part organisme</td><td class="n fort">{{ number_format($pec->part_organisme, 2, ',', ' ') }} DH</td></tr>
        <tr><td class="fort">Part patient</td><td class="n fort">{{ number_format($pec->part_patient, 2, ',', ' ') }} DH</td></tr>
    </table>

    <div class="cachet">Cachet et signature du pharmacien</div>
    <p class="muted" style="margin-top:6px">
        @if($pec->mode === 'feuille')
            À joindre à la feuille de soins du patient avec les vignettes. Montants calculés sur la base du référentiel enregistré dans le logiciel.
        @else
            Dossier de tiers payant : la part organisme est facturée par la pharmacie sur bordereau.
        @endif
    </p>
</body>
</html>
