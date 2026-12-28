// Langues de Lfarmaçien : français (langue source), arabe (rtl) et anglais.
// Les textes s'écrivent en français dans les pages : $t('Ventes'). La traduction vient de ar.js ou en.js ;
// un texte pas encore traduit reste en français (rien ne casse pendant qu'on traduit page par page).
// Le choix est gardé dans localStorage, mis dans l'URL (?lang=ar) et dans un cookie (pour le serveur).
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import ar from './ar';
import en from './en';

export const LANGUES = [
    { code: 'ar', court: 'ع', nom: 'العربية', dir: 'rtl' },
    { code: 'fr', court: 'FR', nom: 'Français', dir: 'ltr' },
    { code: 'en', court: 'EN', nom: 'English', dir: 'ltr' },
];
const DICOS = { ar, en };
const CLE = 'lfarmacien.langue';

function langueDepart() {
    if (typeof window === 'undefined') return 'fr';
    const url = new URLSearchParams(window.location.search).get('lang');
    if (LANGUES.some((l) => l.code === url)) return url;
    const gardee = window.localStorage?.getItem(CLE);
    return LANGUES.some((l) => l.code === gardee) ? gardee : 'fr';
}

export const etat = reactive({ langue: langueDepart() });

/** Traduit un texte français ; {nom} est remplacé par params.nom. */
export function t(texte, params = {}) {
    const dico = DICOS[etat.langue];
    let s = (dico && dico[texte]) || texte;
    for (const [k, v] of Object.entries(params)) s = s.replaceAll(`{${k}}`, v);
    return s;
}

function mettreUrl() {
    const url = new URL(window.location.href);
    if (etat.langue === 'fr') url.searchParams.delete('lang');
    else url.searchParams.set('lang', etat.langue);
    // Sur place : pas de rechargement, la page reste au même endroit.
    window.history.replaceState(window.history.state, '', url);
}

function appliquer() {
    const l = LANGUES.find((x) => x.code === etat.langue);
    document.documentElement.lang = l.code;
    document.documentElement.dir = l.dir;
    window.localStorage?.setItem(CLE, l.code);
    document.cookie = `langue=${l.code}; path=/; max-age=31536000; SameSite=Lax`;
    mettreUrl();
}

export function changerLangue(code) {
    if (!LANGUES.some((l) => l.code === code)) return;
    etat.langue = code;
    appliquer();
}

export default {
    install(app) {
        app.config.globalProperties.$t = t;
        app.config.globalProperties.$langue = etat;
        if (typeof window === 'undefined') return;
        appliquer();
        // Après chaque navigation Inertia, remettre ?lang= dans la nouvelle URL.
        router.on('navigate', () => etat.langue !== 'fr' && mettreUrl());
    },
};
