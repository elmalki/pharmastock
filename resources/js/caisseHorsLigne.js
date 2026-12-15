// Caisse sans internet : tant que la page de vente reste ouverte, une coupure n'arrête pas la vente.
// - les produits et les lots en stock sont copiés sur l'appareil (localStorage) ;
// - une vente faite sans connexion est gardée sur l'appareil avec une clé unique, puis envoyée au retour d'internet
//   (le serveur ignore une clé déjà reçue : pas de vente en double).
import axios from 'axios';
import {ref} from 'vue';

const CLE_ATTENTE = 'ps_ventes_attente';
const CLE_PRODUITS = 'ps_produits';
const CLE_LOTS = 'ps_lots';

const lire = (cle, defaut) => {
    try { return JSON.parse(localStorage.getItem(cle)) ?? defaut; } catch { return defaut; }
};
const ecrire = (cle, valeur) => {
    try { localStorage.setItem(cle, JSON.stringify(valeur)); return true; } catch { return false; }
};

export const enLigne = ref(typeof navigator === 'undefined' ? true : navigator.onLine);
export const enAttente = ref(lire(CLE_ATTENTE, []));
export const envoiEnCours = ref(false);

const sansReseau = (e) => !e?.response;

export async function serveurJoignable() {
    if (!navigator.onLine) return (enLigne.value = false);
    try {
        await axios.get('/api/ping', {timeout: 4000});
        return (enLigne.value = true);
    } catch (e) {
        return (enLigne.value = !sansReseau(e));
    }
}

/** Produits : depuis le serveur (et copie gardée), ou la dernière copie si pas de connexion. */
export async function chargerProduits() {
    try {
        const {data} = await axios.get('/api/produits');
        ecrire(CLE_PRODUITS, data);
        axios.get('/api/lots-stock').then(r => ecrire(CLE_LOTS, r.data)).catch(() => {});
        return data;
    } catch (e) {
        const copie = lire(CLE_PRODUITS, null);
        if (copie && sansReseau(e)) { enLigne.value = false; return copie; }
        throw e;
    }
}

/** Lots en stock d'un produit (FEFO) : depuis le serveur, ou la copie de l'appareil si pas de connexion. */
export async function chargerLots(produitId) {
    try {
        const {data} = await axios.post('/api/getLots', {id: produitId});
        const lots = lire(CLE_LOTS, {});
        lots[produitId] = data;
        ecrire(CLE_LOTS, lots);
        return data;
    } catch (e) {
        if (!sansReseau(e)) throw e;
        enLigne.value = false;
        return (lire(CLE_LOTS, {})[produitId] ?? []).filter(l => l.qte > 0).map(l => ({...l}));
    }
}

/** Garde une vente sur l'appareil et retire du stock copié ce qui vient de sortir. */
export function garderVente(donnees) {
    const cle = crypto.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`;
    const liste = [...enAttente.value, {cle, quand: Date.now(), erreur: null, donnees: {...JSON.parse(JSON.stringify(donnees)), cle_locale: cle}}];
    ecrire(CLE_ATTENTE, liste);
    enAttente.value = liste;

    const lots = lire(CLE_LOTS, {});
    for (const p of donnees.produits ?? []) {
        for (const l of p.lots ?? []) {
            const copie = (lots[p.id] ?? []).find(x => x.id === l.id);
            if (copie) copie.qte = Math.max(0, copie.qte - (parseInt(l.sortie) || 0));
        }
    }
    ecrire(CLE_LOTS, lots);
    return cle;
}

export function oublierVente(cle) {
    const liste = enAttente.value.filter(v => v.cle !== cle);
    ecrire(CLE_ATTENTE, liste);
    enAttente.value = liste;
}

/** Envoie les ventes gardées, dans l'ordre. S'arrête à la première coupure. */
export async function envoyerEnAttente() {
    if (envoiEnCours.value || !enAttente.value.some(v => !v.erreur)) return;
    envoiEnCours.value = true;
    try {
        for (const v of [...enAttente.value]) {
            if (v.erreur) continue;
            try {
                await axios.post(route('ventes.store'), v.donnees, {headers: {Accept: 'application/json'}, timeout: 20000});
                oublierVente(v.cle);
                enLigne.value = true;
            } catch (e) {
                if (sansReseau(e)) { enLigne.value = false; break; }
                // Refusée par le serveur (stock, données) : on la garde avec le message, pour que le pharmacien voie.
                const msg = e.response?.data?.message || `Erreur ${e.response?.status}`;
                const liste = enAttente.value.map(x => x.cle === v.cle ? {...x, erreur: msg} : x);
                ecrire(CLE_ATTENTE, liste);
                enAttente.value = liste;
            }
        }
    } finally {
        envoiEnCours.value = false;
    }
}

let demarre = false;
/** À appeler une fois (layout) : renvoi au retour d'internet et toutes les 30 s s'il reste des ventes. */
export function demarrerEnvoi() {
    if (demarre || typeof window === 'undefined') return;
    demarre = true;
    window.addEventListener('online', () => { enLigne.value = true; envoyerEnAttente(); });
    window.addEventListener('offline', () => { enLigne.value = false; });
    setInterval(() => { if (enAttente.value.length) envoyerEnAttente(); }, 30000);
    envoyerEnAttente();
}
