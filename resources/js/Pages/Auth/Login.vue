<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import { onMounted, onUnmounted, ref } from 'vue';
import LogoAnime from '@/Components/LogoAnime.vue';

defineProps({
    canResetPassword: Boolean,
    status: String,
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const showPassword = ref(false);

// Sur téléphone, le sélecteur de langue passe en haut de l'écran pour ne pas couvrir le bouton « Se connecter ».
// Quand le clavier est ouvert (ou l'écran très bas), le bandeau se réduit au nom : le formulaire tient
// au-dessus du clavier, sans vide à faire défiler en dessous.
const clavier = ref(false);
const bas = typeof window !== 'undefined' ? window.matchMedia('(max-width: 1023px) and (max-height: 600px)') : null;
const mesurer = () => {
    const vv = window.visualViewport;
    const ouvert = !! vv && window.innerWidth < 1024 && vv.height < window.innerHeight * 0.78;
    clavier.value = ouvert || !! bas?.matches;
    if (ouvert) window.scrollTo(0, 0);
};
onMounted(() => {
    document.documentElement.classList.add('page-connexion');
    window.visualViewport?.addEventListener('resize', mesurer);
    bas?.addEventListener?.('change', mesurer);
    mesurer();
});
onUnmounted(() => {
    document.documentElement.classList.remove('page-connexion');
    window.visualViewport?.removeEventListener('resize', mesurer);
    bas?.removeEventListener?.('change', mesurer);
});
const annee = new Date().getFullYear();

// Icônes Heroicons (outline), chemins SVG
const atouts = [
    { titre: 'Comptoir et caisse', texte: 'Vente au code-barres, ticket, crédit client', icone: 'M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5Z M6.75 6.75h.75v.75h-.75v-.75ZM6.75 16.5h.75v.75h-.75v-.75ZM16.5 6.75h.75v.75h-.75v-.75ZM13.5 13.5h.75v.75h-.75v-.75ZM13.5 19.5h.75v.75h-.75v-.75ZM19.5 13.5h.75v.75h-.75v-.75ZM19.5 19.5h.75v.75h-.75v-.75ZM16.5 16.5h.75v.75h-.75v-.75Z' },
    { titre: 'Stock et péremption', texte: 'Lots, dates, alertes avant expiration', icone: 'm20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z' },
    { titre: 'Tiers payant', texte: 'AMO, mutuelles et bordereaux', icone: 'M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z' },
    { titre: 'Patients et fidélité', texte: 'Suivi des traitements, rappels, points', icone: 'M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z' },
];

const submit = () => {
    form.transform(data => ({
        ...data,
        remember: form.remember ? 'on' : '',
    })).post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head :title="$t('Connexion')">
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link href="https://fonts.googleapis.com/css2?family=Archivo+Narrow:wght@400;500;600;700&family=Noto+Kufi+Arabic:wght@500;700&display=swap" rel="stylesheet" />
    </Head>

    <div class="connexion w-full max-w-full overflow-x-hidden bg-gray-50 lg:grid lg:min-h-dvh lg:grid-cols-2" :class="{ compact: clavier, 'min-h-dvh': !clavier }">
        <!-- Panneau de marque : bandeau en haut sur téléphone, moitié gauche sur ordinateur -->
        <aside class="relative isolate overflow-hidden [contain:paint] bg-[#033d22] text-white rounded-b-[2rem] lg:rounded-none">
            <div class="motif absolute inset-0" />
            <div class="halo absolute left-1/2 top-24 size-72 -translate-x-1/2 rounded-full bg-emerald-400/25 blur-3xl lg:top-1/3 lg:size-[26rem]" />
            <div class="absolute -bottom-32 -right-24 size-80 rounded-full bg-amber-300/10 blur-3xl" />

            <div class="haut-sur relative flex w-full flex-col items-center px-5 pb-9 text-center lg:min-h-screen lg:justify-center lg:px-12 lg:pb-10">
                <LogoAnime v-show="!clavier" class="size-20 drop-shadow-2xl sm:size-28 lg:size-44 xl:size-52" />

                <h1 class="apparition mt-3 w-full text-3xl font-bold tracking-tight sm:text-4xl lg:mt-8 lg:text-6xl" style="animation-delay: 2.9s">Lfarmaçien</h1>
                <p class="apparition mt-2 hidden w-full max-w-md break-words text-base text-emerald-100 sm:block lg:text-lg" style="animation-delay: 3.1s">
                    {{ $t("Le logiciel de votre officine : comptoir, stock, tiers payant et patients") }}
                </p>
                <p v-show="!clavier" dir="rtl" class="arabe apparition mt-1.5 w-full text-sm text-amber-200 lg:text-base" style="animation-delay: 3.2s">برنامج تسيير الصيدلية</p>

                <ul class="mt-8 hidden w-full max-w-sm gap-3 text-start lg:grid">
                    <li v-for="(a, i) in atouts" :key="a.titre" class="apparition flex items-center gap-4 rounded-2xl bg-white/10 px-5 py-3.5 ring-1 ring-white/10" :style="{ animationDelay: `${3.3 + i * 0.12}s` }">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-amber-300/15 text-amber-200">
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" :d="a.icone" /></svg>
                        </span>
                        <span>
                            <span class="block text-sm font-semibold">{{ $t(a.titre) }}</span>
                            <span class="block text-xs text-emerald-100/80">{{ $t(a.texte) }}</span>
                        </span>
                    </li>
                </ul>

                <p class="mt-8 hidden text-xs text-emerald-100/60 lg:block">
                    © {{ annee }} KMT Services ·
                    <a href="https://wa.me/212610603939" target="_blank" rel="noopener" class="underline-offset-2 hover:text-white hover:underline">WhatsApp +212 6 10 60 39 39</a>
                </p>
            </div>
        </aside>

        <!-- Formulaire -->
        <main class="flex w-full flex-col items-center px-4 pb-6 lg:justify-center lg:px-10 lg:py-12">
            <div class="-mt-5 w-full max-w-md rounded-3xl bg-white p-5 shadow-xl shadow-emerald-900/10 ring-1 ring-gray-100 sm:p-8 lg:mt-0 lg:shadow-none lg:ring-0 lg:bg-transparent">
                <div class="mb-5 lg:mb-7">
                    <h2 class="text-2xl font-bold text-gray-900">{{ $t("Bienvenue") }}</h2>
                    <p class="mt-1.5 text-sm text-gray-500">{{ $t("Connectez-vous pour accéder à votre espace") }}</p>
                </div>

                <!-- Status message -->
                <div v-if="status" class="mb-6 px-4 py-3 bg-emerald-50 border border-emerald-200 rounded-xl text-sm text-emerald-700 flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    {{ status }}
                </div>

                <!-- Form -->
                <form @submit.prevent="submit" class="space-y-4 lg:space-y-5">
                    <!-- Email -->
                    <div>
                        <label for="email" class="block text-sm font-medium text-gray-700 mb-1.5">
                            {{ $t("Adresse email") }}
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 start-0 ps-3.5 flex items-center pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
                                </svg>
                            </div>
                            <input
                                id="email"
                                v-model="form.email"
                                type="email"
                                required
                                autofocus
                                autocomplete="username"
                                placeholder="nom@pharmacie.com"
                                class="block w-full ps-11 pe-4 py-3 bg-white border border-gray-300 rounded-xl text-base text-gray-900 lg:text-sm placeholder-gray-400 transition duration-200
                                       focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500
                                       hover:border-gray-400"
                                :class="{ 'border-red-400 focus:ring-red-500/20 focus:border-red-500': form.errors.email }"
                            />
                        </div>
                        <InputError class="mt-1.5" :message="form.errors.email" />
                    </div>

                    <!-- Password -->
                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-700 mb-1.5">
                            {{ $t("Mot de passe") }}
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 start-0 ps-3.5 flex items-center pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                                </svg>
                            </div>
                            <input
                                id="password"
                                v-model="form.password"
                                :type="showPassword ? 'text' : 'password'"
                                required
                                autocomplete="current-password"
                                :placeholder="$t('Entrez votre mot de passe')"
                                class="block w-full ps-11 pe-12 py-3 bg-white border border-gray-300 rounded-xl text-base text-gray-900 lg:text-sm placeholder-gray-400 transition duration-200
                                       focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500
                                       hover:border-gray-400"
                                :class="{ 'border-red-400 focus:ring-red-500/20 focus:border-red-500': form.errors.password }"
                            />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                class="absolute inset-y-0 end-0 pe-3.5 flex items-center text-gray-400 hover:text-gray-600 transition-colors"
                            >
                                <svg v-if="!showPassword" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <svg v-else xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                                </svg>
                            </button>
                        </div>
                        <InputError class="mt-1.5" :message="form.errors.password" />
                    </div>

                    <!-- Remember me & Forgot password -->
                    <div class="flex items-center justify-between">
                        <label class="flex items-center cursor-pointer group">
                            <Checkbox v-model:checked="form.remember" name="remember" />
                            <span class="ms-2 text-sm text-gray-600 group-hover:text-gray-800 transition-colors select-none">
                                {{ $t("Rester connecté") }}
                            </span>
                        </label>

                        <Link
                            v-if="canResetPassword"
                            :href="route('password.request')"
                            class="text-sm text-emerald-600 hover:text-emerald-700 font-medium transition-colors"
                        >
                            {{ $t("Mot de passe oublié ?") }}
                        </Link>
                    </div>

                    <!-- Submit button -->
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full flex items-center justify-center gap-2 py-3 px-4 bg-emerald-600 text-white text-sm font-semibold rounded-xl shadow-sm
                               hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2
                               active:bg-emerald-800 disabled:opacity-50 disabled:cursor-not-allowed
                               transition duration-200"
                    >
                        <svg v-if="form.processing" class="animate-spin h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span v-if="!form.processing">{{ $t("Se connecter") }}</span>
                        <span v-else>{{ $t("Connexion en cours...") }}</span>
                    </button>
                </form>

                <p v-show="!clavier" class="mt-5 text-center text-xs text-gray-400 lg:hidden">
                    © {{ annee }} KMT Services ·
                    <a href="https://wa.me/212610603939" target="_blank" rel="noopener" class="text-emerald-700">WhatsApp +212 6 10 60 39 39</a>
                </p>
            </div>
        </main>
    </div>
</template>

<style scoped>
.connexion { font-family: "Aptos Narrow", "Archivo Narrow", "Noto Kufi Arabic", sans-serif; }
.arabe { font-family: "Noto Kufi Arabic", sans-serif; }
/* Le haut du bandeau passe sous l'heure et l'encoche de l'iPhone */
.haut-sur { padding-top: max(1.75rem, calc(env(safe-area-inset-top) + .75rem)); }
@media (min-width: 1024px) { .haut-sur { padding-top: 2.5rem; } }
/* Clavier ouvert sur téléphone : bandeau réduit au nom */
@media (max-width: 1023px) {
    .compact .haut-sur { padding-top: max(.75rem, calc(env(safe-area-inset-top) + .25rem)); padding-bottom: 1.25rem; }
    .compact h1 { margin-top: 0; font-size: 1.5rem; }
    .compact main > div { margin-top: -.75rem; }
}
/* Petites croix de pharmacie en filigrane */
.motif {
    opacity: .07;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='48' height='48'%3E%3Cpath d='M21 14h6v7h7v6h-7v7h-6v-7h-7v-6h7z' fill='%23fff'/%3E%3C/svg%3E");
}
.halo { animation: respire 6s 3s ease-in-out infinite; }
.apparition { animation: monte .6s cubic-bezier(.2, .8, .2, 1) both; }
@keyframes monte { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
@keyframes respire { 0%, 100% { opacity: .7; transform: translateX(-50%) scale(1); } 50% { opacity: 1; transform: translateX(-50%) scale(1.12); } }
@media (prefers-reduced-motion: reduce) {
    .apparition, .halo { animation: none !important; }
}
</style>
