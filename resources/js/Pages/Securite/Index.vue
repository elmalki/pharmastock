<script setup>
// Sécurité de l'officine : double authentification des comptes, protections en place, journal des connexions et documents.
import {computed} from 'vue';
import {Link, router} from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    comptes: Array,
    journal: Array,
    libelles: Object,
    filtre: String,
    echecs24h: Number,
    regles: Object,
});

const sansDoubleAuth = computed(() => props.comptes.filter(c => c.exigee && !c.double_auth));
const dateFr = (d) => d ? new Date(d).toLocaleString('fr-FR', {dateStyle: 'short', timeStyle: 'short'}) : '';
const ECHECS = ['connexion_echec', 'double_auth_echec', 'app_chef_echec', 'blocage'];
const detail = (j) => {
    const d = j.details || {};
    if (j.evenement === 'document') return (d.type === 'bordereau' ? 'Bordereau ' + d.numero : 'Relevé de la vente ' + d.vente);
    return d.email || (d.appareil ? 'Appareil : ' + d.appareil : '') || (d.app === 'chef' ? 'Application du chef' : '');
};
const filtrer = (e) => router.get(route('securite.index'), e ? {evenement: e} : {}, {preserveState: true, preserveScroll: true});

const protections = computed(() => [
    ['Données des patients chiffrées en base (téléphone, CIN, immatriculation, code FSE, nom sur les dossiers AMO)', true],
    ['Double authentification obligatoire pour le titulaire et les pharmaciens', props.regles.double_auth_obligatoire],
    ['Connexion chiffrée (HTTPS)', props.regles.https],
    ['Session chiffrée', props.regles.session_chiffree],
    ['Mots de passe stockés hachés, 5 essais par minute au plus', true],
    ['Nom du patient jamais envoyé dans les notifications du téléphone', true],
    ['Journal des connexions et des documents patients (' + props.regles.journal_jours + ' jours)', true],
    ['Sauvegarde de la base chaque nuit (30 jours)', true],
]);
</script>

<template>
    <AppLayout title="Sécurité">
        <div class="mx-auto max-w-5xl space-y-5 px-3 py-6 sm:px-6">
            <div>
                <h1 class="text-xl font-bold text-gray-900">Sécurité de l'officine</h1>
                <p class="mt-1 text-sm text-gray-700">Qui a accès, comment, et ce qui protège les données des patients.</p>
            </div>

            <!-- Alerte : comptes sans double authentification -->
            <div v-if="sansDoubleAuth.length" class="rounded-xl bg-red-50 p-4 text-sm text-red-900 ring-1 ring-red-300">
                <b>{{ sansDoubleAuth.length }} compte(s) sans double authentification :</b>
                {{ sansDoubleAuth.map(c => c.nom).join(', ') }}.
                Chaque personne l'active depuis son profil (application Google Authenticator ou équivalent).
            </div>
            <div v-if="echecs24h" class="rounded-xl bg-amber-50 p-4 text-sm text-amber-950 ring-1 ring-amber-300">
                <b>{{ echecs24h }}</b> échec(s) de connexion ces dernières 24 heures.
                <button type="button" class="ml-1 min-h-[40px] font-semibold underline" @click="filtrer('connexion_echec')">Voir</button>
            </div>

            <!-- Comptes -->
            <section class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold text-gray-900">Comptes et double authentification</h2>
                    <Link :href="route('profile.show')" class="inline-flex min-h-[40px] items-center rounded-lg bg-slate-800 px-4 text-sm font-semibold text-white">
                        Ma double authentification
                    </Link>
                </div>
                <ul class="mt-3 divide-y divide-gray-100">
                    <li v-for="c in comptes" :key="c.id" class="flex flex-wrap items-center justify-between gap-2 py-3">
                        <div class="min-w-0">
                            <p class="font-medium text-gray-900">{{ c.nom }}</p>
                            <p class="truncate text-xs text-gray-600">{{ c.email }} · {{ c.role || 'sans rôle' }}</p>
                        </div>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold"
                              :class="c.double_auth ? 'bg-emerald-100 text-emerald-950' : (c.exigee ? 'bg-red-100 text-red-900' : 'bg-gray-100 text-gray-800')">
                            {{ c.double_auth ? 'Double authentification active' : (c.exigee ? 'À activer (obligatoire)' : 'Non activée') }}
                        </span>
                    </li>
                </ul>
            </section>

            <!-- Protections -->
            <section class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <h2 class="font-semibold text-gray-900">Protections en place</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    <li v-for="[texte, ok] in protections" :key="texte" class="flex gap-2">
                        <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                              :class="ok ? 'bg-emerald-600 text-white' : 'bg-red-600 text-white'">{{ ok ? '✓' : '!' }}</span>
                        <span class="text-gray-800">{{ texte }}</span>
                    </li>
                </ul>
            </section>

            <!-- Journal -->
            <section class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                <h2 class="font-semibold text-gray-900">Journal</h2>
                <div class="mt-3 flex gap-2 overflow-x-auto pb-1">
                    <button type="button" @click="filtrer(null)"
                            class="min-h-[40px] shrink-0 rounded-full px-4 text-sm font-semibold ring-1"
                            :class="!filtre ? 'bg-slate-800 text-white ring-slate-800' : 'bg-white text-gray-800 ring-gray-300'">Tout</button>
                    <button v-for="(l, k) in libelles" :key="k" type="button" @click="filtrer(k)"
                            class="min-h-[40px] shrink-0 rounded-full px-4 text-sm font-semibold ring-1"
                            :class="filtre === k ? 'bg-slate-800 text-white ring-slate-800' : 'bg-white text-gray-800 ring-gray-300'">{{ l }}</button>
                </div>
                <p v-if="!journal.length" class="mt-4 text-sm text-gray-600">Rien pour l'instant.</p>
                <ul class="mt-3 divide-y divide-gray-100">
                    <li v-for="j in journal" :key="j.id" class="py-3 text-sm">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                            <p class="font-semibold" :class="ECHECS.includes(j.evenement) ? 'text-red-800' : 'text-gray-900'">{{ j.libelle }}</p>
                            <p class="text-xs tabular-nums text-gray-600">{{ dateFr(j.date) }}</p>
                        </div>
                        <p class="text-gray-700">{{ j.user || 'Compte inconnu' }}<span v-if="detail(j)"> · {{ detail(j) }}</span></p>
                        <p class="text-xs text-gray-500">{{ j.ip }}<span v-if="j.appareil"> · {{ j.appareil }}</span></p>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
