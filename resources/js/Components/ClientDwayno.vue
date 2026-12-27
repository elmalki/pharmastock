<script setup>
// Client reconnu par Dwayno : carte (QR ou code-barres) scannée, ou numéro de téléphone tapé. Le client n'apporte rien d'autre.
// Pharmacie : allergies affichées, vente ajoutée à son relevé mutuelle. Parapharmacie : points et bons.
import {computed, ref} from 'vue';
import {usePage} from '@inertiajs/vue3';

const client = defineModel('client', {default: null});
const bon = defineModel('bon', {default: null}); // {code, valeur_dh} appliqué à la vente (parapharmacie)

const page = usePage();
const para = computed(() => page.props.officine?.para);
const actif = computed(() => page.props.officine?.dwayno);

const code = ref('');
const erreur = ref('');
const chargement = ref(false);

const AZERTY = {'&': '1', 'é': '2', '"': '3', "'": '4', '(': '5', '-': '6', 'è': '7', '_': '8', 'ç': '9', 'à': '0'};
const corriger = (c) => (/\d/.test(c) || !/^[&é"'(\-è_çà\s]+$/.test(c) ? c : [...c].map((x) => AZERTY[x] ?? x).join(''));

async function chercher(e) {
    const valeur = corriger((e?.target?.value ?? code.value).trim());
    if (!valeur) return;
    chargement.value = true;
    erreur.value = '';
    try {
        client.value = (await axios.get('/api/dwayno/client', {params: {code: valeur}})).data;
        bon.value = null;
        code.value = '';
    } catch (err) {
        erreur.value = err.response?.data?.message ?? 'Lfarmaçien Patients ne répond pas.';
    } finally {
        chargement.value = false;
    }
}

defineExpose({chercher: (valeur) => chercher({target: {value: valeur}})});

function retirer() {
    client.value = null;
    bon.value = null;
    erreur.value = '';
}

const peutConvertir = computed(() => para.value && client.value?.fidelite?.accord && client.value.fidelite.solde >= client.value.fidelite.seuil_points);
async function convertir() {
    chargement.value = true;
    erreur.value = '';
    try {
        const r = (await axios.post('/api/dwayno/bons', {client_id: client.value.id})).data;
        client.value.fidelite.solde = r.solde;
        client.value.fidelite.bons.push(r.bon);
        bon.value = r.bon;
    } catch (err) {
        erreur.value = err.response?.data?.message ?? 'Conversion impossible.';
    } finally {
        chargement.value = false;
    }
}
</script>

<template>
    <div v-if="actif" class="rounded-xl border p-3 space-y-2" :class="client ? 'border-emerald-200 bg-emerald-50/40' : 'border-gray-200 bg-white'">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">Client (Lfarmaçien Patients)</span>
            <button v-if="client" type="button" class="text-xs text-gray-500 underline" @click="retirer">Retirer</button>
        </div>

        <template v-if="!client">
            <input v-model="code" type="text" autocomplete="off"
                   class="block w-full rounded-lg border-gray-300 text-sm focus:border-emerald-500 focus:ring-emerald-500"
                   :placeholder="para ? 'Scanner la carte ou taper le téléphone (points)' : 'Scanner la carte ou taper le téléphone'"
                   @keydown.enter.prevent.stop="chercher">
            <p v-if="chargement" class="text-xs text-gray-500">Recherche…</p>
        </template>

        <template v-else>
            <div class="flex items-center gap-2">
                <div class="flex h-9 w-9 items-center justify-center rounded-full bg-emerald-600 text-sm font-bold text-white">{{ client.prenom?.[0] }}</div>
                <div class="min-w-0">
                    <div class="text-sm font-semibold text-gray-900">{{ client.prenom }} {{ client.nom }}</div>
                    <div class="text-xs text-gray-500 font-mono">{{ client.telephone }}</div>
                </div>
            </div>

            <!-- Pharmacie : sécurité et relevé -->
            <template v-if="!para">
                <div v-if="client.allergies?.length" class="rounded-lg border-2 border-red-500 bg-red-50 px-3 py-2 text-sm font-semibold text-red-800">
                    Allergies : {{ client.allergies.join(', ') }}
                </div>
                <p class="text-xs" :class="client.releve ? 'text-emerald-700' : 'text-gray-500'">
                    {{ client.releve ? 'La vente sera ajoutée à son relevé mutuelle.' : 'Client sans dossier suivi : pas de relevé mutuelle.' }}
                </p>
            </template>

            <!-- Parapharmacie : points et bons -->
            <template v-else>
                <p v-if="!client.fidelite?.accord" class="text-xs text-gray-500">N'a pas accepté le programme de fidélité : pas de points.</p>
                <template v-else>
                    <div class="flex items-baseline gap-2">
                        <span class="text-2xl font-bold text-emerald-700 tabular-nums">{{ client.fidelite.solde }}</span>
                        <span class="text-xs text-gray-500">points · palier {{ client.fidelite.palier }} · {{ client.fidelite.seuil_points }} pts = bon de {{ client.fidelite.valeur_bon }} DH</span>
                    </div>
                    <div v-for="b in client.fidelite.bons" :key="b.code" class="flex items-center justify-between rounded-lg bg-white px-2 py-1.5 text-sm ring-1 ring-emerald-200">
                        <span><span class="font-mono font-semibold">{{ b.code }}</span> · {{ b.valeur_dh }} DH</span>
                        <button v-if="bon?.code !== b.code" type="button" class="rounded-md bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white" @click="bon = b">Utiliser</button>
                        <button v-else type="button" class="text-xs text-gray-500 underline" @click="bon = null">Ne pas utiliser</button>
                    </div>
                    <button v-if="peutConvertir" type="button" :disabled="chargement"
                            class="w-full rounded-lg border border-emerald-600 px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-50"
                            @click="convertir">
                        Transformer {{ client.fidelite.seuil_points }} points en bon de {{ client.fidelite.valeur_bon }} DH
                    </button>
                </template>
            </template>
        </template>

        <p v-if="erreur" class="text-xs font-medium text-red-600">{{ erreur }}</p>
    </div>
</template>
