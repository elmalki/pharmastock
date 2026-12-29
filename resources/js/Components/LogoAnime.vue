<script setup>
// Logo Lfarmaçien animé : le croissant se trace, la coupe d'Hygie monte, puis le serpent grimpe
// autour du pied de la coupe jusqu'en haut. Ensuite, en boucle : il reste un moment en haut (balancement,
// reflet, langue), redescend jusqu'au pied de la coupe, puis remonte. Un éclat traverse le logo de temps en temps.
// Même dessin que public/logo-lfarmacien.svg. Sans animation si l'appareil demande moins de mouvement.
defineProps({
    fond: { type: Boolean, default: true }, // carré émeraude derrière le dessin
});
const id = `lf${Math.random().toString(36).slice(2, 8)}`;
</script>

<template>
    <svg class="logo-anime" viewBox="0 0 512 512" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Lfarmaçien">
        <defs>
            <linearGradient :id="`${id}-or`" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#FFE3A3" /><stop offset=".55" stop-color="#E7B04F" /><stop offset="1" stop-color="#B9802A" />
            </linearGradient>
            <linearGradient :id="`${id}-em`" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#16B866" /><stop offset="1" stop-color="#04502B" />
            </linearGradient>
            <radialGradient :id="`${id}-lum`" cx=".28" cy=".2" r=".75">
                <stop offset="0" stop-color="#fff" stop-opacity=".22" /><stop offset="1" stop-color="#fff" stop-opacity="0" />
            </radialGradient>
            <linearGradient :id="`${id}-eclat`" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" stop-color="#fff" stop-opacity="0" />
                <stop offset=".5" stop-color="#fff" stop-opacity=".45" />
                <stop offset="1" stop-color="#fff" stop-opacity="0" />
            </linearGradient>
            <clipPath :id="`${id}-carre`"><rect width="512" height="512" rx="112" /></clipPath>
            <filter :id="`${id}-ombre`" x="-20%" y="-20%" width="140%" height="140%">
                <feDropShadow dx="0" dy="6" stdDeviation="7" flood-color="#000" flood-opacity=".28" />
            </filter>
        </defs>

        <g v-if="fond" class="la-carre">
            <rect width="512" height="512" rx="112" :fill="`url(#${id}-em)`" />
            <rect width="512" height="512" rx="112" :fill="`url(#${id}-lum)`" />
        </g>

        <!-- Croissant -->
        <g class="la-croissant">
            <path transform="translate(34 4)" d="M332.6 99.9 A196 196 0 1 0 332.6 412.1 A166 166 0 1 1 332.6 99.9 Z" :fill="`url(#${id}-or)`" />
        </g>

        <g transform="translate(34 4) translate(298 228) scale(1.1)">
            <!-- Coupe d'Hygie -->
            <g class="la-coupe" :filter="`url(#${id}-ombre)`">
                <g fill="#FFFFFF">
                    <path d="M-132 -10 C-112 2 112 2 132 -10 C122 -2 106 4 96 12 C78 56 44 80 0 82 C-44 80 -78 56 -96 12 C-106 4 -122 -2 -132 -10 Z" />
                    <rect x="-7" y="78" width="14" height="52" />
                    <ellipse cx="0" cy="84" rx="15" ry="5.5" />
                    <path d="M-62 152 C-34 148 -14 142 -10 128 L10 128 C14 142 34 148 62 152 Z" />
                </g>
            </g>

            <!-- Serpent : il grimpe de la queue (en bas) jusqu'à la tête -->
            <g class="la-vivant">
            <path class="la-serpent" pathLength="1" d="M20 118 C6 124 -22 114 -20 104 C-18 94 24 98 22 86 C20 74 -22 80 -20 64 C-18 46 30 44 28 18 C26 -8 -36 -18 -36 -54 C-36 -90 -2 -112 24 -100 C36 -94 42 -84 41 -74"
                  fill="none" stroke="#05502C" stroke-width="21" stroke-linecap="round" stroke-linejoin="round" />
            <path class="la-serpent" pathLength="1" d="M20 118 C6 124 -22 114 -20 104 C-18 94 24 98 22 86 C20 74 -22 80 -20 64 C-18 46 30 44 28 18 C26 -8 -36 -18 -36 -54 C-36 -90 -2 -112 24 -100 C36 -94 42 -84 41 -74"
                  fill="none" :stroke="`url(#${id}-or)`" stroke-width="12" stroke-linecap="round" stroke-linejoin="round" />

            <!-- Reflet qui remonte le long du corps, en boucle : le serpent a l'air de bouger -->
            <path class="la-reflet" pathLength="1" d="M20 118 C6 124 -22 114 -20 104 C-18 94 24 98 22 86 C20 74 -22 80 -20 64 C-18 46 30 44 28 18 C26 -8 -36 -18 -36 -54 C-36 -90 -2 -112 24 -100 C36 -94 42 -84 41 -74"
                  fill="none" stroke="#FFF6DA" stroke-opacity=".75" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" />
            <g class="la-tete">
                <path d="M42 -82 C54 -82 58 -66 52 -56 C48 -49 36 -49 32 -56 C26 -66 30 -82 42 -82 Z" fill="#05502C" transform="translate(42 -66) scale(1.26) translate(-42 66)" />
                <path d="M42 -82 C54 -82 58 -66 52 -56 C48 -49 36 -49 32 -56 C26 -66 30 -82 42 -82 Z" :fill="`url(#${id}-or)`" />
                <circle cx="47" cy="-66" r="3.4" fill="#FFFFFF" />
                <path class="la-langue" d="M42 -50 l-3 12 m3 -12 l4 11" stroke="#E5484D" stroke-width="2.6" stroke-linecap="round" fill="none" />
            </g>
            </g>
        </g>

        <!-- Éclat doré qui traverse le logo à la fin -->
        <g v-if="fond" :clip-path="`url(#${id}-carre)`">
            <rect class="la-eclat" x="-200" y="-100" width="160" height="720" :fill="`url(#${id}-eclat)`" transform="rotate(20 256 256)" />
        </g>
    </svg>
</template>

<style scoped>
.logo-anime * { transform-box: fill-box; }

.la-carre { transform-origin: center; animation: la-apparait .6s cubic-bezier(.2, .8, .2, 1.2) both; }
.la-croissant { transform-origin: 30% 50%; animation: la-croissant 1s .2s cubic-bezier(.2, .8, .2, 1) both; }
.la-coupe { transform-origin: 50% 100%; animation: la-monte .7s .7s cubic-bezier(.2, .8, .2, 1.15) both; }
/* Cycle de 7 s : monte (0–24 %), reste en haut (24–62 %), redescend (62–86 %), pause en bas */
.la-serpent { stroke-dasharray: 1; stroke-dashoffset: 1; animation: la-grimpe 7s 1.2s cubic-bezier(.45, .05, .35, 1) infinite both; }
.la-tete { transform-origin: 40% 60%; }
.la-langue { transform-origin: 50% 0; animation: la-langue 2.6s 3.2s ease-in-out infinite; }
.la-eclat { animation: la-eclat 8s 3s ease-in-out infinite both; }
/* En boucle après l'arrivée : balancement du serpent, reflet qui grimpe, tête qui hoche */
.la-vivant { transform-origin: 50% 100%; animation: la-balance 3.2s 3.1s ease-in-out infinite; }
.la-reflet { stroke-dasharray: .16 2; stroke-dashoffset: .16; opacity: 0; animation: la-reflet 7s 1.2s linear infinite both; }
.la-tete { animation: la-tete 7s 1.2s ease-in-out infinite both, la-hoche 3.2s 3.1s ease-in-out infinite; }

@keyframes la-apparait { from { opacity: 0; transform: scale(.85); } to { opacity: 1; transform: none; } }
@keyframes la-croissant { from { opacity: 0; transform: rotate(-70deg) scale(.8); } to { opacity: 1; transform: none; } }
@keyframes la-monte { from { opacity: 0; transform: translateY(40px) scale(.9); } to { opacity: 1; transform: none; } }
@keyframes la-grimpe { 0% { stroke-dashoffset: 1; } 24%, 62% { stroke-dashoffset: 0; } 86%, 100% { stroke-dashoffset: 1; } }
/* La tête sort quand le corps arrive en haut et rentre au début de la descente */
@keyframes la-tete {
    0%, 20% { opacity: 0; transform: scale(0) rotate(-25deg); }
    26%, 61% { opacity: 1; transform: none; }
    65%, 100% { opacity: 0; transform: scale(0) rotate(-25deg); }
}
@keyframes la-langue {
    0%, 82%, 100% { transform: scaleY(1); }
    86% { transform: scaleY(.2); }
    90% { transform: scaleY(1.25); }
    94% { transform: scaleY(.3); }
}
@keyframes la-eclat {
    0% { transform: translateX(0) rotate(20deg); opacity: 0; }
    3% { opacity: 1; }
    14%, 100% { transform: translateX(820px) rotate(20deg); opacity: 0; }
}
@keyframes la-balance { 0%, 100% { transform: rotate(0); } 30% { transform: rotate(-3deg); } 70% { transform: rotate(3deg); } }
@keyframes la-reflet {
    0%, 28% { stroke-dashoffset: .16; opacity: 0; }
    29% { stroke-dashoffset: .16; opacity: 1; }
    44% { stroke-dashoffset: -1; opacity: 1; }
    45% { stroke-dashoffset: .16; opacity: 0; }
    46% { stroke-dashoffset: .16; opacity: 1; }
    60% { stroke-dashoffset: -1; opacity: 1; }
    61%, 100% { stroke-dashoffset: -1; opacity: 0; }
}
@keyframes la-hoche { 0%, 100% { transform: rotate(0); } 25% { transform: rotate(-9deg) translateY(-2px); } 60% { transform: rotate(7deg); } }

@media (prefers-reduced-motion: reduce) {
    .logo-anime * { animation: none !important; stroke-dashoffset: 0 !important; }
    .la-reflet { display: none; }
    .la-eclat { display: none; }
}
</style>
