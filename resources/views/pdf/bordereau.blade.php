<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Bordereau {{ $b->numero }}</title>
<style>
    @page { margin: 12mm 10mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #111; }
    h1 { font-size: 14px; margin: 0; }
    .muted { color: #555; }
    table.lignes { width: 100%; border-collapse: collapse; margin-top: 8px; }
    table.lignes th, table.lignes td { border: 1px solid #999; padding: 3px 4px; }
    table.lignes th { background: #eee; text-align: left; }
    .n { text-align: right; white-space: nowrap; }
    tfoot td { font-weight: bold; background: #f3f3f3; }
</style>
</head>
<body>
    <table style="width:100%"><tr>
        <td>
            <h1>{{ $officine['nom'] }}</h1>
            @if($officine['adresse'])<div class="muted">{{ $officine['adresse'] }}</div>@endif
            <div class="muted">
                @if($officine['tel'])Tél. {{ $officine['tel'] }} @endif
                @if($officine['inpe']) · INPE {{ $officine['inpe'] }} @endif
                @if($officine['ice']) · ICE {{ $officine['ice'] }} @endif
            </div>
        </td>
        <td style="text-align:right">
            <h1>Bordereau de tiers payant {{ $b->numero }}</h1>
            <div>Organisme : <b>{{ $b->organisme->nom }}</b></div>
            <div>Date : {{ $b->date->format('d/m/Y') }} · {{ $b->dossiers->count() }} dossier(s)</div>
        </td>
    </tr></table>

    <table class="lignes">
        <thead><tr>
            <th>#</th><th>Vente</th><th>Date</th><th>Patient</th><th>Immatriculation</th><th>Prescripteur</th><th>Code FSE</th>
            <th class="n">Total</th><th class="n">Taux</th><th class="n">Part organisme</th>
        </tr></thead>
        <tbody>
        @foreach($b->dossiers as $i => $d)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $d->vente?->n_facture }}</td>
                <td>{{ $d->vente ? \Illuminate\Support\Carbon::parse($d->vente->date)->format('d/m/Y') : '' }}</td>
                <td>{{ $d->patient_nom }}</td>
                <td>{{ $d->immatriculation }}</td>
                <td>{{ $d->medecin_nom }}@if($d->medecin_inpe) ({{ $d->medecin_inpe }})@endif</td>
                <td>{{ \Illuminate\Support\Str::limit($d->code_fse, 24) }}</td>
                <td class="n">{{ number_format($d->montant_total, 2, ',', ' ') }}</td>
                <td class="n">{{ rtrim(rtrim(number_format($d->taux, 2, ',', ''), '0'), ',') }} %</td>
                <td class="n">{{ number_format($d->part_organisme, 2, ',', ' ') }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr>
            <td colspan="9">Total à régler par l'organisme</td>
            <td class="n">{{ number_format($b->dossiers->sum('part_organisme'), 2, ',', ' ') }} DH</td>
        </tr></tfoot>
    </table>
    <p class="muted" style="margin-top:14px">Les relevés de délivrance et ordonnances de chaque dossier sont joints au bordereau.</p>
    <div style="margin-top:10px; height:60px; width:45%; border:1px dashed #999; padding:4px">Cachet et signature du pharmacien</div>
</body>
</html>
