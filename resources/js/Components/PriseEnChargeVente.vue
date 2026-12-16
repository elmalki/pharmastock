<script setup>
// Prise en charge AMO / mutuelle au comptoir : organisme, patient, médecin, code de la feuille de soins électronique.
// Le serveur calcule la part de l'organisme ; ici on affiche un aperçu (il fait foi à l'enregistrement).
import {computed, onMounted, ref, watch} from 'vue';
import ScanCamera from '@/Components/ScanCamera.vue';

const props = defineProps({
    produits: {type: Array, default: () => []},
    client: {type: Object, default: null},
});
const modele = defineModel({type: Object, default: null}); // données envoyées avec la vente, ou null
const calcul = defineModel('calcul', {type: Object, default: null}); // aperçu {part_organisme, part_patient, tiers_payant…}

const ouvert = ref(false);
const organismes = ref([]);
const erreur = ref('');
const enCalcul = ref(false);
const pec = ref(vide());

function vide() {
    return {organisme_id: null, taux: null, patient_nom: '', immatriculation: '', cin: '', beneficiaire: 'assure',
        medecin_nom: '', medecin_inpe: '', date_ordonnance: '', code_fse: ''};
}

onMounted(async () => {
    try {
        organismes.value = (await axios.get('/api/organismes', {timeout: 8000})).data;
        localStorage.setItem('ps_organismes', JSON.stringify(organismes.value));
    } catch {
        organismes.value = JSON.parse(localStorage.getItem('ps_organismes') || '[]');
    }
});

const organisme = computed(() => organismes.value.find(o => o.id === pec.value.organisme_id) ?? null);

function choisir(o) {
    pec.value.organisme_id = o.id;
    pec.value.taux = o.taux;
    const c = props.client;
    if (c && c.id !== 1) {
        pec.value.patient_nom ||= c.nom;
        if (c.organisme_id === o.id) {
            pec.value.immatriculation ||= c.immatriculation ?? '';
            pec.value.cin ||= c.cin ?? '';
            pec.value.beneficiaire = c.beneficiaire || 'assure';
        }
    }
}

function retirer() {
    pec.value = vide();
    calcul.value = null;
    ouvert.value = false;
}

function lireFse(c) {
    pec.value.code_fse = (c.brut || '').slice(0, 255);
}

// Client choisi avec un organisme connu : on ouvre la prise en charge toute prête.
watch(() => props.client, (c) => {
    if (c?.organisme_id && !pec.value.organisme_id) {
        const o = organismes.value.find(x => x.id === c.organisme_id);
        if (o) { ouvert.value = true; choisir(o); }
    }
});

const lignes = computed(() => props.produits.flatMap(p => (p.lots || [])
    .filter(l => (l.sortie || 0) > 0)
    .map(l => ({produit_id: p.id, qte: l.sortie, prix: l.prix_vente || 0}))));

let minuterie = null;
watch([lignes, () => pec.value.organisme_id, () => pec.value.taux], () => {
    clearTimeout(minuterie);
    minuterie = setTimeout(recalculer, 300);
}, {deep: true});

async function recalculer() {
    erreur.value = '';
    if (!pec.value.organisme_id) { calcul.value = null; return; }
    if (!lignes.value.length) { calcul.value = null; return; }
    enCalcul.value = true;
    try {
        calcul.value = (await axios.post('/api/tiers-payant/calcul', {
            organisme_id: pec.value.organisme_id, taux: pec.value.taux, lignes: lignes.value,
        }, {timeout: 8000})).data;
    } catch {
        calcul.value = null;
        erreur.value = "Calcul indisponible sans internet : il sera fait à l'envoi de la vente.";
    } finally {
        enCalcul.value = false;
    }
}

watch(pec, (v) => {
    modele.value = v.organisme_id ? {...v, taux: v.taux === '' ? null : v.taux} : null;
}, {deep: true});

// La vente a été validée ou réinitialisée : le parent remet le modèle à null.
watch(modele, (v) => { if (v === null && pec.value.organisme_id) retirer(); });

const fmt = (v) => new Intl.NumberFormat('fr-MA', {style: 'currency', currency: 'MAD'}).format(v || 0);
const champ = 'block w-full min-h-[40px] rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200">
        <button type="button" class="flex w-full min-h-[48px] items-center justify-between gap-2 px-4 py-3 text-left"
                @click="ouvert = !ouvert">
            <span>
                <span class="block text-xs font-semibold uppercase tracking-wider text-gray-500">AMO / mutuelle</span>
                <span class="block text-sm font-medium text-gray-900">
                    {{ organisme ? organisme.nom : 'Sans prise en charge' }}
                    <span v-if="calcul && organisme" class="text-emerald-700">· {{ fmt(calcul.part_organisme) }}</span>
                </span>
            </span>
            <span class="text-gray-500 text-lg" aria-hidden="true">{{ ouvert ? '−' : '+' }}</span>
        </button>

        <div v-if="ouvert" class="space-y-3 border-t border-gray-100 px-4 pb-4 pt-3">
            <div class="flex flex-wrap gap-2">
                <button v-for="o in organismes" :key="o.id" type="button" @click="choisir(o)"
                        class="min-h-[40px] rounded-lg px-3 text-sm font-medium ring-1"
                        :class="o.id === pec.organisme_id ? 'bg-indigo-600 text-white ring-indigo-600' : 'bg-white text-gray-800 ring-gray-300'">
                    {{ o.nom }}
                </button>
                <p v-if="!organismes.length" class="text-sm text-gray-600">Aucun organisme : ajoutez-les dans « Tiers payant ».</p>
            </div>

            <template v-if="organisme">
                <p class="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-700">
                    {{ organisme.tiers_payant ? 'Tiers payant : le patient ne paie que sa part, la pharmacie facture le reste à l’organisme.'
                        : 'Le patient paie tout et se fait rembourser avec sa feuille de soins (relevé imprimable après la vente).' }}
                </p>
                <div class="grid grid-cols-2 gap-3">
                    <label class="col-span-2 text-xs font-medium text-gray-600">Patient
                        <input v-model="pec.patient_nom" :class="champ" maxlength="120">
                    </label>
                    <label class="text-xs font-medium text-gray-600">Immatriculation
                        <input v-model="pec.immatriculation" :class="champ" maxlength="40" inputmode="numeric">
                    </label>
                    <label class="text-xs font-medium text-gray-600">CIN
                        <input v-model="pec.cin" :class="champ" maxlength="20">
                    </label>
                    <label class="text-xs font-medium text-gray-600">Bénéficiaire
                        <select v-model="pec.beneficiaire" :class="champ">
                            <option value="assure">Assuré</option>
                            <option value="conjoint">Conjoint</option>
                            <option value="enfant">Enfant</option>
                        </select>
                    </label>
                    <label class="text-xs font-medium text-gray-600">Taux (%)
                        <input v-model.number="pec.taux" type="number" min="0" max="100" step="1" :class="champ">
                    </label>
                    <label class="col-span-2 text-xs font-medium text-gray-600">Médecin prescripteur
                        <input v-model="pec.medecin_nom" :class="champ" maxlength="120">
                    </label>
                    <label class="text-xs font-medium text-gray-600">INPE médecin
                        <input v-model="pec.medecin_inpe" :class="champ" maxlength="30" inputmode="numeric">
                    </label>
                    <label class="text-xs font-medium text-gray-600">Date ordonnance
                        <input v-model="pec.date_ordonnance" type="date" :class="champ">
                    </label>
                    <label class="col-span-2 text-xs font-medium text-gray-600">Code feuille de soins électronique (QR)
                        <input v-model="pec.code_fse" :class="champ" maxlength="255" placeholder="Scanner ou saisir le code">
                    </label>
                </div>
                <ScanCamera titre="Scanner le QR de la feuille de soins" :formats="['qr_code']" @code="lireFse"/>

                <div v-if="calcul" class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-950 ring-1 ring-emerald-200">
                    <div class="flex justify-between"><span>Base remboursable</span><span class="tabular-nums">{{ fmt(calcul.montant_remboursable) }}</span></div>
                    <div class="flex justify-between font-semibold"><span>Part organisme ({{ calcul.taux }} %)</span><span class="tabular-nums">{{ fmt(calcul.part_organisme) }}</span></div>
                    <p v-if="calcul.lignes.some(l => !l.couvert)" class="mt-1 text-xs text-emerald-900">
                        Non remboursable : {{ calcul.lignes.filter(l => !l.couvert).map(l => l.designation).join(', ') }}
                    </p>
                </div>
                <p v-else-if="enCalcul" class="text-xs text-gray-600">Calcul…</p>
                <p v-if="erreur" class="rounded-lg bg-amber-100 px-3 py-2 text-xs font-medium text-amber-950">{{ erreur }}</p>

                <button type="button" @click="retirer" class="min-h-[40px] text-sm font-medium text-red-700 underline">
                    Retirer la prise en charge
                </button>
            </template>
        </div>
    </div>
</template>
