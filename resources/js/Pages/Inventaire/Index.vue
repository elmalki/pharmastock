<script setup>
import {ref, reactive, computed, nextTick, onBeforeUnmount} from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import Breadcrumbs from '@/Components/Breadcrumbs.vue';

const props = defineProps({lignes: Array, stats: Object});

const onglet = ref('scan');
const lignes = ref([...props.lignes]);
const stats = ref({...props.stats});
const fmt = (v) => new Intl.NumberFormat('fr-MA', {style: 'currency', currency: 'MAD'}).format(v || 0);
const fmtDate = (d) => d ? d.slice(5, 7) + '/' + d.slice(2, 4) : '—';

// ---------- Message ----------
const message = ref(null);
let minuteur = null;
function afficher(type, texte) {
    message.value = {type, texte};
    clearTimeout(minuteur);
    minuteur = setTimeout(() => message.value = null, 4000);
}
function bip(ok = true) {
    try {
        navigator.vibrate?.(ok ? 60 : [80, 60, 80]);
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const o = ctx.createOscillator();
        o.frequency.value = ok ? 1200 : 300;
        o.connect(ctx.destination);
        o.start();
        o.stop(ctx.currentTime + 0.08);
    } catch {}
}

// ---------- Saisie en cours ----------
const codeSaisi = ref('');
const champCode = ref(null);
const champQte = ref(null);
const enCours = ref(null);          // produit trouvé
const inconnu = ref(null);          // code sans produit
const saisie = reactive({qte: 1, expiration: '', lot: '', prix: null});
const nouveau = reactive({label: '', prix_public: null});
const occupe = ref(false);

// Douchette réglée en QWERTY sur un PC AZERTY : « &é"'(-è_çà » au lieu de « 1234567890 ».
const AZERTY = {'&': '1', 'é': '2', '"': '3', "'": '4', '(': '5', '-': '6', 'è': '7', '_': '8', 'ç': '9', 'à': '0'};
const corrigerAzerty = (c) => /\d/.test(c) || !/^[&é"'(\-è_çà]+$/.test(c) ? c : [...c].map(x => AZERTY[x]).join('');

function focusCode() {
    nextTick(() => champCode.value?.focus());
}

async function traiterCode(brut) {
    const code = corrigerAzerty((brut || '').trim());
    if (!code || occupe.value) return reprendreCamera();
    occupe.value = true;
    inconnu.value = null;
    try {
        const {data} = await axios.post(route('inventaire.scan'), {code});
        bip(true);
        ouvrir(data.produit, data);
    } catch (e) {
        bip(false);
        if (e.response?.status === 404) {
            inconnu.value = {code: e.response.data.code, expiration: e.response.data.expiration, lot: e.response.data.lot};
            enCours.value = null;
            Object.assign(nouveau, {label: '', prix_public: null});
        } else {
            afficher('erreur', 'Lecture impossible, réessayez.');
            reprendreCamera();
        }
    } finally {
        occupe.value = false;
        codeSaisi.value = '';
    }
}

function ouvrir(produit, lu = {}) {
    enCours.value = produit;
    inconnu.value = null;
    Object.assign(saisie, {
        qte: 1,
        expiration: lu.expiration ? fmtDate(lu.expiration) : '',
        lot: lu.lot || '',
        prix: produit.prix_public || null,
    });
    nextTick(() => champQte.value?.select());
}

function masqueDate(e) {
    const chiffres = e.target.value.replace(/\D/g, '').slice(0, 4);
    saisie.expiration = chiffres.length > 2 ? chiffres.slice(0, 2) + '/' + chiffres.slice(2) : chiffres;
}

async function valider() {
    if (!enCours.value || occupe.value) return;
    if (!(saisie.qte >= 1)) return afficher('erreur', 'Quantité ?');
    if (saisie.expiration && !/^(0[1-9]|1[0-2])\/\d{2}$/.test(saisie.expiration)) return afficher('erreur', 'Péremption au format MM/AA (ex. 08/27).');
    occupe.value = true;
    try {
        const {data} = await axios.post(route('inventaire.ajouter'), {
            produit_id: enCours.value.id, qte: saisie.qte, expiration: saisie.expiration || null,
            lot: saisie.lot || null, prix: saisie.prix || null,
        });
        lignes.value = [data.ligne, ...lignes.value.filter(l => l.id !== data.ligne.id)].slice(0, 50);
        stats.value = data.stats;
        afficher('ok', `${enCours.value.label} : +${saisie.qte}`);
        enCours.value = null;
        reprendreCamera();
        focusCode();
    } catch (e) {
        afficher('erreur', e.response?.data?.message || 'Enregistrement impossible.');
    } finally {
        occupe.value = false;
    }
}

function annulerSaisie() {
    enCours.value = null;
    inconnu.value = null;
    reprendreCamera();
    focusCode();
}

async function creerProduit() {
    if (!nouveau.label || !(nouveau.prix_public >= 0)) return afficher('erreur', 'Désignation et prix obligatoires.');
    try {
        const {data} = await axios.post(route('inventaire.produit'), {barcode: inconnu.value.code || null, ...nouveau});
        ouvrir(data, inconnu.value);
    } catch (e) {
        afficher('erreur', e.response?.data?.message || 'Création impossible.');
    }
}

async function supprimer(l) {
    if (!confirm(`Retirer ${l.qte} × ${l.produit} de l'inventaire ?`)) return;
    try {
        const {data} = await axios.delete(route('inventaire.supprimer', l.id));
        lignes.value = lignes.value.filter(x => x.id !== l.id);
        stats.value = data.stats;
    } catch (e) {
        afficher('erreur', e.response?.data?.message || 'Suppression impossible.');
    }
}

// ---------- Recherche par nom ----------
const recherche = ref('');
const resultats = ref([]);
let attente = null;
function chercher() {
    clearTimeout(attente);
    attente = setTimeout(async () => {
        resultats.value = recherche.value.length < 2 ? [] : (await axios.get(route('inventaire.recherche'), {params: {q: recherche.value}})).data;
    }, 250);
}
function choisir(p) {
    recherche.value = '';
    resultats.value = [];
    ouvrir(p);
}

// ---------- Caméra (téléphone) : EAN-13 et DataMatrix (date + lot) ----------
const video = ref(null);
const cameraActive = ref(false);
const cameraErreur = ref('');
let flux = null;
let detecteur = null;
let pause = false;
let boucle = null;

async function creerDetecteur() {
    const formats = ['ean_13', 'ean_8', 'data_matrix', 'code_128', 'upc_a'];
    if ('BarcodeDetector' in window) {
        try {
            const pris = await window.BarcodeDetector.getSupportedFormats();
            if (pris.includes('ean_13') && pris.includes('data_matrix')) return new window.BarcodeDetector({formats});
        } catch {}
    }
    // iPhone et navigateurs sans lecteur intégré : lecteur ZXing (WebAssembly servi par l'application).
    const [{BarcodeDetector, prepareZXingModule}, {default: wasm}] = await Promise.all([
        import('barcode-detector/ponyfill'),
        import('zxing-wasm/reader/zxing_reader.wasm?url'),
    ]);
    prepareZXingModule({overrides: {locateFile: (p, prefixe) => p.endsWith('.wasm') ? wasm : prefixe + p}});
    return new BarcodeDetector({formats});
}

async function ouvrirCamera() {
    cameraErreur.value = '';
    try {
        detecteur ??= await creerDetecteur();
        flux = await navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment', width: {ideal: 1280}}, audio: false});
        cameraActive.value = true;
        await nextTick();
        video.value.srcObject = flux;
        await video.value.play();
        pause = false;
        lire();
    } catch (e) {
        cameraErreur.value = e?.name === 'NotAllowedError' ? "Autorisez l'accès à la caméra dans le navigateur." : 'Caméra indisponible sur cet appareil.';
        fermerCamera();
    }
}

function lire() {
    clearTimeout(boucle);
    boucle = setTimeout(async () => {
        if (!cameraActive.value) return;
        if (!pause && !enCours.value && !inconnu.value && video.value?.readyState >= 2) {
            try {
                const [trouve] = await detecteur.detect(video.value);
                if (trouve?.rawValue) {
                    pause = true;
                    await traiterCode(trouve.rawValue);
                }
            } catch {}
        }
        lire();
    }, 200);
}

function reprendreCamera() {
    setTimeout(() => pause = false, 600);   // laisse le temps d'écarter la boîte
}

function fermerCamera() {
    clearTimeout(boucle);
    flux?.getTracks().forEach(t => t.stop());
    flux = null;
    cameraActive.value = false;
}
onBeforeUnmount(fermerCamera);

// ---------- Import Excel ----------
const fichier = ref(null);
const rapport = ref(null);
const envoi = ref(false);
async function importer() {
    const f = fichier.value?.files?.[0];
    if (!f) return afficher('erreur', 'Choisissez un fichier Excel.');
    envoi.value = true;
    rapport.value = null;
    try {
        const form = new FormData();
        form.append('fichier', f);
        const {data} = await axios.post(route('inventaire.import'), form);
        rapport.value = data.rapport;
        lignes.value = data.lignes;
        stats.value = data.stats;
        fichier.value.value = '';
    } catch (e) {
        afficher('erreur', e.response?.data?.message || 'Import impossible.');
    } finally {
        envoi.value = false;
    }
}

const cartes = computed(() => [
    {titre: 'Références', valeur: stats.value.references},
    {titre: 'Boîtes', valeur: stats.value.boites},
    {titre: 'Valeur (prix de vente)', valeur: fmt(stats.value.valeur)},
    {titre: 'Sans date', valeur: stats.value.sans_date, alerte: stats.value.sans_date > 0},
    {titre: 'Périment < 3 mois', valeur: stats.value.bientot, alerte: stats.value.bientot > 0},
    {titre: 'Déjà périmés', valeur: stats.value.perimes, alerte: stats.value.perimes > 0},
]);
</script>

<template>
    <AppLayout title="Inventaire initial">
        <div class="py-4 sm:py-6 px-3 sm:px-6 lg:px-8 max-w-5xl mx-auto">
            <Breadcrumbs class="hidden sm:flex" :pages="[{name: 'Inventaire initial', href: route('inventaire.index'), current: true}]"/>

            <div class="mt-2 sm:mt-4">
                <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Inventaire initial</h1>
                <p class="text-sm text-gray-500 mt-0.5">Comptez le stock déjà présent : scannez chaque boîte, ou importez un fichier Excel.</p>
            </div>

            <div class="mt-4 grid grid-cols-3 lg:grid-cols-6 gap-2">
                <div v-for="c in cartes" :key="c.titre" class="rounded-xl bg-white ring-1 ring-gray-200 px-3 py-2">
                    <div class="text-[11px] text-gray-500 leading-tight">{{ c.titre }}</div>
                    <div class="text-base sm:text-lg font-bold" :class="c.alerte ? 'text-amber-600' : 'text-gray-900'">{{ c.valeur }}</div>
                </div>
            </div>

            <div class="mt-4 inline-flex rounded-lg bg-gray-100 p-1">
                <button v-for="o in [{k: 'scan', t: 'Scanner'}, {k: 'excel', t: 'Importer Excel'}]" :key="o.k" @click="onglet = o.k"
                        class="px-4 py-2 rounded-md text-sm font-semibold transition-colors"
                        :class="onglet === o.k ? 'bg-white shadow text-indigo-700' : 'text-gray-600'">{{ o.t }}</button>
            </div>

            <div v-if="message" class="mt-3 rounded-lg px-4 py-2.5 text-sm font-medium"
                 :class="message.type === 'ok' ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-700'">{{ message.texte }}</div>

            <!-- ===== Scanner ===== -->
            <div v-show="onglet === 'scan'" class="mt-3 space-y-3">
                <div class="rounded-xl bg-white ring-1 ring-gray-200 p-3 sm:p-4 space-y-3">
                    <div v-if="cameraActive" class="relative rounded-lg overflow-hidden bg-black">
                        <video ref="video" playsinline muted class="w-full max-h-[45vh] object-cover"></video>
                        <div class="absolute inset-x-8 top-1/2 -translate-y-1/2 h-24 border-2 border-white/80 rounded-lg pointer-events-none"></div>
                        <button @click="fermerCamera" class="absolute top-2 right-2 bg-black/60 text-white text-xs px-3 py-1.5 rounded-full">Fermer</button>
                    </div>
                    <button v-else @click="ouvrirCamera"
                            class="w-full py-3 rounded-lg bg-indigo-600 text-white font-semibold text-base hover:bg-indigo-700">
                        📷 Scanner avec la caméra
                    </button>
                    <p v-if="cameraErreur" class="text-sm text-red-600">{{ cameraErreur }}</p>

                    <div class="flex gap-2">
                        <input ref="champCode" v-model="codeSaisi" @keydown.enter.prevent="traiterCode(codeSaisi)" inputmode="numeric"
                               placeholder="Douchette ou code-barres saisi…" autofocus
                               class="flex-1 rounded-lg border-gray-300 text-base focus:border-indigo-500 focus:ring-indigo-500"/>
                        <button @click="traiterCode(codeSaisi)" class="px-4 rounded-lg bg-gray-800 text-white text-sm font-semibold">OK</button>
                    </div>
                    <div class="relative">
                        <input v-model="recherche" @input="chercher" placeholder="Pas de code ? Chercher par nom…"
                               class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"/>
                        <div v-if="resultats.length" class="absolute z-20 mt-1 w-full rounded-lg bg-white shadow-lg ring-1 ring-black/5 max-h-64 overflow-auto">
                            <button v-for="p in resultats" :key="p.id" @click="choisir(p)" class="w-full text-left px-3 py-2 text-sm hover:bg-indigo-50">
                                {{ p.label }} <span class="text-gray-400">{{ p.dosage }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Produit trouvé : quantité, péremption, lot -->
                <div v-if="enCours" class="rounded-xl bg-white ring-2 ring-indigo-400 p-4 space-y-3">
                    <div>
                        <div class="font-bold text-gray-900 text-lg leading-tight">{{ enCours.label }}</div>
                        <div class="text-xs text-gray-500">{{ enCours.barcode }} <span v-if="enCours.deja">· déjà compté : {{ enCours.deja }}</span></div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="col-span-2 sm:col-span-1">
                            <span class="text-xs font-medium text-gray-600">Quantité (boîtes)</span>
                            <div class="mt-1 flex items-center gap-2">
                                <button type="button" @click="saisie.qte = Math.max(1, saisie.qte - 1)" class="w-12 h-12 rounded-lg bg-gray-100 text-xl font-bold">−</button>
                                <input ref="champQte" v-model.number="saisie.qte" type="number" min="1" inputmode="numeric" @keydown.enter.prevent="valider"
                                       class="w-full h-12 text-center text-xl font-bold rounded-lg border-gray-300"/>
                                <button type="button" @click="saisie.qte++" class="w-12 h-12 rounded-lg bg-gray-100 text-xl font-bold">+</button>
                            </div>
                        </label>
                        <label>
                            <span class="text-xs font-medium text-gray-600">Péremption (MM/AA)</span>
                            <input :value="saisie.expiration" @input="masqueDate" inputmode="numeric" placeholder="08/27" @keydown.enter.prevent="valider"
                                   class="mt-1 w-full h-12 text-center text-lg rounded-lg border-gray-300"/>
                        </label>
                        <label>
                            <span class="text-xs font-medium text-gray-600">Lot (facultatif)</span>
                            <input v-model="saisie.lot" @keydown.enter.prevent="valider" class="mt-1 w-full h-12 rounded-lg border-gray-300"/>
                        </label>
                        <label class="col-span-2 sm:col-span-1">
                            <span class="text-xs font-medium text-gray-600">Prix de vente (DH)</span>
                            <input v-model.number="saisie.prix" type="number" step="0.01" inputmode="decimal" @keydown.enter.prevent="valider"
                                   class="mt-1 w-full h-12 rounded-lg border-gray-300"/>
                        </label>
                    </div>
                    <div class="flex gap-2">
                        <button @click="valider" :disabled="occupe" class="flex-1 h-12 rounded-lg bg-emerald-600 text-white font-semibold text-base disabled:opacity-50">Ajouter au stock</button>
                        <button @click="annulerSaisie" class="px-4 h-12 rounded-lg bg-gray-100 text-gray-700 font-medium">Annuler</button>
                    </div>
                </div>

                <!-- Code inconnu : fiche minimale -->
                <div v-if="inconnu" class="rounded-xl bg-white ring-2 ring-amber-400 p-4 space-y-3">
                    <div class="text-sm text-amber-800">Code <b>{{ inconnu.code }}</b> inconnu. Créez la fiche :</div>
                    <input v-model="nouveau.label" placeholder="Désignation" class="w-full h-11 rounded-lg border-gray-300"/>
                    <input v-model.number="nouveau.prix_public" type="number" step="0.01" inputmode="decimal" placeholder="Prix de vente (DH)" class="w-full h-11 rounded-lg border-gray-300"/>
                    <div class="flex gap-2">
                        <button @click="creerProduit" class="flex-1 h-11 rounded-lg bg-amber-600 text-white font-semibold">Créer et compter</button>
                        <button @click="annulerSaisie" class="px-4 h-11 rounded-lg bg-gray-100 text-gray-700">Ignorer</button>
                    </div>
                </div>
            </div>

            <!-- ===== Excel ===== -->
            <div v-show="onglet === 'excel'" class="mt-3 rounded-xl bg-white ring-1 ring-gray-200 p-4 space-y-4">
                <ol class="text-sm text-gray-700 space-y-1 list-decimal ps-5">
                    <li>Téléchargez le modèle (il contient déjà vos produits), ou utilisez l'export de votre ancien logiciel.</li>
                    <li>Remplissez <b>Quantité</b> et <b>Péremption</b> (08/27). Le lot est facultatif.</li>
                    <li>Produit inconnu : mettez sa désignation et son prix, il sera créé.</li>
                </ol>
                <a :href="route('inventaire.modele')" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-gray-100 text-sm font-semibold text-gray-800 hover:bg-gray-200">
                    ⬇ Télécharger le modèle Excel
                </a>
                <div class="flex flex-col sm:flex-row gap-2">
                    <input ref="fichier" type="file" accept=".xlsx,.xls,.csv" class="flex-1 text-sm"/>
                    <button @click="importer" :disabled="envoi" class="px-5 py-2.5 rounded-lg bg-indigo-600 text-white text-sm font-semibold disabled:opacity-50">
                        {{ envoi ? 'Import en cours…' : 'Importer' }}
                    </button>
                </div>
                <div v-if="rapport" class="rounded-lg bg-gray-50 p-3 text-sm space-y-1">
                    <div><b>{{ rapport.ajoutees }}</b> lignes ajoutées ({{ rapport.boites }} boîtes), <b>{{ rapport.creees }}</b> produits créés, {{ rapport.ignorees }} lignes sans quantité ignorées.</div>
                    <div v-if="rapport.erreurs.length" class="text-red-700">
                        <div class="font-semibold">{{ rapport.erreurs.length }} lignes refusées :</div>
                        <ul class="max-h-48 overflow-auto">
                            <li v-for="e in rapport.erreurs" :key="e.ligne">Ligne {{ e.ligne }} : {{ e.motif }}</li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- ===== Dernières lignes ===== -->
            <div class="mt-4 rounded-xl bg-white ring-1 ring-gray-200">
                <div class="px-4 py-3 border-b border-gray-100 text-sm font-semibold text-gray-700">Dernières saisies</div>
                <div v-if="!lignes.length" class="px-4 py-6 text-sm text-gray-400 text-center">Rien encore compté.</div>
                <ul class="divide-y divide-gray-100">
                    <li v-for="l in lignes" :key="l.id" class="px-4 py-2.5 flex items-center gap-3">
                        <div class="flex-1 min-w-0">
                            <div class="text-sm font-medium text-gray-900 truncate">{{ l.produit }}</div>
                            <div class="text-xs text-gray-500">Pér. {{ fmtDate(l.expiration) }}<span v-if="l.lot"> · lot {{ l.lot }}</span> · {{ l.heure }}</div>
                        </div>
                        <div class="text-base font-bold text-gray-900">× {{ l.qte }}</div>
                        <button @click="supprimer(l)" class="text-gray-400 hover:text-red-600 text-lg px-1" title="Retirer">✕</button>
                    </li>
                </ul>
            </div>
        </div>
    </AppLayout>
</template>
