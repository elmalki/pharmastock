<script setup>
// Sélecteur de langue flottant (ع / FR / EN), visible sur toutes les pages pendant le défilement.
// Sur téléphone il est placé au-dessus des barres du bas (caisse, tiers payant) ; le panneau monte du bas.
// Le changement se fait sur place : pas de rechargement, la page reste au même endroit.
import { computed, ref } from 'vue';
import { LANGUES, changerLangue, etat } from '@/i18n';

const ouvert = ref(false);
const active = computed(() => LANGUES.find((l) => l.code === etat.langue));

function choisir(code) {
    changerLangue(code);
    ouvert.value = false;
}
</script>

<template>
    <div class="langue-flottante">
        <button
            type="button"
            class="bouton-langue fixed left-3 z-[90] flex size-11 items-center justify-center rounded-full bg-[#033d22] text-sm font-bold text-white shadow-lg ring-2 ring-white transition hover:scale-105 lg:left-5 ltr:lg:left-auto ltr:lg:right-5"
            :aria-label="$t('Langue')"
            :aria-expanded="ouvert"
            @click="ouvert = !ouvert"
        >
            <span :class="{ arabe: active.code === 'ar' }">{{ active.court }}</span>
        </button>

        <Transition name="fond">
            <div v-if="ouvert" class="fixed inset-0 z-[91] bg-black/40" @click="ouvert = false" />
        </Transition>
        <Transition name="panneau">
            <div
                v-if="ouvert"
                role="dialog"
                :aria-label="$t('Langue')"
                class="fixed inset-x-0 bottom-0 z-[92] rounded-t-3xl bg-white p-5 pb-8 shadow-2xl sm:inset-x-auto sm:bottom-20 sm:left-5 sm:w-64 sm:rounded-2xl sm:p-3 lg:bottom-20"
            >
                <div class="mb-3 flex items-center justify-between sm:hidden">
                    <span class="text-base font-semibold text-gray-900">{{ $t('Langue') }}</span>
                    <button type="button" class="flex size-10 items-center justify-center rounded-full bg-gray-100 text-gray-600" :aria-label="$t('Fermer')" @click="ouvert = false">✕</button>
                </div>
                <button
                    v-for="l in LANGUES"
                    :key="l.code"
                    type="button"
                    :dir="l.dir"
                    class="flex min-h-12 w-full items-center gap-3 rounded-xl px-3 text-start text-base transition"
                    :class="l.code === etat.langue ? 'bg-emerald-50 font-semibold text-emerald-800' : 'text-gray-800 hover:bg-gray-50'"
                    @click="choisir(l.code)"
                >
                    <span class="flex size-8 items-center justify-center rounded-full bg-[#033d22] text-xs font-bold text-white" :class="{ arabe: l.code === 'ar' }">{{ l.court }}</span>
                    <span :class="{ arabe: l.code === 'ar' }">{{ l.nom }}</span>
                    <span v-if="l.code === etat.langue" class="ms-auto text-emerald-600">✓</span>
                </button>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.arabe { font-family: "Noto Kufi Arabic", sans-serif; }
.bouton-langue { bottom: calc(5.5rem + env(safe-area-inset-bottom)); }
@media (min-width: 1024px) { .bouton-langue { bottom: 1.25rem; } }
.fond-enter-active, .fond-leave-active { transition: opacity .2s; }
.fond-enter-from, .fond-leave-to { opacity: 0; }
.panneau-enter-active, .panneau-leave-active { transition: transform .25s cubic-bezier(.2, .8, .2, 1), opacity .2s; }
.panneau-enter-from, .panneau-leave-to { transform: translateY(100%); opacity: 0; }
@media (min-width: 640px) {
    .panneau-enter-from, .panneau-leave-to { transform: translateY(8px); }
}
</style>
