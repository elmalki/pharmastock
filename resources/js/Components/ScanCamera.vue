<script setup>
// Lecture des boîtes avec la caméra du téléphone (EAN-13 et DataMatrix GS1).
// Émet « code » avec {brut, ean, expiration, lot}. Le même code n'est relu qu'après 2 s.
import {nextTick, onBeforeUnmount, ref} from 'vue';
import {lireCodeBoite} from '@/Components/gs1.js';

const emit = defineEmits(['code']);
const props = defineProps({
    titre: {type: String, default: 'Scanner avec la caméra'},
    // Formats lus : boîtes par défaut ; ['qr_code'] pour le code de la feuille de soins électronique.
    formats: {type: Array, default: () => ['ean_13', 'ean_8', 'data_matrix', 'code_128', 'upc_a']},
});

const video = ref(null);
const active = ref(false);
const erreur = ref('');
const dernier = ref('');
let flux = null;
let detecteur = null;
let boucle = null;
let dernierQuand = 0;

async function creerDetecteur() {
    const formats = props.formats;
    if ('BarcodeDetector' in window) {
        try {
            const pris = await window.BarcodeDetector.getSupportedFormats();
            if (formats.every(f => pris.includes(f) || f === 'ean_8' || f === 'upc_a' || f === 'code_128')) return new window.BarcodeDetector({formats: formats.filter(f => pris.includes(f))});
        } catch {}
    }
    const [{BarcodeDetector, prepareZXingModule}, {default: wasm}] = await Promise.all([
        import('barcode-detector/ponyfill'),
        import('zxing-wasm/reader/zxing_reader.wasm?url'),
    ]);
    prepareZXingModule({overrides: {locateFile: (p, prefixe) => p.endsWith('.wasm') ? wasm : prefixe + p}});
    return new BarcodeDetector({formats});
}

async function ouvrir() {
    erreur.value = '';
    try {
        detecteur ??= await creerDetecteur();
        flux = await navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment', width: {ideal: 1280}}, audio: false});
        active.value = true;
        await nextTick();
        video.value.srcObject = flux;
        await video.value.play();
        lire();
    } catch (e) {
        erreur.value = e?.name === 'NotAllowedError' ? "Autorisez l'accès à la caméra dans le navigateur." : 'Caméra indisponible sur cet appareil.';
        fermer();
    }
}

function fermer() {
    clearTimeout(boucle);
    active.value = false;
    flux?.getTracks().forEach(t => t.stop());
    flux = null;
}

function bip() {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const o = ctx.createOscillator();
        o.frequency.value = 1200;
        o.connect(ctx.destination);
        o.start();
        o.stop(ctx.currentTime + 0.08);
    } catch {}
    navigator.vibrate?.(60);
}

function lire() {
    clearTimeout(boucle);
    boucle = setTimeout(async () => {
        if (!active.value) return;
        if (video.value?.readyState >= 2) {
            try {
                const [trouve] = await detecteur.detect(video.value);
                const brut = trouve?.rawValue;
                if (brut && (brut !== dernier.value || Date.now() - dernierQuand > 2000)) {
                    dernier.value = brut;
                    dernierQuand = Date.now();
                    bip();
                    emit('code', {brut, ...lireCodeBoite(brut)});
                }
            } catch {}
        }
        lire();
    }, 200);
}

onBeforeUnmount(fermer);
defineExpose({fermer});
</script>

<template>
    <div>
        <button v-if="!active" type="button" @click="ouvrir"
                class="flex w-full min-h-[44px] items-center justify-center gap-2 rounded-xl bg-slate-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-700">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z"/>
            </svg>
            {{ props.titre }}
        </button>
        <div v-else class="relative overflow-hidden rounded-xl bg-black">
            <video ref="video" playsinline muted class="block h-56 w-full object-cover sm:h-64"></video>
            <div class="pointer-events-none absolute inset-x-8 top-1/2 h-0.5 -translate-y-1/2 bg-red-500/80"></div>
            <button type="button" @click="fermer"
                    class="absolute right-2 top-2 min-h-[40px] rounded-lg bg-white px-3 text-sm font-semibold text-gray-900 shadow">
                Fermer
            </button>
            <p class="absolute inset-x-0 bottom-0 bg-black/70 px-3 py-1.5 text-center text-xs text-white">
                Visez le code-barres ou le DataMatrix de la boîte
            </p>
        </div>
        <p v-if="erreur" class="mt-1 text-sm font-medium text-red-700">{{ erreur }}</p>
    </div>
</template>
