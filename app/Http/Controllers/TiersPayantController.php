<?php

namespace App\Http\Controllers;

use App\Models\Bordereau;
use App\Models\Organisme;
use App\Models\PriseEnCharge;
use App\Models\Vente;
use App\Services\TiersPayant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Tiers payant : dossiers par organisme, bordereaux envoyés, paiements reçus, rejets. */
class TiersPayantController extends Controller
{
    private function gerer(): void
    {
        $u = auth()->user();
        abort_unless($u && ($u->id == 1 || $u->hasAnyRole(['Administrateur', 'Pharmacien']) || $u->can('Modifier Vente')), 403, 'Réservé au pharmacien.');
    }

    public function index(Request $request)
    {
        $statut = $request->input('statut', 'a_facturer');
        $organisme = $request->input('organisme');

        $dossiers = PriseEnCharge::with('organisme:id,nom', 'vente:id,n_facture,date', 'bordereau:id,numero')
            ->when($statut !== 'tous', fn ($q) => $q->where('statut', $statut))
            ->when($organisme, fn ($q) => $q->where('organisme_id', $organisme))
            ->latest('id')->limit(300)->get()
            ->map(fn ($d) => [
                'id' => $d->id, 'vente_id' => $d->vente_id, 'n_facture' => $d->vente?->n_facture,
                'date' => optional($d->vente?->date)->format('Y-m-d') ?? $d->created_at->format('Y-m-d'),
                'organisme_id' => $d->organisme_id, 'organisme' => $d->organisme?->nom, 'mode' => $d->mode,
                'patient_nom' => $d->patient_nom, 'immatriculation' => $d->immatriculation, 'medecin_nom' => $d->medecin_nom,
                'code_fse' => $d->code_fse, 'montant_total' => $d->montant_total, 'part_organisme' => $d->part_organisme,
                'part_patient' => $d->part_patient, 'statut' => $d->statut, 'motif_rejet' => $d->motif_rejet,
                'bordereau' => $d->bordereau?->numero,
            ]);

        $aFacturer = PriseEnCharge::where('statut', 'a_facturer')
            ->select('organisme_id', DB::raw('COUNT(*) as nb'), DB::raw('SUM(part_organisme) as montant'))
            ->groupBy('organisme_id')->get()->keyBy('organisme_id');

        return Inertia::render('TiersPayant/Index', [
            'filtres' => ['statut' => $statut, 'organisme' => $organisme ? (int) $organisme : null],
            'dossiers' => $dossiers,
            'bordereaux' => Bordereau::with('organisme:id,nom')->withCount('dossiers')->latest('id')->limit(100)->get(),
            'organismes' => Organisme::orderByDesc('actif')->orderBy('nom')->get()->map(fn ($o) => $o->toArray() + [
                'a_facturer_nb' => (int) ($aFacturer[$o->id]->nb ?? 0),
                'a_facturer_montant' => round((float) ($aFacturer[$o->id]->montant ?? 0), 2),
            ]),
            'enAttente' => round((float) Bordereau::whereIn('statut', ['envoye', 'partiel'])->sum(DB::raw('montant - montant_recu')), 2),
        ]);
    }

    /** Aperçu au comptoir : part organisme / part patient du panier (avant d'enregistrer la vente). */
    public function calcul(Request $request)
    {
        $data = $request->validate([
            'organisme_id' => 'required|exists:organismes,id',
            'taux' => 'nullable|numeric|min:0|max:100',
            'lignes' => 'array',
            'lignes.*.produit_id' => 'required|integer',
            'lignes.*.qte' => 'required|numeric',
            'lignes.*.prix' => 'required|numeric|min:0',
        ]);
        $taux = isset($data['taux']) ? (float) $data['taux'] : null;

        return TiersPayant::calculer(Organisme::findOrFail($data['organisme_id']), $data['lignes'] ?? [], $taux);
    }

    public function organismes()
    {
        return Organisme::where('actif', true)->orderBy('nom')->get(['id', 'nom', 'type', 'taux', 'base', 'tiers_payant']);
    }

    public function enregistrerOrganisme(Request $request, ?Organisme $organisme = null)
    {
        $this->gerer();
        $data = $request->validate([
            'nom' => 'required|string|max:120',
            'type' => 'required|in:amo,mutuelle,assurance,convention',
            'taux' => 'required|numeric|min:0|max:100',
            'base' => 'required|in:pbr,prix',
            'tiers_payant' => 'boolean',
            'delai_paiement_jours' => 'nullable|integer|min:0|max:365',
            'actif' => 'boolean',
        ]);
        $organisme && $organisme->exists ? $organisme->update($data) : Organisme::create($data);

        return back()->banner('Organisme enregistré.');
    }

    /** Regroupe des dossiers à facturer d'un même organisme dans un nouveau bordereau. */
    public function creerBordereau(Request $request)
    {
        $this->gerer();
        $data = $request->validate([
            'organisme_id' => 'required|exists:organismes,id',
            'dossiers' => 'required|array|min:1',
            'dossiers.*' => 'integer',
        ]);
        $bordereau = DB::transaction(function () use ($data) {
            $dossiers = PriseEnCharge::whereIn('id', $data['dossiers'])->where('organisme_id', $data['organisme_id'])
                ->where('statut', 'a_facturer')->lockForUpdate()->get();
            if ($dossiers->isEmpty()) {
                throw ValidationException::withMessages(['dossiers' => 'Aucun dossier à facturer dans la sélection.']);
            }
            $b = Bordereau::create([
                'numero' => Bordereau::prochainNumero(), 'organisme_id' => $data['organisme_id'],
                'date' => now()->toDateString(), 'montant' => round($dossiers->sum('part_organisme'), 2),
            ]);
            PriseEnCharge::whereIn('id', $dossiers->pluck('id'))->update(['bordereau_id' => $b->id, 'statut' => 'facture']);

            return $b;
        });

        return back()->banner("Bordereau {$bordereau->numero} créé : ".number_format($bordereau->montant, 2, ',', ' ').' DH.');
    }

    public function envoyerBordereau(Bordereau $bordereau)
    {
        $this->gerer();
        if ($bordereau->statut === 'ouvert') {
            $bordereau->update(['statut' => 'envoye', 'envoye_le' => now()->toDateString()]);
        }

        return back()->banner("Bordereau {$bordereau->numero} marqué envoyé.");
    }

    /** Règlement reçu de l'organisme (virement, chèque). Payé en entier : tous ses dossiers sont payés. */
    public function payerBordereau(Request $request, Bordereau $bordereau)
    {
        $this->gerer();
        $data = $request->validate(['montant' => 'required|numeric|min:0.01', 'date' => 'nullable|date', 'note' => 'nullable|string|max:255']);
        DB::transaction(function () use ($bordereau, $data) {
            $recu = round($bordereau->montant_recu + (float) $data['montant'], 2);
            $solde = $recu >= $bordereau->montant - 0.009;
            $bordereau->update([
                'montant_recu' => $recu, 'statut' => $solde ? 'paye' : 'partiel',
                'paye_le' => $data['date'] ?? now()->toDateString(), 'envoye_le' => $bordereau->envoye_le ?? now()->toDateString(),
                'note' => $data['note'] ?? $bordereau->note,
            ]);
            if ($solde) {
                $bordereau->dossiers()->where('statut', 'facture')->update(['statut' => 'paye']);
            }
        });

        return back()->banner("Paiement enregistré sur {$bordereau->numero}.");
    }

    /** Dossier refusé par l'organisme : il sort du bordereau, la part redevient due par le patient. */
    public function rejeter(Request $request, PriseEnCharge $dossier)
    {
        $this->gerer();
        $data = $request->validate(['motif' => 'required|string|max:255']);
        if ($dossier->mode !== 'tiers_payant' || ! in_array($dossier->statut, ['a_facturer', 'facture'])) {
            throw ValidationException::withMessages(['motif' => 'Ce dossier ne peut plus être rejeté.']);
        }
        DB::transaction(function () use ($dossier, $data) {
            if ($b = $dossier->bordereau) {
                $b->update(['montant' => round($b->montant - $dossier->part_organisme, 2)]);
            }
            $dossier->update(['bordereau_id' => null]);
            TiersPayant::rejeter($dossier, $data['motif']);
        });

        return back()->banner('Dossier rejeté : la part de l\'organisme est reportée sur le patient.');
    }

    public function pdfBordereau(Bordereau $bordereau)
    {
        $bordereau->load(['organisme', 'dossiers' => fn ($q) => $q->with('vente:id,n_facture,date')->orderBy('id')]);
        \App\Models\JournalSecurite::noter('document', ['type' => 'bordereau', 'numero' => $bordereau->numero]);

        return Pdf::setOption(['isFontSubsettingEnabled' => true])->loadView('pdf.bordereau', ['b' => $bordereau, 'officine' => config('officine.identite')])
            ->setPaper('A4', 'landscape')->stream("Bordereau-{$bordereau->numero}.pdf");
    }

    /** Relevé de délivrance à joindre à la feuille de soins (ou à remettre à l'organisme). */
    public function feuille(Vente $vente)
    {
        $pec = $vente->priseEnCharge()->with('organisme')->firstOrFail();
        \App\Models\JournalSecurite::noter('document', ['type' => 'releve', 'vente' => $vente->n_facture]);

        return Pdf::setOption(['isFontSubsettingEnabled' => true])->loadView('pdf.feuille-soins', ['vente' => $vente, 'pec' => $pec, 'officine' => config('officine.identite')])
            ->setPaper('A5')->stream('Releve-'.str_replace('/', '-', $vente->n_facture).'.pdf');
    }
}
