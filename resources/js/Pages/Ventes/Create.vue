<script setup>
import {useForm, usePage, Link} from "@inertiajs/vue3";
import {computed, onMounted, ref, watch} from "vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import Breadcrumbs from "@/Components/Breadcrumbs.vue";
import BarcodeScanner from "@/Pages/Produits/BarcodeScanner.vue";
import AutoComplete from 'primevue/autocomplete';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import DatePicker from 'primevue/datepicker';
import ClientDwayno from "@/Components/ClientDwayno.vue";
import PriseEnChargeVente from "@/Components/PriseEnChargeVente.vue";
import {enLigne, enAttente, envoiEnCours, serveurJoignable, garderVente, envoyerEnAttente, oublierVente, demarrerEnvoi} from '@/caisseHorsLigne.js';

const props = defineProps({nextNumero: String});
const page = usePage();
const modes = page.props.enums.modes_paiement;

const form = useForm({
    n_facture: props.nextNumero,
    client_id: 1,
    date: new Date(),
    paiement: modes[0],
    dateEcheance: null,
    montantPaye: 0,
    remise: 0,
    produits: [],
    dwayno_client_id: null,
    dwayno_client: null,
    bon_code: null,
    prise_en_charge: null,
});

// AMO / mutuelle : aperçu de la part de l'organisme (tiers payant = le patient ne paie que sa part).
const calculPec = ref(null);
const estPara = computed(() => !!page.props.officine?.para);

// Client reconnu par Dwayno (carte ou téléphone) et bon de fidélité appliqué (parapharmacie).
const clientDwayno = ref(null);
const bonDwayno = ref(null);
const carteDwayno = ref(null);

const allClients = ref([]);
const clientSuggestions = ref([]);
const selectedClient = ref(null);

onMounted(async () => {
    const res = await axios.get('/api/clients');
    allClients.value = res.data;
    const defaultClient = allClients.value.find(c => c.id === 1) || allClients.value[0];
    if (defaultClient) {
        selectedClient.value = defaultClient;
        form.client_id = defaultClient.id;
    }
});

function searchClients(event) {
    const query = (event.query || '').toLowerCase();
    clientSuggestions.value = allClients.value.filter(c =>
        c.nom.toLowerCase().includes(query) ||
        (c.tel && c.tel.toLowerCase().includes(query))
    ).slice(0, 10);
}

function onClientSelect(e) {
    if (e.value) form.client_id = e.value.id;
}

const subtotal = computed(() => {
    let s = 0;
    form.produits.forEach(p => (p.lots || []).forEach(l => s += (l.sortie || 0) * (l.prix_vente || 0)));
    return s;
});
const discountAmount = computed(() => (subtotal.value * (parseFloat(form.remise) || 0)) / 100);
const bonMontant = computed(() => bonDwayno.value ? Math.min(bonDwayno.value.valeur_dh, Math.max(0, subtotal.value - discountAmount.value)) : 0);
const total = computed(() => subtotal.value - discountAmount.value - bonMontant.value);
const partOrganisme = computed(() => (form.prise_en_charge && calculPec.value?.tiers_payant) ? Math.min(calculPec.value.part_organisme, Math.max(0, total.value)) : 0);
const aPayer = computed(() => total.value - partOrganisme.value);
const totalArticles = computed(() => form.produits.length);
const totalUnites = computed(() => {
    let s = 0;
    form.produits.forEach(p => (p.lots || []).forEach(l => s += (l.sortie || 0)));
    return s;
});

// Cash payment helper (not stored in DB)
const montantRecu = ref(null);
const isEspece = computed(() => form.paiement === 'Éspèce');
const monnaie = computed(() => {
    const recu = parseFloat(montantRecu.value) || 0;
    if (recu <= 0) return null;
    return recu - aPayer.value;
});

// Reset montantRecu when switching away from cash
watch(() => form.paiement, () => { montantRecu.value = null; });

function fmt(v) {
    return new Intl.NumberFormat('fr-MA', {style: 'currency', currency: 'MAD'}).format(v || 0);
}

function productSubtotal(product) {
    return (product.lots || []).reduce((s, l) => s + (l.sortie || 0) * (l.prix_vente || 0), 0);
}

function increaseQuantity(ii, li) {
    const lot = form.produits[ii].lots[li];
    if (lot.sortie < lot.qte) lot.sortie++;
}

function decreaseQuantity(ii, li) {
    const lot = form.produits[ii].lots[li];
    lot.sortie--;
}

function removeProduct(i) {
    form.produits.splice(i, 1);
}

// Familles courantes : une allergie à la pénicilline concerne aussi l'amoxicilline, etc. (aide, pas une garantie).
const FAMILLES = {
    penicilline: ['penicilline', 'amoxicilline', 'ampicilline', 'cloxacilline', 'oxacilline', 'pivmecillinam', 'amoxil', 'augmentin', 'clamoxyl'],
    aspirine: ['aspirine', 'acide acetylsalicylique', 'aspegic', 'aspro', 'ibuprofene', 'diclofenac', 'ketoprofene', 'naproxene', 'voltarene', 'brufen', 'profenid'],
    ains: ['ibuprofene', 'diclofenac', 'ketoprofene', 'naproxene', 'piroxicam', 'voltarene', 'brufen', 'profenid'],
    sulfamide: ['sulfamethoxazole', 'cotrimoxazole', 'bactrim', 'sulfadiazine'],
    codeine: ['codeine', 'codoliprane', 'tramadol'],
};
const sansAccents = (t) => (t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

// Sécurité au comptoir : le produit rappelle-t-il une allergie déclarée par le patient ?
function allergieTouchee(product) {
    const texte = sansAccents(`${product.label} ${product.dci ?? ''}`);
    return (clientDwayno.value?.allergies ?? []).find(a => {
        const mot = sansAccents(a).trim();
        if (mot.length < 4) return false;
        const famille = Object.entries(FAMILLES).find(([cle]) => mot.includes(cle))?.[1] ?? [];
        return texte.includes(mot) || texte.includes(mot.slice(0, 6)) || famille.some(m => texte.includes(m));
    });
}

// Client reconnu après le scan des produits : on vérifie aussi le panier déjà rempli.
watch(clientDwayno, (c) => {
    if (!c?.allergies?.length) return;
    const touches = form.produits.filter(p => allergieTouchee(p)).map(p => p.label);
    if (touches.length) alert(`ATTENTION allergie déclarée (${c.allergies.join(', ')}) :\n${touches.join('\n')}`);
});

function onProductAdded(product) {
    const allergie = allergieTouchee(product);
    if (allergie && !confirm(`ATTENTION : le patient a déclaré une allergie « ${allergie} ».
${product.label}${product.dci ? ' (' + product.dci + ')' : ''}

Ajouter quand même ?`)) {
        return;
    }
    form.produits.push(product);
}

const venteGardee = ref('');
onMounted(demarrerEnvoi);

async function submit() {
    if (form.processing || form.produits.length === 0) return;
    form.montantPaye = aPayer.value;
    form.dwayno_client_id = clientDwayno.value?.id ?? null;
    form.dwayno_client = clientDwayno.value ? `${clientDwayno.value.prenom ?? ''} ${clientDwayno.value.nom ?? ''}`.trim() : null;
    form.bon_code = bonDwayno.value?.code ?? null;
    // Pas d'internet : la vente est gardée sur l'appareil et partira toute seule au retour de la connexion.
    if (!(await serveurJoignable())) {
        garderVente(form.data());
        venteGardee.value = `Vente de ${fmt(aPayer.value)} gardée sur l'appareil. Elle sera envoyée dès le retour d'internet.`;
        resetForm();
        setTimeout(() => (venteGardee.value = ''), 8000);
        return;
    }
    form.post(route('ventes.store'), {onSuccess: () => { form.prise_en_charge = null; calculPec.value = null; }});
}

function resetForm() {
    form.reset();
    form.produits = [];
    form.date = new Date();
    form.paiement = modes[0];
    form.remise = 0;
    form.montantPaye = 0;
    form.dateEcheance = null;
    form.prise_en_charge = null;
    calculPec.value = null;
    montantRecu.value = null;
    clientDwayno.value = null;
    bonDwayno.value = null;
    const defaultClient = allClients.value.find(c => c.id === 1) || allClients.value[0] || null;
    selectedClient.value = defaultClient;
    form.client_id = defaultClient ? defaultClient.id : null;
}
</script>

<template>
    <AppLayout title="Nouvelle Vente">
        <div class="py-6 px-3 sm:px-6 lg:px-8 max-w-[1400px] mx-auto pb-28 lg:pb-6" @keydown.enter.prevent="">
            <Breadcrumbs :pages="[
                {name: 'Ventes', href: route('ventes.index'), current: false},
                {name: 'Nouvelle Vente', href: route('ventes.create'), current: true}
            ]"/>

            <div v-if="form.errors.error" class="mt-4 rounded-lg bg-red-50 p-4 border border-red-200">
                <p class="text-sm text-red-700">{{ form.errors.error }}</p>
            </div>

            <!-- Caisse sans internet : état de la connexion et ventes qui attendent d'être envoyées -->
            <div v-if="!enLigne" class="mt-4 rounded-xl bg-amber-100 px-4 py-3 text-sm font-medium text-amber-950 ring-1 ring-amber-300">
                Pas de connexion internet. Vous pouvez continuer à vendre : les ventes sont gardées sur l'appareil.
                Ne fermez pas cette page.
            </div>
            <div v-if="venteGardee" class="mt-3 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900 ring-1 ring-emerald-300">
                {{ venteGardee }}
            </div>
            <div v-if="enAttente.length" class="mt-3 rounded-xl bg-white px-4 py-3 text-sm text-gray-900 ring-1 ring-gray-200">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-semibold">{{ enAttente.length }} vente{{ enAttente.length > 1 ? 's' : '' }} en attente d'envoi</span>
                    <button type="button" @click="envoyerEnAttente" :disabled="envoiEnCours"
                            class="min-h-[40px] rounded-lg bg-slate-800 px-3 text-sm font-semibold text-white disabled:opacity-50">
                        {{ envoiEnCours ? 'Envoi…' : 'Envoyer maintenant' }}
                    </button>
                </div>
                <ul v-if="enAttente.some(v => v.erreur)" class="mt-2 space-y-1">
                    <li v-for="v in enAttente.filter(v => v.erreur)" :key="v.cle" class="flex flex-wrap items-center gap-2 rounded-lg bg-red-50 px-3 py-2 text-red-900">
                        <span class="flex-1">Vente du {{ new Date(v.quand).toLocaleString('fr-FR') }} refusée : {{ v.erreur }}</span>
                        <button type="button" class="min-h-[40px] rounded-lg bg-white px-3 font-semibold ring-1 ring-red-300"
                                @click="oublierVente(v.cle)">Retirer</button>
                    </li>
                </ul>
            </div>

            <!-- Téléphone : d'abord le scan et le panier, puis le client et le paiement ; total et validation en bas d'écran -->
            <div class="mt-4 flex flex-col gap-4 lg:grid lg:grid-cols-12 lg:gap-6">
                <!-- ===== LEFT: CART ===== -->
                <div class="order-2 lg:order-1 lg:col-span-5 xl:col-span-4 lg:mt-0">
                    <div class="lg:sticky lg:top-24 space-y-4">
                        <!-- Order details -->
                        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 space-y-3">
                            <div class="flex items-center justify-between">
                                <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Détails de la vente</h3>
                                <span class="text-sm font-bold text-indigo-600 tabular-nums">N° {{ form.n_facture }}</span>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Client</label>
                                <AutoComplete
                                    v-model="selectedClient"
                                    :suggestions="clientSuggestions"
                                    @complete="searchClients"
                                    @item-select="onClientSelect"
                                    optionLabel="nom"
                                    placeholder="Rechercher un client..."
                                    class="w-full"
                                    size="small"
                                    dropdown
                                    forceSelection
                                    :pt="{
                                        root: { class: 'w-full' },
                                        pcInputText: { root: { class: 'w-full' } }
                                    }"
                                >
                                    <template #option="{ option }">
                                        <div class="flex items-center justify-between gap-3 py-0.5">
                                            <span class="text-sm font-medium text-gray-900 truncate">{{ option.nom }}</span>
                                            <span v-if="option.tel" class="text-xs text-gray-400 font-mono">{{ option.tel }}</span>
                                        </div>
                                    </template>
                                    <template #empty>
                                        <div class="px-4 py-2 text-sm text-gray-400 text-center">Aucun client trouvé</div>
                                    </template>
                                </AutoComplete>
                            </div>
                            <ClientDwayno ref="carteDwayno" v-model:client="clientDwayno" v-model:bon="bonDwayno"/>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">Date</label>
                                    <DatePicker v-model="form.date" dateFormat="yy-mm-dd" class="w-full" size="small"/>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">Échéance</label>
                                    <DatePicker v-model="form.dateEcheance" dateFormat="yy-mm-dd" class="w-full" size="small"/>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">Paiement</label>
                                    <Select :options="modes" v-model="form.paiement" class="w-full" size="small"/>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">Remise (%)</label>
                                    <InputText v-model.number="form.remise" type="number" min="0" max="100" placeholder="0" class="w-full" size="small"/>
                                </div>
                            </div>
                        </div>

                        <PriseEnChargeVente v-if="!estPara" v-model="form.prise_en_charge" v-model:calcul="calculPec"
                                            :produits="form.produits" :client="selectedClient"/>

                        <!-- Totals -->
                        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                            <div class="p-4 space-y-2">
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-500">Sous-total</span>
                                    <span class="font-medium tabular-nums text-gray-700">{{ fmt(subtotal) }}</span>
                                </div>
                                <div v-if="(form.remise || 0) > 0" class="flex justify-between text-sm">
                                    <span class="text-gray-500">Remise ({{ form.remise }}%)</span>
                                    <span class="font-medium tabular-nums text-red-500">- {{ fmt(discountAmount) }}</span>
                                </div>
                                <div v-if="bonMontant > 0" class="flex justify-between text-sm">
                                    <span class="text-gray-500">Bon fidélité {{ bonDwayno.code }}</span>
                                    <span class="font-medium tabular-nums text-red-500">- {{ fmt(bonMontant) }}</span>
                                </div>
                            </div>
                            <div class="bg-slate-800 px-4 py-4">
                                <div class="flex items-center justify-between">
                                    <span class="text-sm font-medium text-slate-300">Total</span>
                                    <span class="text-2xl font-bold tabular-nums text-white">{{ fmt(total) }}</span>
                                </div>
                                <template v-if="partOrganisme > 0">
                                    <div class="mt-2 flex items-center justify-between text-sm text-slate-200">
                                        <span>Part organisme (tiers payant)</span>
                                        <span class="tabular-nums">- {{ fmt(partOrganisme) }}</span>
                                    </div>
                                    <div class="mt-1 flex items-center justify-between">
                                        <span class="text-sm font-semibold text-white">À payer par le patient</span>
                                        <span class="text-xl font-bold tabular-nums text-emerald-300">{{ fmt(aPayer) }}</span>
                                    </div>
                                </template>
                            </div>

                            <!-- Cash payment: amount received & change -->
                            <Transition
                                enter-active-class="transition ease-out duration-200"
                                enter-from-class="opacity-0 -translate-y-2"
                                enter-to-class="opacity-100 translate-y-0"
                                leave-active-class="transition ease-in duration-150"
                                leave-from-class="opacity-100 translate-y-0"
                                leave-to-class="opacity-0 -translate-y-2"
                            >
                                <div v-if="isEspece" class="border-t border-gray-200 bg-gradient-to-b from-amber-50 to-orange-50 p-4 space-y-3">
                                    <div class="flex items-center gap-2">
                                        <svg class="w-4 h-4 text-amber-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z"/>
                                        </svg>
                                        <span class="text-xs font-semibold text-amber-700 uppercase tracking-wider">Calcul monnaie</span>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-amber-800 mb-1">Montant reçu du client</label>
                                        <div class="relative">
                                            <input v-model.number="montantRecu" type="number" step="0.01" min="0"
                                                   class="block w-full rounded-lg border-amber-300 bg-white shadow-sm focus:border-amber-500 focus:ring-amber-500 text-sm py-2 pl-3 pr-12 tabular-nums font-semibold"
                                                   placeholder="0.00">
                                            <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                                <span class="text-amber-400 text-xs font-medium">Dhs</span>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- Change display -->
                                    <div v-if="monnaie !== null"
                                         class="rounded-lg p-3 text-center transition-all"
                                         :class="monnaie >= 0 ? 'bg-emerald-100 border border-emerald-200' : 'bg-red-100 border border-red-200'">
                                        <p class="text-xs font-medium mb-0.5" :class="monnaie >= 0 ? 'text-emerald-600' : 'text-red-600'">
                                            {{ monnaie >= 0 ? 'Monnaie à rendre' : 'Montant insuffisant' }}
                                        </p>
                                        <p class="text-2xl font-bold tabular-nums" :class="monnaie >= 0 ? 'text-emerald-700' : 'text-red-700'">
                                            {{ fmt(Math.abs(monnaie)) }}
                                        </p>
                                    </div>
                                </div>
                            </Transition>
                        </div>

                        <!-- Actions -->
                        <div class="flex gap-3">
                            <button type="button" @click="resetForm"
                                    class="flex-1 text-center rounded-xl px-4 py-3 text-sm font-semibold text-gray-700 bg-white shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                                Réinitialiser
                            </button>
                            <button type="button" @click="submit" :disabled="form.processing || form.produits.length === 0"
                                    class="flex-[2] rounded-xl px-4 py-3 text-sm font-semibold text-white bg-emerald-600 shadow-sm hover:bg-emerald-500 disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
                                {{ form.processing ? 'Traitement...' : 'Valider la vente' }}
                            </button>
                        </div>
                    </div>
                </div>
                <!-- ===== RIGHT: SIDEBAR ===== -->
                <div class="order-1 lg:order-2 lg:col-span-7 xl:col-span-8 space-y-4">
                    <!-- Barcode Scanner + Product search -->
                    <BarcodeScanner :produits="form.produits" @carte="(c) => carteDwayno?.chercher(c)" @added="onProductAdded" @updated="() => {}" @removed="() => {}"/>

                    <!-- Cart header -->
                    <div class="flex items-center justify-between">
                        <h2 class="text-lg font-bold text-gray-900">
                            Panier
                            <span v-if="totalArticles > 0" class="ml-2 inline-flex items-center rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-medium text-indigo-700">
                                {{ totalArticles }} article{{ totalArticles > 1 ? 's' : '' }} &middot; {{ totalUnites }} unité{{ totalUnites > 1 ? 's' : '' }}
                            </span>
                        </h2>
                    </div>

                    <!-- Empty cart -->
                    <div v-if="form.produits.length === 0" class="bg-white rounded-xl shadow-sm border-2 border-dashed border-gray-300 p-12 text-center">
                        <svg class="mx-auto h-12 w-12 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z"/>
                        </svg>
                        <p class="mt-3 text-sm text-gray-500">Recherchez et ajoutez des produits</p>
                    </div>

                    <!-- Cart items -->
                    <div v-for="(item, ii) in form.produits" :key="item.id" class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                        <!-- Product header -->
                        <div class="flex items-center justify-between px-4 py-2.5 bg-gradient-to-r from-slate-50 to-gray-50 border-b border-gray-200">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="flex-shrink-0 w-8 h-8 rounded-lg bg-indigo-100 flex items-center justify-center">
                                    <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-sm font-semibold text-gray-900 truncate">{{ item.label }}</h3>
                                    <p v-if="item.barcode" class="text-xs text-gray-400 font-mono">{{ item.barcode }}</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-3 flex-shrink-0">
                                <span class="text-sm font-bold text-indigo-600 tabular-nums">{{ fmt(productSubtotal(item)) }}</span>
                                <button type="button" @click="removeProduct(ii)" aria-label="Retirer" class="w-10 h-10 lg:w-7 lg:h-7 flex items-center justify-center rounded-md text-gray-400 hover:text-red-600 hover:bg-red-50 transition-colors">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                        </div>
                        <!-- Lots -->
                        <div class="divide-y divide-gray-100">
                            <div v-for="(lot, li) in item.lots" :key="li" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-2.5 hover:bg-gray-50/50">
                                <div class="basis-full sm:basis-0 flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-mono text-xs font-medium text-gray-700">{{ lot.n_lot }}</span>
                                        <span class="text-xs text-gray-400">&middot;</span>
                                        <span class="text-xs text-gray-500 tabular-nums">{{ fmt(lot.prix_vente || 0) }}</span>
                                        <span class="text-xs text-gray-400">&middot;</span>
                                        <span class="text-xs tabular-nums" :class="lot.qte <= 5 ? 'text-red-500 font-medium' : 'text-gray-400'">{{ lot.qte }} en stock</span>
                                        <template v-if="lot.expirationDate">
                                            <span class="text-xs text-gray-400">&middot;</span>
                                            <span class="text-xs text-gray-400">Exp: {{ lot.expirationDate?.substring?.(0, 10) ?? lot.expirationDate }}</span>
                                        </template>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1 flex-shrink-0">
                                    <button type="button" @click="decreaseQuantity(ii, li)" aria-label="Moins" class="w-10 h-10 lg:w-7 lg:h-7 flex items-center justify-center rounded-md border border-gray-200 bg-white hover:bg-gray-50 text-gray-500">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M20 12H4"/></svg>
                                    </button>
                                    <input type="number" v-model.number="lot.sortie" :max="lot.qte" inputmode="numeric" class="w-16 h-10 lg:h-auto text-center rounded-md border-gray-200 py-1 text-sm font-semibold tabular-nums focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500" :class="lot.sortie < 0 ? 'text-red-600' : ''"/>
                                    <button type="button" @click="increaseQuantity(ii, li)" :class="{'opacity-30 cursor-not-allowed': lot.sortie >= lot.qte}" aria-label="Plus" class="w-10 h-10 lg:w-7 lg:h-7 flex items-center justify-center rounded-md border border-gray-200 bg-white hover:bg-gray-50 text-gray-500">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                    </button>
                                </div>
                                <div class="ml-auto w-24 text-right flex-shrink-0">
                                    <span class="text-sm font-semibold tabular-nums" :class="(lot.sortie || 0) > 0 ? 'text-gray-900' : 'text-gray-300'">{{ fmt((lot.sortie || 0) * (lot.prix_vente || 0)) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Téléphone : total et validation toujours visibles -->
            <div class="lg:hidden au-dessus-onglets fixed inset-x-0 z-30 border-t border-gray-200 bg-white px-3 py-2.5 shadow-[0_-4px_12px_rgba(0,0,0,0.08)]">
                <div class="mx-auto flex max-w-[1400px] items-center gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-gray-500">{{ totalArticles }} article{{ totalArticles > 1 ? 's' : '' }} &middot; {{ totalUnites }} unité{{ totalUnites > 1 ? 's' : '' }}</p>
                        <p class="text-xl font-bold tabular-nums text-gray-900">{{ fmt(aPayer) }}
                            <span v-if="partOrganisme > 0" class="text-xs font-medium text-gray-600">à payer (total {{ fmt(total) }})</span>
                        </p>
                    </div>
                    <button type="button" @click="submit" :disabled="form.processing || form.produits.length === 0"
                            class="min-h-[48px] rounded-xl bg-emerald-600 px-5 text-sm font-semibold text-white disabled:opacity-40">
                        {{ form.processing ? 'Traitement...' : 'Valider la vente' }}
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
