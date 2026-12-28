<script setup>
import {computed, onMounted, onUnmounted, ref, watch} from 'vue';
import {demarrerEnvoi} from '@/caisseHorsLigne.js';
import {Head, Link, router, usePage} from '@inertiajs/vue3';
import ApplicationMark from '@/Components/ApplicationMark.vue';
import Banner from '@/Components/Banner.vue';
import ValidationErrors from '@/Components/ValidationErrors.vue';

defineProps({title: String});

/*
 * Coquille de l'application :
 * - ordinateur (lg+) : menu latéral vert fixe, barre du haut avec le titre de la page ;
 * - téléphone : barre du haut compacte, barre d'onglets en bas (Accueil, Stock, Vendre, Ventes, Plus)
 *   et panneau « Plus » qui monte du bas avec tout le menu.
 */
const page = usePage();
const panneau = ref(false);      // panneau « Plus » (téléphone)
const compte = ref(false);       // menu du compte (ordinateur)

const user = computed(() => page.props.auth.user);
const role = computed(() => user.value.roles?.[0]?.name ?? '');
const initiales = computed(() => user.value.name.split(' ').map(m => m[0]).join('').slice(0, 2).toUpperCase());
const nbNotifs = computed(() => page.props.notifications?.length ?? 0);
const officine = computed(() => page.props.officine ?? {});

function can(permission) {
    return page.props.roles?.[0] === 'Administrateur' || page.props.permissions?.some(el => el == permission);
}

function actif(...motifs) {
    return motifs.some(p => route().current(p));
}

// Icônes Heroicons (outline 1.5)
const I = {
    accueil: 'm2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25',
    vendre: 'M12 4.5v15m7.5-7.5h-15',
    ventes: 'M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z',
    caisse: 'M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z',
    tiers: 'M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z',
    patients: 'M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z',
    prepa: 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25Z',
    produits: 'm21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9',
    calendrier: 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5',
    alerte: 'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z',
    destock: 'M20.25 7.5l-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5m6 4.125 2.25 2.25m0 0 2.25 2.25M12 13.875l2.25-2.25M12 13.875l-2.25 2.25M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z',
    inventaire: 'M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5Z',
    appro: 'M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12',
    recherche: 'm21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z',
    horloge: 'M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    tag: 'M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3Z M6 6h.008v.008H6V6Z',
    camion: 'M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12',
    clients: 'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z',
    cloche: 'M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0',
    plus: 'M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z',
    profil: 'M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z',
    sortie: 'M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9',
    fermer: 'M6 18 18 6M6 6l12 12',
    chevron: 'm19.5 8.25-7.5 7.5-7.5-7.5',
};

// Menu principal, par rubrique. « externe » : page d'un autre serveur (lien normal, pas Inertia).
const rubriques = computed(() => [
    {
        titre: 'Comptoir', liens: [
            {label: 'Nouvelle vente', route: 'ventes.create', actif: ['ventes.create'], icone: I.vendre},
            {label: 'Ventes', route: 'ventes.index', actif: ['ventes.index', 'ventes.show', 'ventes.edit'], icone: I.ventes},
            {label: 'Caisse', route: 'caisse.index', actif: ['caisse.*'], icone: I.caisse},
            {label: 'Tiers payant', route: 'tiers-payant.index', actif: ['tiers-payant.*'], icone: I.tiers, si: !officine.value.para},
            {label: 'Préparations', route: 'preparations', actif: ['preparations'], icone: I.prepa, si: officine.value.para && officine.value.dwayno},
            {label: 'Patients', route: 'patients', icone: I.patients, externe: true},
        ],
    },
    {
        titre: 'Stock', liens: [
            {label: 'Produits', route: 'produits.index', actif: ['produits.index', 'produits.show', 'produits.create', 'produits.edit'], icone: I.produits},
            {label: 'Péremptions', route: 'produits.peremption', actif: ['produits.peremption'], icone: I.calendrier},
            {label: 'Produits périmés', route: 'produits.perimes', actif: ['produits.perimes'], icone: I.alerte},
            {label: 'Destockages', route: 'destockages.index', actif: ['destockages.*'], icone: I.destock},
            {label: 'Inventaire initial', route: 'inventaire.index', actif: ['inventaire.*'], icone: I.inventaire},
        ],
    },
    {
        titre: 'Achats', liens: [
            {label: 'Approvisionnements', route: 'commandes.index', actif: ['commandes.index', 'commandes.show', 'commandes.create', 'commandes.edit'], icone: I.appro},
            {label: 'Recherche multicritères', route: 'commandes.search', actif: ['commandes.search'], icone: I.recherche},
            {label: 'Échéances fournisseur', route: 'echeances', actif: ['echeances'], icone: I.horloge},
        ],
    },
    {
        titre: 'Paramétrage', liens: [
            {label: 'Catégories', route: 'categories.index', actif: ['categories.*'], icone: I.tag},
            {label: 'Fournisseurs', route: 'fournisseurs.index', actif: ['fournisseurs.*'], icone: I.camion},
            {label: 'Clients', route: 'clients.index', actif: ['clients.*'], icone: I.clients},
        ],
    },
].map(r => ({...r, liens: r.liens.filter(l => l.si !== false)})));

const liensCompte = computed(() => [
    {label: 'Profil', route: 'profile.show', icone: I.profil},
    {label: 'Sécurité', route: 'securite.index', icone: I.tiers, si: ['Administrateur', 'Pharmacien'].includes(role.value)},
    {label: 'Utilisateurs', route: 'users.index', icone: I.clients, si: role.value === 'Administrateur'},
    {label: 'Rôles', route: 'roles.index', icone: I.tiers, si: role.value === 'Administrateur'},
    {label: 'Jetons API', route: 'api-tokens.index', icone: I.tag, si: !!page.props.jetstream?.hasApiFeatures},
].filter(l => l.si !== false));

// Barre d'onglets du téléphone
const onglets = computed(() => [
    {label: 'Accueil', route: 'dashboard', actif: ['dashboard'], icone: I.accueil},
    {label: 'Stock', route: 'produits.index', actif: ['produits.*'], icone: I.produits},
    {label: 'Vendre', route: 'ventes.create', actif: ['ventes.create'], icone: I.vendre, central: true},
    {label: 'Ventes', route: 'ventes.index', actif: ['ventes.index', 'ventes.show', 'ventes.edit'], icone: I.ventes},
]);

const logout = () => router.post(route('logout'));

// Le panneau se ferme quand on change de page ; le défilement de la page est bloqué pendant qu'il est ouvert.
watch(panneau, (v) => document.documentElement.classList.toggle('overflow-hidden', v));
let retirer = null;
onMounted(() => {
    retirer = router.on('navigate', () => { panneau.value = false; compte.value = false; });
    // Ventes faites sans internet : envoyées dès que la connexion revient, quelle que soit la page ouverte.
    demarrerEnvoi();
});
onUnmounted(() => { retirer?.(); document.documentElement.classList.remove('overflow-hidden'); });
</script>

<template>
    <div class="coquille min-h-screen bg-[#f4f6f5]">
        <Head :title="title"/>

        <!-- ═════ Menu latéral (ordinateur) ═════ -->
        <aside class="fixed inset-y-0 start-0 z-40 hidden w-64 flex-col bg-[#033d22] text-white lg:flex">
            <Link :href="route('dashboard')" class="flex h-16 shrink-0 items-center gap-3 px-5">
                <span class="flex size-10 items-center justify-center rounded-xl bg-white shadow-sm">
                    <ApplicationMark class="h-7 w-auto"/>
                </span>
                <span class="leading-tight">
                    <span class="block text-lg font-bold tracking-tight">Lfarmaçien</span>
                    <span class="block text-[11px] font-medium text-emerald-200/80">{{ officine.para ? $t('Parapharmacie') : $t('Officine') }}</span>
                </span>
            </Link>

            <div class="px-4 pb-3 pt-1">
                <Link :href="route('ventes.create')"
                      class="flex h-11 items-center justify-center gap-2 rounded-xl bg-amber-400 text-sm font-bold text-[#033d22] shadow-lg shadow-black/20 transition hover:bg-amber-300">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" :d="I.vendre"/></svg>
                    {{ $t('Nouvelle vente') }}
                </Link>
            </div>

            <nav class="menu-defilant flex-1 overflow-y-auto px-3 pb-4">
                <Link :href="route('dashboard')" class="lien-menu" :class="{actif: actif('dashboard')}">
                    <svg class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" :d="I.accueil"/></svg>
                    {{ $t('Tableau de bord') }}
                </Link>
                <div v-for="r in rubriques" :key="r.titre" class="mt-5">
                    <p class="mb-1.5 px-3 text-[11px] font-semibold uppercase tracking-wider text-emerald-200/60">{{ $t(r.titre) }}</p>
                    <template v-for="l in r.liens" :key="l.route">
                        <a v-if="l.externe" :href="route(l.route)" class="lien-menu">
                            <svg class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" :d="l.icone"/></svg>
                            {{ $t(l.label) }}
                            <svg class="ms-auto size-3.5 opacity-50" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                        </a>
                        <Link v-else :href="route(l.route)" class="lien-menu" :class="{actif: actif(...l.actif)}">
                            <svg class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" :d="l.icone"/></svg>
                            {{ $t(l.label) }}
                        </Link>
                    </template>
                </div>
            </nav>

            <!-- Compte -->
            <div class="relative border-t border-white/10 p-3">
                <button type="button" class="flex w-full items-center gap-3 rounded-xl p-2 text-start transition hover:bg-white/10" @click="compte = !compte">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-emerald-400/20 text-sm font-bold text-emerald-100 ring-1 ring-white/20">{{ initiales }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold">{{ user.name }}</span>
                        <span class="block truncate text-xs text-emerald-200/70">{{ role }}</span>
                    </span>
                    <svg class="size-4 text-emerald-200/70 transition" :class="{'rotate-180': compte}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" :d="I.chevron"/></svg>
                </button>
                <transition enter-active-class="transition duration-150" enter-from-class="opacity-0 translate-y-2" leave-active-class="transition duration-100" leave-to-class="opacity-0 translate-y-2">
                    <div v-if="compte" class="absolute inset-x-3 bottom-full mb-2 rounded-xl bg-white p-1.5 text-gray-700 shadow-2xl ring-1 ring-black/5">
                        <p class="truncate px-3 py-2 text-xs text-gray-500">{{ user.email }}</p>
                        <Link v-for="l in liensCompte" :key="l.route" :href="route(l.route)" class="flex h-10 items-center gap-3 rounded-lg px-3 text-sm hover:bg-gray-100">
                            <svg class="size-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" :d="l.icone"/></svg>
                            {{ $t(l.label) }}
                        </Link>
                        <button type="button" class="flex h-10 w-full items-center gap-3 rounded-lg px-3 text-sm text-red-600 hover:bg-red-50" @click="logout">
                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" :d="I.sortie"/></svg>
                            {{ $t('Déconnexion') }}
                        </button>
                    </div>
                </transition>
            </div>
        </aside>

        <!-- ═════ Contenu ═════ -->
        <div class="lg:ps-64">
            <!-- Barre du haut -->
            <header class="barre-haut sticky top-0 z-30 border-b border-gray-200/70 bg-white/95 backdrop-blur">
                <div class="flex h-14 items-center gap-3 px-4 sm:px-6 lg:h-16 lg:px-8">
                    <Link :href="route('dashboard')" class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[#033d22] lg:hidden" :aria-label="$t('Accueil')">
                        <span class="flex size-7 items-center justify-center rounded-lg bg-white"><ApplicationMark class="h-5 w-auto"/></span>
                    </Link>
                    <h1 class="min-w-0 flex-1 truncate text-base font-bold text-gray-900 lg:text-lg">{{ title ? $t(title) : 'Lfarmaçien' }}</h1>

                    <span v-if="officine.para" class="hidden rounded-full bg-violet-100 px-2.5 py-1 text-xs font-semibold text-violet-700 sm:inline">{{ $t('Parapharmacie') }}</span>

                    <Link :href="route('notifications.index')" class="relative flex size-10 items-center justify-center rounded-xl text-gray-500 transition hover:bg-gray-100 hover:text-gray-800" :aria-label="$t('Notifications')">
                        <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" :d="I.cloche"/></svg>
                        <span v-if="nbNotifs > 0" class="absolute end-1 top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[11px] font-bold text-white ring-2 ring-white">{{ nbNotifs > 99 ? '99+' : nbNotifs }}</span>
                    </Link>

                    <Link :href="route('ventes.create')" class="hidden h-10 items-center gap-2 rounded-xl bg-[#0b6b3f] px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-[#095a35] md:flex lg:hidden">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" :d="I.vendre"/></svg>
                        {{ $t('Nouvelle vente') }}
                    </Link>
                </div>
            </header>

            <Banner/>
            <ValidationErrors/>

            <!-- En-tête propre à la page (ancien emplacement) -->
            <div v-if="$slots.header" class="border-b border-gray-200/70 bg-white">
                <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
                    <slot name="header"/>
                </div>
            </div>

            <main class="contenu pb-28 lg:pb-10">
                <slot/>
            </main>
        </div>

        <!-- ═════ Barre d'onglets (téléphone) ═════ -->
        <nav class="barre-onglets fixed inset-x-0 bottom-0 z-40 border-t border-gray-200 bg-white lg:hidden">
            <div class="mx-auto grid max-w-lg grid-cols-5">
                <template v-for="o in onglets" :key="o.route">
                    <Link v-if="o.central" :href="route(o.route)" class="flex flex-col items-center justify-end pb-1.5">
                        <span class="-mt-6 flex size-14 items-center justify-center rounded-2xl bg-[#0b6b3f] text-white shadow-lg shadow-emerald-900/30 ring-4 ring-white">
                            <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" :d="o.icone"/></svg>
                        </span>
                        <span class="mt-1 text-[11px] font-semibold text-[#0b6b3f]">{{ $t(o.label) }}</span>
                    </Link>
                    <Link v-else :href="route(o.route)" class="onglet" :class="{actif: actif(...o.actif)}">
                        <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" :d="o.icone"/></svg>
                        <span>{{ $t(o.label) }}</span>
                    </Link>
                </template>
                <button type="button" class="onglet" :class="{actif: panneau}" @click="panneau = true">
                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" :d="I.plus"/></svg>
                    <span>{{ $t('Plus') }}</span>
                </button>
            </div>
        </nav>

        <!-- ═════ Panneau « Plus » (téléphone) : monte du bas ═════ -->
        <transition enter-active-class="transition duration-200" enter-from-class="opacity-0" leave-active-class="transition duration-150" leave-to-class="opacity-0">
            <div v-if="panneau" class="fixed inset-0 z-[95] bg-black/50 lg:hidden" @click="panneau = false"/>
        </transition>
        <transition enter-active-class="transition duration-300 ease-out" enter-from-class="translate-y-full" leave-active-class="transition duration-200 ease-in" leave-to-class="translate-y-full">
            <div v-if="panneau" class="panneau fixed inset-x-0 bottom-0 z-[96] flex max-h-[88vh] flex-col rounded-t-3xl bg-[#f4f6f5] lg:hidden" role="dialog" aria-modal="true">
                <div class="flex items-center gap-3 rounded-t-3xl bg-white px-4 pb-3 pt-2">
                    <div class="absolute start-1/2 top-2 h-1 w-10 -translate-x-1/2 rounded-full bg-gray-300 rtl:translate-x-1/2"/>
                    <span class="mt-3 flex size-11 shrink-0 items-center justify-center rounded-full bg-[#033d22] text-sm font-bold text-white">{{ initiales }}</span>
                    <span class="mt-3 min-w-0 flex-1">
                        <span class="block truncate font-semibold text-gray-900">{{ user.name }}</span>
                        <span class="block truncate text-xs text-gray-500">{{ role }}</span>
                    </span>
                    <button type="button" class="mt-3 flex size-10 items-center justify-center rounded-full bg-gray-100 text-gray-600" :aria-label="$t('Fermer')" @click="panneau = false">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" :d="I.fermer"/></svg>
                    </button>
                </div>

                <div class="overflow-y-auto px-4 pb-6 pt-2">
                    <div v-for="r in rubriques" :key="r.titre" class="mt-3">
                        <p class="mb-2 px-1 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $t(r.titre) }}</p>
                        <div class="grid grid-cols-3 gap-2">
                            <template v-for="l in r.liens" :key="l.route">
                                <component :is="l.externe ? 'a' : Link" :href="route(l.route)" class="tuile" :class="{actif: !l.externe && actif(...l.actif)}">
                                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" :d="l.icone"/></svg>
                                    <span>{{ $t(l.label) }}</span>
                                </component>
                            </template>
                        </div>
                    </div>

                    <p class="mb-2 mt-5 px-1 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $t('Mon compte') }}</p>
                    <div class="overflow-hidden rounded-2xl bg-white ring-1 ring-gray-200">
                        <Link v-for="l in liensCompte" :key="l.route" :href="route(l.route)" class="flex h-12 items-center gap-3 border-b border-gray-100 px-4 text-sm text-gray-700 last:border-0">
                            <svg class="size-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" :d="l.icone"/></svg>
                            {{ $t(l.label) }}
                        </Link>
                        <button type="button" class="flex h-12 w-full items-center gap-3 px-4 text-sm font-medium text-red-600" @click="logout">
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" :d="I.sortie"/></svg>
                            {{ $t('Déconnexion') }}
                        </button>
                    </div>
                </div>
            </div>
        </transition>
    </div>
</template>

<style scoped>
.lien-menu {
    @apply mb-0.5 flex h-10 items-center gap-3 rounded-xl px-3 text-sm font-medium text-emerald-50/80 transition hover:bg-white/10 hover:text-white;
}
.lien-menu.actif {
    @apply bg-white text-[#033d22] shadow-sm;
}
.menu-defilant { scrollbar-width: thin; scrollbar-color: rgb(255 255 255 / .2) transparent; }

.onglet {
    @apply flex h-16 flex-col items-center justify-center gap-0.5 text-[11px] font-medium text-gray-500;
}
.onglet.actif { @apply text-[#0b6b3f]; }

.tuile {
    @apply flex min-h-[5.5rem] flex-col items-center justify-center gap-2 rounded-2xl bg-white px-2 py-3 text-center text-xs font-medium leading-tight text-gray-700 ring-1 ring-gray-200 transition active:scale-95;
}
.tuile svg { @apply text-[#0b6b3f]; }
.tuile.actif { @apply bg-[#0b6b3f] text-white ring-[#0b6b3f]; }
.tuile.actif svg { @apply text-white; }

/* Encoche et barre d'accueil de l'iPhone (app) */
.barre-haut { padding-top: env(safe-area-inset-top); }
.barre-onglets, .panneau { padding-bottom: env(safe-area-inset-bottom); }
.contenu { padding-bottom: calc(7rem + env(safe-area-inset-bottom)); }
@media (min-width: 1024px) { .contenu { padding-bottom: 2.5rem; } }
</style>
