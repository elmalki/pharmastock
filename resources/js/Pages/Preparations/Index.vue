<script setup>
// Parapharmacie : la pharmacie envoie (via Dwayno) les produits de parapharmacie d'une ordonnance.
// On les prépare, le client est prévenu, puis il les paie ici, à la caisse de la parapharmacie.
import {onMounted, ref} from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import Breadcrumbs from '@/Components/Breadcrumbs.vue';

const liste = ref([]);
const chargement = ref(true);
const erreur = ref('');

async function charger() {
    chargement.value = true;
    erreur.value = '';
    try {
        liste.value = (await axios.get('/api/dwayno/preparations')).data.preparations ?? [];
    } catch (e) {
        erreur.value = e.response?.data?.message ?? 'Lfarmaçien Patients ne répond pas.';
    } finally {
        chargement.value = false;
    }
}

async function etape(p, nom) {
    try {
        const r = (await axios.post(`/api/dwayno/preparations/${p.id}`, {etape: nom})).data;
        if (nom === 'remise') liste.value = liste.value.filter(x => x.id !== p.id);
        else {
            p.statut = r.statut;
            p.prevenu = r.prevenu;
        }
    } catch (e) {
        erreur.value = e.response?.data?.message ?? 'Action impossible.';
    }
}

const date = (iso) => (iso ? new Date(iso).toLocaleString('fr-MA', {dateStyle: 'short', timeStyle: 'short'}) : '');
onMounted(charger);
</script>

<template>
    <AppLayout title="Préparations">
        <div class="py-6 px-4 sm:px-6 lg:px-8 max-w-5xl mx-auto space-y-4">
            <Breadcrumbs :pages="[{name: 'Préparations', href: route('preparations'), current: true}]"/>
            <div class="flex items-end justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">Préparations demandées par la pharmacie</h1>
                    <p class="text-sm text-gray-500">Produits de parapharmacie prescrits sur une ordonnance. Préparez-les : le client est prévenu, puis il les règle à votre caisse.</p>
                </div>
                <button type="button" class="rounded-lg border px-3 py-2 text-sm font-medium hover:bg-gray-50" @click="charger">Actualiser</button>
            </div>

            <p v-if="erreur" class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ erreur }}</p>
            <p v-if="chargement" class="text-sm text-gray-500">Chargement…</p>
            <div v-else-if="!liste.length" class="rounded-xl border-2 border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-500">
                Aucune préparation en attente.
            </div>

            <div v-for="p in liste" :key="p.id" class="rounded-xl border bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-full bg-violet-100 font-bold text-violet-700">{{ p.client.prenom?.[0] }}</div>
                    <div class="flex-1">
                        <div class="font-semibold text-gray-900">{{ p.client.prenom }} {{ p.client.nom }}</div>
                        <div class="text-xs text-gray-500">Envoyée le {{ date(p.envoyee_le) }}</div>
                    </div>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                          :class="p.statut === 'prete' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'">
                        {{ p.statut === 'prete' ? 'Prête, client prévenu' : 'À préparer' }}
                    </span>
                </div>
                <p class="mt-3 whitespace-pre-line rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-800">{{ p.produits }}</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button v-if="p.statut === 'a_preparer'" type="button" class="rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-500" @click="etape(p, 'prete')">
                        C'est prêt
                    </button>
                    <button type="button" class="rounded-lg border px-3 py-2 text-sm font-medium hover:bg-gray-50" @click="etape(p, 'remise')">Remis au client</button>
                </div>
                <p v-if="p.statut === 'prete' && p.prevenu === false" class="mt-2 text-xs text-gray-500">Pas de SMS automatique pour ce client : prévenez-le par téléphone ou WhatsApp.</p>
            </div>
        </div>
    </AppLayout>
</template>
