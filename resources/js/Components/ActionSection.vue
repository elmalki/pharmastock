<script setup>
// Carte d'action (page Profil…) : titre et explication en haut, contenu en dessous.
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

        <div class="px-4 py-5 text-sm sm:p-6">
            <slot name="content" />
        </div>
    </section>
</template>
