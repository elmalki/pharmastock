// Sur téléphone, les lignes des tableaux PrimeVue s'affichent en cartes (voir app.css).
// Chaque cellule reçoit data-label = le titre de sa colonne, pour l'afficher à côté de la valeur.
let prevu = false;

function etiqueter() {
    prevu = false;
    document.querySelectorAll('.p-datatable-table').forEach((table) => {
        const titres = [...table.querySelectorAll(':scope > thead > tr:last-child > th')].map(
            (th) => (th.querySelector('.p-datatable-column-title')?.textContent ?? th.textContent ?? '').trim(),
        );
        if (!titres.length) return;
        table.querySelectorAll(':scope > tbody > tr').forEach((tr) => {
            [...tr.children].forEach((td, i) => {
                const titre = td.colSpan > 1 ? '' : (titres[i] ?? '');
                if (td.getAttribute('data-label') !== titre) td.setAttribute('data-label', titre);
            });
        });
    });
}

export function etiqueterTableaux() {
    if (typeof window === 'undefined' || typeof MutationObserver === 'undefined') return;
    const planifier = () => {
        if (!prevu) {
            prevu = true;
            requestAnimationFrame(etiqueter);
        }
    };
    new MutationObserver(planifier).observe(document.body, { childList: true, subtree: true });
    planifier();
}
