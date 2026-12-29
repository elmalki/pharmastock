<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import DeleteUserForm from '@/Pages/Profile/Partials/DeleteUserForm.vue';
import LogoutOtherBrowserSessionsForm from '@/Pages/Profile/Partials/LogoutOtherBrowserSessionsForm.vue';
import TwoFactorAuthenticationForm from '@/Pages/Profile/Partials/TwoFactorAuthenticationForm.vue';
import UpdatePasswordForm from '@/Pages/Profile/Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from '@/Pages/Profile/Partials/UpdateProfileInformationForm.vue';

defineProps({
    confirmsTwoFactorAuthentication: Boolean,
    sessions: Array,
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const roles = computed(() => (user.value.roles ?? []).map((r) => r.name ?? r));
const initiales = computed(() => user.value.name.split(' ').map((m) => m[0]).join('').slice(0, 2).toUpperCase());
const doubleAuth = computed(() => !! user.value.two_factor_enabled);

// Raccourcis vers les cartes de la page
const raccourcis = [
    { id: 'profil', titre: 'Profil', icone: 'M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z' },
    { id: 'securite', titre: 'Sécurité', icone: 'M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z' },
    { id: 'appareils', titre: 'Appareils', icone: 'M10.5 1.5H8.25A2.25 2.25 0 0 0 6 3.75v16.5a2.25 2.25 0 0 0 2.25 2.25h7.5A2.25 2.25 0 0 0 18 20.25V3.75a2.25 2.25 0 0 0-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3' },
];
const aller = (id) => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
</script>

<template>
    <AppLayout :title="$t('Mon profil')">
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">{{ $t('Mon profil') }}</h2>
        </template>

        <div class="mx-auto w-full max-w-3xl space-y-5 px-4 py-5 sm:px-6 lg:py-8">
            <!-- Carte d'identité -->
            <section class="relative overflow-hidden rounded-3xl bg-[#033d22] p-5 text-white shadow-lg shadow-emerald-900/15 sm:p-6">
                <div class="absolute -end-16 -top-16 size-48 rounded-full bg-emerald-400/20 blur-2xl" />
                <div class="relative flex items-center gap-4">
                    <img v-if="user.profile_photo_path" :src="user.profile_photo_url" :alt="user.name" class="size-16 shrink-0 rounded-2xl object-cover ring-2 ring-white/70 sm:size-20">
                    <span v-else class="flex size-16 shrink-0 items-center justify-center rounded-2xl bg-white text-2xl font-bold text-[#033d22] sm:size-20 sm:text-3xl">{{ initiales }}</span>
                    <div class="min-w-0">
                        <p class="truncate text-xl font-bold sm:text-2xl">{{ user.name }}</p>
                        <p class="truncate text-sm text-emerald-100" dir="ltr">{{ user.email }}</p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <span v-for="r in roles" :key="r" class="rounded-full bg-amber-300 px-2.5 py-0.5 text-xs font-semibold text-[#3d2a05]">{{ $t(r) }}</span>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="doubleAuth ? 'bg-white text-emerald-800' : 'bg-white/15 text-white'">
                                {{ doubleAuth ? $t('Double authentification activée') : $t('Double authentification facultative') }}
                            </span>
                        </div>
                    </div>
                </div>

                <nav class="relative mt-5 grid grid-cols-3 gap-2">
                    <button v-for="r in raccourcis" :key="r.id" type="button" @click="aller(r.id)"
                            class="flex min-h-12 flex-col items-center justify-center gap-1 rounded-xl bg-white/10 px-2 py-2 text-xs font-semibold ring-1 ring-white/15 transition hover:bg-white/20 active:scale-95">
                        <svg class="size-5 text-amber-200" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" :d="r.icone" /></svg>
                        {{ $t(r.titre) }}
                    </button>
                </nav>
            </section>

            <div v-if="$page.props.jetstream.canUpdateProfileInformation" id="profil" class="scroll-mt-20">
                <UpdateProfileInformationForm :user="user" />
            </div>

            <div id="securite" class="scroll-mt-20 space-y-5">
                <UpdatePasswordForm v-if="$page.props.jetstream.canUpdatePassword" />
                <TwoFactorAuthenticationForm v-if="$page.props.jetstream.canManageTwoFactorAuthentication" :requires-confirmation="confirmsTwoFactorAuthentication" />
            </div>

            <div id="appareils" class="scroll-mt-20">
                <LogoutOtherBrowserSessionsForm :sessions="sessions" />
            </div>

            <DeleteUserForm v-if="$page.props.jetstream.hasAccountDeletionFeatures" />
        </div>
    </AppLayout>
</template>
