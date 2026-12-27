<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps({ message: String });
</script>

<template>
    <AppLayout title="Patients">
        <div class="mx-auto max-w-lg px-4 py-10">
            <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                <h1 class="text-lg font-semibold text-gray-900">Lfarmaçien Patients</h1>
                <p class="mt-1 text-sm text-gray-500">Suivi des patients, rappels de renouvellement et fidélité.</p>
                <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200">{{ message }}</p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a :href="route('patients')" class="inline-flex min-h-10 items-center rounded-lg bg-emerald-700 px-4 text-sm font-medium text-white hover:bg-emerald-800">Réessayer</a>
                    <a href="https://wa.me/212610603939" target="_blank" rel="noopener" class="inline-flex min-h-10 items-center rounded-lg px-4 text-sm font-medium text-emerald-800 ring-1 ring-emerald-200 hover:bg-emerald-50">Contacter KMT (WhatsApp)</a>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
