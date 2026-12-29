<script setup>
import { computed, useSlots } from 'vue';

// Carte de formulaire (page Profil…) : titre et explication en haut, champs, puis boutons en bas.
defineEmits(['submitted']);

const hasActions = computed(() => !! useSlots().actions);
</script>

<template>
    <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/80">
        <header class="flex items-start gap-3 border-b border-gray-100 px-4 py-4 sm:px-6">
            <span v-if="$slots.icone" class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                <slot name="icone" />
            </span>
            <div class="min-w-0">
                <h3 class="text-base font-semibold text-gray-900"><slot name="title" /></h3>
                <p class="mt-0.5 text-sm leading-relaxed text-gray-500"><slot name="description" /></p>
            </div>
        </header>

        <form @submit.prevent="$emit('submitted')">
            <div class="px-4 py-5 sm:p-6">
                <div class="grid grid-cols-6 gap-5">
                    <slot name="form" />
                </div>
            </div>

            <div v-if="hasActions" class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-100 bg-gray-50/70 px-4 py-3 sm:px-6">
                <slot name="actions" />
            </div>
        </form>
    </section>
</template>
