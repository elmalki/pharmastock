// Lecture d'un code de boîte : EAN-13 simple, ou DataMatrix GS1 des médicaments
// (01 = GTIN-14, 17 = péremption AAMMJJ, 10 = lot). Même logique que App\Services\Inventaire::lireCode.
const GS = '\x1D';

export function lireCodeBoite(brut) {
    let c = String(brut ?? '').trim().replace(/^\](d2|C1|Q3|e0)/, '');
    if (c.startsWith('(')) {
        c = c.replace(/\((\d{2,4})\)/g, (_, ai) => GS + ai).replace(/^\x1D/, '');
    }
    if (!/^01\d{14}/.test(c)) return {ean: c, expiration: null, lot: null};

    let ean = c.slice(2, 16), expiration = null, lot = null, reste = c.slice(16);
    if (ean.startsWith('0')) ean = ean.slice(1);
    while (reste.length) {
        if (reste[0] === GS) { reste = reste.slice(1); continue; }
        const ai = reste.slice(0, 2);
        if (ai === '17' || ai === '11' || ai === '15') {
            const v = reste.slice(2, 8);
            reste = reste.slice(8);
            if (ai === '17') expiration = dateGs1(v);
        } else if (ai === '10' || ai === '21') {
            const fin = reste.indexOf(GS, 2);
            const v = fin === -1 ? reste.slice(2) : reste.slice(2, fin);
            reste = fin === -1 ? '' : reste.slice(fin + 1);
            if (ai === '10') lot = v.slice(0, 20);
        } else {
            break;
        }
    }
    return {ean, expiration, lot};
}

/** AAMMJJ → « AAAA-MM-JJ » ; jour 00 = fin du mois. */
function dateGs1(v) {
    if (!/^\d{6}$/.test(v)) return null;
    const a = 2000 + +v.slice(0, 2), m = +v.slice(2, 4);
    let j = +v.slice(4, 6);
    if (m < 1 || m > 12) return null;
    if (j === 0) j = new Date(a, m, 0).getDate();
    return `${a}-${String(m).padStart(2, '0')}-${String(j).padStart(2, '0')}`;
}
