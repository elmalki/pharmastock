<template>
    <div class="mt-6">
        <!-- Réception rapide : chaque boîte scannée ajoute le produit (fiche créée depuis le référentiel si besoin) -->
        <div class="mb-4">
            <label class="mb-1 block text-xs font-semibold uppercase tracking-wider text-gray-500">Scanner les boîtes reçues</label>
            <input v-model="scan" type="text" autocomplete="off" @keydown.enter.prevent="scannerBoite"
                   class="block w-full rounded-xl border border-gray-300 px-4 py-2.5 font-mono tracking-wider focus:border-emerald-500 focus:ring-emerald-500"
                   placeholder="Scannez le code-barres de la boîte, puis Entrée">
            <ScanCamera class="mt-2" titre="Scanner les boîtes avec la caméra" @code="scannerCamera"/>
            <p v-if="message" class="mt-1 text-xs" :class="messageOk ? 'text-emerald-700' : 'text-red-700'">{{ message }}</p>
        </div>
        <v-layout row>
            <v-autocomplete
                multiple
                clearable
                chips
                closable-chips
                return-object
                v-model="selected"
                :items="items"
                :item-title="searchLabel"
                :auto-select-first="true"
                clear-on-select
                class="bg-white"
                label="Produits"
                variant='outlined'
            >
                <template v-slot:chip="{ props, item }">
                    <v-chip
                        v-bind="props" color="amber" variant="flat" ></v-chip>
                </template>
            </v-autocomplete>
        </v-layout>
        <div class="mt-10 grid grid-cols-1 gap-x-3 gap-y-3 sm:grid-cols-2">
            <ProductInput v-for="product in selected" :entree="product.entree" :id="product.id"
                          :label="product.label" :perissable="product.perissable"
                          @remove-item="(id)=>removeProduct(id)"></ProductInput>
        </div>

    </div>
</template>

<script setup>
import 'vuetify/styles'
import {ref, watch} from 'vue'
import ProductInput from "@/Pages/Produits/product-input.vue";
import {usePage} from '@inertiajs/vue3';
import ScanCamera from '@/Components/ScanCamera.vue';
import {lireCodeBoite} from '@/Components/gs1.js';
const emit = defineEmits(['selected'])
const props = defineProps({produits:Array})
let produits = []
const items = ref([])
const expirationDate = {}
axios.get('/api/produits').then(response => {
    produits = response.data;
    items.value = produits
    produits.forEach((el) => {
        el.entree = {expirationDate: null, qte: null, n_lot: null, prix_achat: null, prix_vente: null, tva: null};
    });
})
props.produits?.forEach(el=>el.entree=el.pivot)
const selected = ref(props.produits)

watch(selected, async (newVal, oldVal) => {
    // Find newly added products (in newVal but not in oldVal)
    const oldIds = new Set((oldVal || []).map(p => p.id));
    const newProducts = (newVal || []).filter(p => !oldIds.has(p.id));

    // Fetch last lot prices for each new product
    await Promise.all(newProducts.map(product =>
        axios.post('/api/lastLot', {id: product.id}).then(r => {
            if (r.data) {
                product.entree.prix_achat = r.data.prix_achat;
                product.entree.prix_vente = r.data.prix_vente;
                product.entree.tva = r.data.tva;
            }
        }).catch(() => {})
    ));

    emit('selected', selected.value);
})
const AZERTY = {'&': '1', 'é': '2', '"': '3', "'": '4', '(': '5', '-': '6', 'è': '7', '_': '8', 'ç': '9', 'à': '0'};
const corrigerAzerty = (code) => /\d/.test(code) || !/^[&é"'(\-è_çà]+$/.test(code) ? code : [...code].map(c => AZERTY[c]).join('');
const scan = ref('')
const message = ref('')
const messageOk = ref(true)
// Chaque boîte scannée compte pour 1 ; le DataMatrix remplit aussi le lot et la péremption.
let lu = {expiration: null, lot: null}
const ajouterAuPanier = (produit, origine) => {
    const deja = selected.value?.find(p => p.id === produit.id)
    if (!deja) {
        selected.value = [...(selected.value || []), produit]
    }
    const e = (deja ?? produit).entree
    e.qte = (parseInt(e.qte) || 0) + 1
    if (lu.lot && !e.n_lot) e.n_lot = lu.lot
    if (lu.expiration && !e.expirationDate) {
        const [a, m, j] = lu.expiration.split('-').map(Number)
        e.expirationDate = new Date(a, m - 1, j, 12)
    }
    messageOk.value = true
    message.value = `${produit.label} ${deja ? '' : origine + ' '}: ${e.qte} boîte${e.qte > 1 ? 's' : ''}.`
        + (lu.lot || lu.expiration ? ` Lot ${lu.lot ?? '—'}, péremption ${lu.expiration ?? '—'} lus sur la boîte.` : ' Vérifiez le lot et la péremption ci-dessous.')
}
function scannerCamera(c) {
    scan.value = c.brut
    scannerBoite()
}
async function scannerBoite() {
    const brut = scan.value.trim()
    scan.value = ''
    if (!brut) return
    const boite = lireCodeBoite(corrigerAzerty(brut))
    lu = {expiration: boite.expiration, lot: boite.lot}
    const code = boite.ean
    const connu = produits.find(p => p.barcode === code)
    if (connu) return ajouterAuPanier(connu, 'ajouté')
    if (usePage().props.officine?.para) {
        messageOk.value = false
        message.value = `Code ${code} inconnu : créez le produit dans Produits (marque, gamme, prix).`
        return
    }
    try {
        const [reference] = (await axios.get('/api/referentiel', {params: {q: code}})).data
        if (!reference) {
            messageOk.value = false
            message.value = `Code ${code} inconnu : créez le produit dans Produits.`
            return
        }
        const produit = (await axios.post(`/api/referentiel/${reference.id}/produit`)).data
        produit.entree = {expirationDate: null, qte: null, n_lot: null, prix_achat: null, prix_vente: reference.ppv ?? null, tva: null}
        produits.push(produit)
        items.value = [...produits]
        ajouterAuPanier(produit, 'créé depuis le référentiel (prix 2014 à vérifier)')
    } catch {
        messageOk.value = false
        message.value = 'Erreur pendant la recherche du code.'
    }
}

const removeProduct = (id) => {
    selected.value = selected.value.filter(_ => _.id !== id)
}

function searchLabel(item) {
    return item.label+'('+item.barcode+')'
}

</script>
<style>
[type='text']:focus, input:where(:not([type])):focus, [type='email']:focus, [type='url']:focus, [type='password']:focus, [type='number']:focus, [type='date']:focus, [type='datetime-local']:focus, [type='month']:focus, [type='search']:focus, [type='tel']:focus, [type='time']:focus, [type='week']:focus, [multiple]:focus, textarea:focus, select:focus {
    --tw-ring-color: gray;
    --tw-shadow-colored: gray !important;
    border-color:gray !important;
}
</style>
