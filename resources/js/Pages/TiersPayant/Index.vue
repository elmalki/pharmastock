<script setup>
// Tiers payant : dossiers AMO / mutuelles, bordereaux envoyés aux organismes, paiements reçus, rejets.
import {computed, ref} from 'vue';
import {Link, router, useForm} from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    filtres: Object,
    dossiers: Array,
    bordereaux: Array,
    organismes: Array,
    enAttente: Number,
});

const onglet = ref('dossiers');
const fmt = (v) => new Intl.NumberFormat('fr-MA', {style: 'currency', currency: 'MAD'}).format(v || 0);
const dateFr = (d) => d ? new Date(d).toLocaleDateString('fr-FR') : '';
const champ = 'block w-full min-h-[40px] rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500';

const STATUTS = {
    a_facturer: ['À facturer', 'bg-amber-100 text-amber-950'],
    facture: ['Sur bordereau', 'bg-sky-100 text-sky-950'],
    paye: ['Payé', 'bg-emerald-100 text-emerald-950'],
    rejete: ['Rejeté', 'bg-red-100 text-red-900'],
    feuille: ['Feuille patient', 'bg-slate-100 text-slate-900'],
    annule: ['Annulé', 'bg-gray-200 text-gray-800'],
    ouvert: ['Préparé', 'bg-amber-100 text-amber-950'],
    envoye: ['Envoyé', 'bg-sky-100 text-sky-950'],
    partiel: ['Payé en partie', 'bg-orange-100 text-orange-950'],
};

// ---- Filtres
function filtrer(changement) {
    router.get(route('tiers-payant.index'), {...props.filtres, ...changement}, {preserveScroll: true, preserveState: true, replace: true});
}

// ---- Sélection de dossiers pour un bordereau (un seul organisme à la fois)
const choisis = ref([]);
const organismeChoisi = computed(() => props.dossiers.find(d => d.id === choisis.value[0])?.organisme_id ?? null);
const montantChoisi = computed(() => props.dossiers.filter(d => choisis.value.includes(d.id)).reduce((s, d) => s + d.part_organisme, 0));
const selectionnable = (d) => d.statut === 'a_facturer' && d.mode === 'tiers_payant' && (!organismeChoisi.value || organismeChoisi.value === d.organisme_id);
function basculer(d) {
    const i = choisis.value.indexOf(d.id);
    i >= 0 ? choisis.value.splice(i, 1) : choisis.value.push(d.id);
}
function toutChoisir() {
    const premier = props.dossiers.find(d => d.statut === 'a_facturer' && d.mode === 'tiers_payant');
    if (!premier) return;
    choisis.value = props.dossiers.filter(d => d.statut === 'a_facturer' && d.mode === 'tiers_payant' && d.organisme_id === premier.organisme_id).map(d => d.id);
}
const formBordereau = useForm({organisme_id: null, dossiers: []});
function creerBordereau() {
    formBordereau.organisme_id = organismeChoisi.value;
    formBordereau.dossiers = [...choisis.value];
    formBordereau.post(route('tiers-payant.bordereaux.creer'), {
        preserveScroll: true,
        onSuccess: () => { choisis.value = []; onglet.value = 'bordereaux'; },
    });
}

// ---- Rejet d'un dossier
const rejetOuvert = ref(null);
const formRejet = useForm({motif: ''});
function rejeter(d) {
    formRejet.post(route('tiers-payant.dossiers.rejeter', d.id), {
        preserveScroll: true,
        onSuccess: () => { rejetOuvert.value = null; formRejet.reset(); },
    });
}

// ---- Bordereaux : envoi et paiement
function envoyer(b) {
    router.post(route('tiers-payant.bordereaux.envoyer', b.id), {}, {preserveScroll: true});
}
const paiementOuvert = ref(null);
const formPaiement = useForm({montant: null, date: new Date().toISOString().slice(0, 10), note: ''});
function ouvrirPaiement(b) {
    paiementOuvert.value = b.id;
    formPaiement.montant = Math.round((b.montant - b.montant_recu) * 100) / 100;
}
function payer(b) {
    formPaiement.post(route('tiers-payant.bordereaux.payer', b.id), {
        preserveScroll: true,
        onSuccess: () => { paiementOuvert.value = null; },
    });
}

// ---- Organismes
const orgOuvert = ref(null); // id, 'nouveau' ou null
const formOrg = useForm({nom: '', type: 'mutuelle', taux: 70, base: 'prix', tiers_payant: true, delai_paiement_jours: null, actif: true});
function editerOrganisme(o) {
    orgOuvert.value = o ? o.id : 'nouveau';
    const v = o ?? {nom: '', type: 'mutuelle', taux: 70, base: 'prix', tiers_payant: true, delai_paiement_jours: null, actif: true};
    Object.assign(formOrg, {nom: v.nom, type: v.type, taux: v.taux, base: v.base, tiers_payant: !!v.tiers_payant,
        delai_paiement_jours: v.delai_paiement_jours, actif: !!v.actif});
    formOrg.clearErrors();
}
function enregistrerOrganisme() {
    const id = orgOuvert.value === 'nouveau' ? undefined : orgOuvert.value;
    formOrg.post(route('tiers-payant.organismes.enregistrer', id ? {organisme: id} : {}), {
        preserveScroll: true,
        onSuccess: () => { orgOuvert.value = null; },
    });
}
const TYPES = {amo: 'AMO', mutuelle: 'Mutuelle', assurance: 'Assurance', convention: 'Convention'};
</script>

<template>
    <AppLayout title="Tiers payant">
        <div class="mx-auto max-w-5xl px-3 py-6 pb-28 sm:px-6">
            <h1 class="text-xl font-bold text-gray-900">Tiers payant — AMO et mutuelles</h1>
            <p class="mt-1 text-sm text-gray-700">
                Reste à recevoir sur bordereaux envoyés :
                <b class="tabular-nums">{{ fmt(enAttente) }}</b>
            </p>

            <!-- Onglets (défilent sur téléphone) -->
            <div class="mt-4 flex gap-2 overflow-x-auto pb-1">
                <button v-for="(t, k) in {dossiers: 'Dossiers', bordereaux: 'Bordereaux', organismes: 'Organismes'}" :key="k"
                        type="button" @click="onglet = k"
                        class="min-h-[40px] shrink-0 rounded-full px-4 text-sm font-semibold ring-1"
                        :class="onglet === k ? 'bg-slate-800 text-white ring-slate-800' : 'bg-white text-gray-800 ring-gray-300'">
                    {{ t }}
                </button>
            </div>

            <!-- ===== Dossiers ===== -->
            <section v-if="onglet === 'dossiers'" class="mt-4 space-y-3">
                <div class="flex flex-wrap gap-2">
                    <button v-for="o in organismes.filter(o => o.a_facturer_nb)" :key="o.id" type="button"
                            @click="filtrer({statut: 'a_facturer', organisme: o.id})"
                            class="min-h-[40px] rounded-lg bg-amber-50 px-3 text-left text-sm text-amber-950 ring-1 ring-amber-300">
                        {{ o.nom }} : <b>{{ o.a_facturer_nb }}</b> à facturer · {{ fmt(o.a_facturer_montant) }}
                    </button>
                </div>
                <div class="grid grid-cols-2 gap-2 sm:max-w-md">
                    <select :value="filtres.statut" @change="filtrer({statut: $event.target.value})" :class="champ">
                        <option value="a_facturer">À facturer</option>
                        <option value="facture">Sur bordereau</option>
                        <option value="paye">Payés</option>
                        <option value="rejete">Rejetés</option>
                        <option value="feuille">Feuilles patient</option>
                        <option value="annule">Annulés</option>
                        <option value="tous">Tous</option>
                    </select>
                    <select :value="filtres.organisme ?? ''" @change="filtrer({organisme: $event.target.value || null})" :class="champ">
                        <option value="">Tous organismes</option>
                        <option v-for="o in organismes" :key="o.id" :value="o.id">{{ o.nom }}</option>
                    </select>
                </div>
                <button v-if="filtres.statut === 'a_facturer' && dossiers.some(d => d.mode === 'tiers_payant')" type="button"
                        @click="toutChoisir" class="min-h-[40px] text-sm font-semibold text-indigo-700 underline">
                    Tout sélectionner pour un bordereau
                </button>
                <p v-if="formBordereau.errors.dossiers" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ formBordereau.errors.dossiers }}</p>

                <p v-if="!dossiers.length" class="rounded-xl bg-white px-4 py-6 text-center text-sm text-gray-700 ring-1 ring-gray-200">
                    Aucun dossier. Les dossiers se créent au comptoir, dans « AMO / mutuelle » de la vente.
                </p>

                <article v-for="d in dossiers" :key="d.id" class="rounded-xl bg-white p-3 ring-1"
                         :class="choisis.includes(d.id) ? 'ring-2 ring-indigo-500' : 'ring-gray-200'">
                    <div class="flex items-start gap-3">
                        <input v-if="selectionnable(d) || choisis.includes(d.id)" type="checkbox" class="mt-1 h-6 w-6 rounded border-gray-400"
                               :checked="choisis.includes(d.id)" @change="basculer(d)" :aria-label="`Choisir le dossier ${d.n_facture}`">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <Link :href="route('ventes.show', d.vente_id)" class="text-sm font-semibold text-indigo-700 underline">
                                    Vente {{ d.n_facture }}
                                </Link>
                                <span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="STATUTS[d.statut]?.[1]">{{ STATUTS[d.statut]?.[0] ?? d.statut }}</span>
                            </div>
                            <div class="text-sm text-gray-900">{{ d.patient_nom || 'Patient' }}<span v-if="d.immatriculation" class="text-gray-600"> · n° {{ d.immatriculation }}</span></div>
                            <div class="text-xs text-gray-600">{{ dateFr(d.date) }} · {{ d.organisme }}<span v-if="d.medecin_nom"> · Dr {{ d.medecin_nom }}</span><span v-if="d.bordereau"> · {{ d.bordereau }}</span></div>
                            <div class="mt-1 flex flex-wrap gap-x-4 text-sm">
                                <span>Organisme <b class="tabular-nums">{{ fmt(d.part_organisme) }}</b></span>
                                <span class="text-gray-700">Patient {{ fmt(d.part_patient) }}</span>
                            </div>
                            <p v-if="d.motif_rejet" class="mt-1 text-xs text-red-800">Motif : {{ d.motif_rejet }}</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <a :href="route('ventes.feuille', d.vente_id)" target="_blank"
                                   class="inline-flex min-h-[40px] items-center rounded-lg bg-white px-3 text-sm font-medium text-gray-900 ring-1 ring-gray-300">Relevé PDF</a>
                                <button v-if="d.mode === 'tiers_payant' && ['a_facturer', 'facture'].includes(d.statut)" type="button"
                                        @click="rejetOuvert = rejetOuvert === d.id ? null : d.id; formRejet.reset(); formRejet.clearErrors()"
                                        class="min-h-[40px] rounded-lg bg-white px-3 text-sm font-medium text-red-800 ring-1 ring-red-300">Rejet de l'organisme</button>
                            </div>
                            <form v-if="rejetOuvert === d.id" @submit.prevent="rejeter(d)" class="mt-2 space-y-2 rounded-lg bg-red-50 p-3">
                                <label class="text-xs font-medium text-red-900">Motif du rejet
                                    <input v-model="formRejet.motif" :class="champ" required maxlength="255" placeholder="Ex. : immatriculation invalide">
                                </label>
                                <p v-if="formRejet.errors.motif" class="text-xs text-red-800">{{ formRejet.errors.motif }}</p>
                                <p class="text-xs text-red-900">La part de l'organisme ({{ fmt(d.part_organisme) }}) redevient due par le patient.</p>
                                <button type="submit" :disabled="formRejet.processing" class="min-h-[40px] rounded-lg bg-red-700 px-4 text-sm font-semibold text-white">Confirmer le rejet</button>
                            </form>
                        </div>
                    </div>
                </article>
            </section>

            <!-- ===== Bordereaux ===== -->
            <section v-if="onglet === 'bordereaux'" class="mt-4 space-y-3">
                <p v-if="!bordereaux.length" class="rounded-xl bg-white px-4 py-6 text-center text-sm text-gray-700 ring-1 ring-gray-200">
                    Aucun bordereau. Choisissez des dossiers « À facturer » dans l'onglet Dossiers.
                </p>
                <article v-for="b in bordereaux" :key="b.id" class="rounded-xl bg-white p-3 ring-1 ring-gray-200">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-sm font-semibold text-gray-900">{{ b.numero }} · {{ b.organisme?.nom }}</span>
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="STATUTS[b.statut]?.[1]">{{ STATUTS[b.statut]?.[0] ?? b.statut }}</span>
                    </div>
                    <div class="text-xs text-gray-600">
                        {{ dateFr(b.date) }} · {{ b.dossiers_count }} dossier(s)
                        <span v-if="b.envoye_le"> · envoyé le {{ dateFr(b.envoye_le) }}</span>
                        <span v-if="b.paye_le"> · réglé le {{ dateFr(b.paye_le) }}</span>
                    </div>
                    <div class="mt-1 flex flex-wrap gap-x-4 text-sm">
                        <span>Montant <b class="tabular-nums">{{ fmt(b.montant) }}</b></span>
                        <span class="text-gray-700">Reçu {{ fmt(b.montant_recu) }}</span>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <a :href="route('tiers-payant.bordereaux.pdf', b.id)" target="_blank"
                           class="inline-flex min-h-[40px] items-center rounded-lg bg-white px-3 text-sm font-medium text-gray-900 ring-1 ring-gray-300">Bordereau PDF</a>
                        <button v-if="b.statut === 'ouvert'" type="button" @click="envoyer(b)"
                                class="min-h-[40px] rounded-lg bg-sky-700 px-3 text-sm font-semibold text-white">Marquer envoyé</button>
                        <button v-if="b.statut !== 'paye'" type="button" @click="paiementOuvert === b.id ? paiementOuvert = null : ouvrirPaiement(b)"
                                class="min-h-[40px] rounded-lg bg-emerald-700 px-3 text-sm font-semibold text-white">Paiement reçu</button>
                    </div>
                    <form v-if="paiementOuvert === b.id" @submit.prevent="payer(b)" class="mt-2 grid grid-cols-2 gap-2 rounded-lg bg-emerald-50 p-3">
                        <label class="text-xs font-medium text-emerald-950">Montant reçu (DH)
                            <input v-model.number="formPaiement.montant" type="number" step="0.01" min="0.01" required :class="champ">
                        </label>
                        <label class="text-xs font-medium text-emerald-950">Date
                            <input v-model="formPaiement.date" type="date" :class="champ">
                        </label>
                        <label class="col-span-2 text-xs font-medium text-emerald-950">Note (virement, chèque…)
                            <input v-model="formPaiement.note" maxlength="255" :class="champ">
                        </label>
                        <button type="submit" :disabled="formPaiement.processing" class="col-span-2 min-h-[44px] rounded-lg bg-emerald-700 text-sm font-semibold text-white">Enregistrer le paiement</button>
                    </form>
                </article>
            </section>

            <!-- ===== Organismes ===== -->
            <section v-if="onglet === 'organismes'" class="mt-4 space-y-3">
                <button type="button" @click="editerOrganisme(null)"
                        class="min-h-[44px] w-full rounded-xl bg-indigo-600 px-4 text-sm font-semibold text-white sm:w-auto">
                    Ajouter un organisme
                </button>
                <template v-for="o in [...(orgOuvert === 'nouveau' ? [{id: 'nouveau'}] : []), ...organismes]" :key="o.id">
                    <form v-if="orgOuvert === o.id" @submit.prevent="enregistrerOrganisme" class="grid grid-cols-2 gap-2 rounded-xl bg-white p-3 ring-2 ring-indigo-500">
                        <label class="col-span-2 text-xs font-medium text-gray-700">Nom
                            <input v-model="formOrg.nom" required maxlength="120" :class="champ" placeholder="Ex. : Mutuelle des FAR">
                        </label>
                        <label class="text-xs font-medium text-gray-700">Type
                            <select v-model="formOrg.type" :class="champ">
                                <option v-for="(t, k) in TYPES" :key="k" :value="k">{{ t }}</option>
                            </select>
                        </label>
                        <label class="text-xs font-medium text-gray-700">Taux (%)
                            <input v-model.number="formOrg.taux" type="number" min="0" max="100" step="0.5" required :class="champ">
                        </label>
                        <label class="col-span-2 text-xs font-medium text-gray-700">Base du calcul
                            <select v-model="formOrg.base" :class="champ">
                                <option value="pbr">Base de remboursement du référentiel</option>
                                <option value="prix">Prix vendu</option>
                            </select>
                        </label>
                        <label class="col-span-2 flex min-h-[40px] items-center gap-2 text-sm text-gray-900">
                            <input v-model="formOrg.tiers_payant" type="checkbox" class="h-5 w-5 rounded border-gray-400">
                            Tiers payant (la pharmacie facture l'organisme)
                        </label>
                        <label class="text-xs font-medium text-gray-700">Délai de paiement (jours)
                            <input v-model.number="formOrg.delai_paiement_jours" type="number" min="0" max="365" :class="champ">
                        </label>
                        <label class="flex min-h-[40px] items-end gap-2 pb-2 text-sm text-gray-900">
                            <input v-model="formOrg.actif" type="checkbox" class="h-5 w-5 rounded border-gray-400"> Actif
                        </label>
                        <p v-for="(e, k) in formOrg.errors" :key="k" class="col-span-2 text-xs text-red-800">{{ e }}</p>
                        <button type="button" @click="orgOuvert = null" class="min-h-[44px] rounded-lg bg-white text-sm font-medium text-gray-900 ring-1 ring-gray-300">Annuler</button>
                        <button type="submit" :disabled="formOrg.processing" class="min-h-[44px] rounded-lg bg-indigo-600 text-sm font-semibold text-white">Enregistrer</button>
                    </form>
                    <article v-else-if="o.id !== 'nouveau'" class="flex items-center justify-between gap-3 rounded-xl bg-white p-3 ring-1 ring-gray-200"
                             :class="o.actif ? '' : 'opacity-60'">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-gray-900">{{ o.nom }}</div>
                            <div class="text-xs text-gray-700">
                                {{ TYPES[o.type] }} · {{ o.taux }} % · {{ o.base === 'pbr' ? 'base de remboursement' : 'prix vendu' }}
                                · {{ o.tiers_payant ? 'tiers payant' : 'feuille de soins' }}<span v-if="!o.actif"> · inactif</span>
                            </div>
                        </div>
                        <button type="button" @click="editerOrganisme(o)" class="min-h-[40px] shrink-0 rounded-lg bg-white px-3 text-sm font-medium text-gray-900 ring-1 ring-gray-300">Modifier</button>
                    </article>
                </template>
                <p class="text-xs text-gray-600">
                    Feuille de soins électronique (CNSS) : le code QR est déjà enregistré avec chaque dossier.
                    La transmission directe à la CNSS sera branchée après l'homologation du logiciel par la CNSS.
                </p>
            </section>

            <!-- Barre du bordereau (sélection en cours) -->
            <div v-if="onglet === 'dossiers' && choisis.length"
                 class="au-dessus-onglets fixed inset-x-0 z-30 border-t border-gray-200 bg-white px-3 py-2.5 lg:start-64 shadow-[0_-4px_12px_rgba(0,0,0,0.08)]">
                <div class="mx-auto flex max-w-5xl items-center gap-3">
                    <div class="min-w-0 flex-1 text-sm text-gray-900">
                        {{ choisis.length }} dossier(s) · <b class="tabular-nums">{{ fmt(montantChoisi) }}</b>
                        <button type="button" @click="choisis = []" class="ml-2 min-h-[40px] text-gray-700 underline">Vider</button>
                    </div>
                    <button type="button" @click="creerBordereau" :disabled="formBordereau.processing"
                            class="min-h-[48px] rounded-xl bg-indigo-600 px-4 text-sm font-semibold text-white disabled:opacity-50">
                        Créer le bordereau
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
