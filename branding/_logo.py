# Génère le logo final Lfarmaçien (icône + nom) et la planche de présentation.
# Sortie : branding/logo/*.svg et branding/logo-final.html
import math, os

ICI = os.path.dirname(os.path.abspath(__file__))
SORTIE = os.path.join(ICI, 'logo')
os.makedirs(SORTIE, exist_ok=True)


def croissant(c1, r1, c2, r2):
    """Croissant = disque c1/r1 moins disque c2/r2 (ouvert à droite)."""
    (x1, y1), (x2, y2) = c1, c2
    d = math.hypot(x2 - x1, y2 - y1)
    a = (r1 * r1 - r2 * r2 + d * d) / (2 * d)
    h = math.sqrt(r1 * r1 - a * a)
    ux, uy = (x2 - x1) / d, (y2 - y1) / d
    px, py = x1 + a * ux, y1 + a * uy
    haut, bas = sorted([(px - h * uy, py + h * ux), (px + h * uy, py - h * ux)], key=lambda q: q[1])
    f = lambda p: f'{p[0]:.1f} {p[1]:.1f}'
    return f'M{f(haut)} A{r1} {r1} 0 1 0 {f(bas)} A{r2} {r2} 0 1 1 {f(haut)} Z'


CROISSANT = croissant((214, 256), 196, (276, 256), 166)

# Coupe d'Hygie, centrée en x = 0, bord du bol à y = 0.
BOL = ('M-132 -10 C-112 2 112 2 132 -10 C122 -2 106 4 96 12 '
       'C78 56 44 80 0 82 C-44 80 -78 56 -96 12 C-106 4 -122 -2 -132 -10 Z')
PIED = ('<rect x="-7" y="78" width="14" height="52"/>'
        '<ellipse cx="0" cy="84" rx="15" ry="5.5"/>'
        '<path d="M-62 152 C-34 148 -14 142 -10 128 L10 128 C14 142 34 148 62 152 Z"/>')
# Le serpent monte en s'enroulant autour du pied, passe devant le bol, et finit en col de cygne.
SERPENT = ('M20 118 C6 124 -22 114 -20 104 C-18 94 24 98 22 86 '
           'C20 74 -22 80 -20 64 C-18 46 30 44 28 18 C26 -8 -36 -18 -36 -54 '
           'C-36 -90 -2 -112 24 -100 C36 -94 42 -84 41 -74')
TETE = ('<path d="M42 -82 C54 -82 58 -66 52 -56 C48 -49 36 -49 32 -56 C26 -66 30 -82 42 -82 Z"/>')


def coupe(c_coupe, c_serpent, c_liseret, oeil='#fff'):
    return (f'<g fill="{c_coupe}"><path d="{BOL}"/>{PIED}</g>'
            f'<path d="{SERPENT}" fill="none" stroke="{c_liseret}" stroke-width="21" stroke-linecap="round" stroke-linejoin="round"/>'
            f'<g fill="{c_liseret}" transform="translate(42 -66) scale(1.26) translate(-42 66)">{TETE}</g>'
            f'<path d="{SERPENT}" fill="none" stroke="{c_serpent}" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"/>'
            f'<g fill="{c_serpent}">{TETE}</g>'
            f'<circle cx="47" cy="-66" r="3.4" fill="{oeil}"/>'
            f'<path d="M42 -50 l-3 12 m3 -12 l4 11" stroke="#E5484D" stroke-width="2.6" stroke-linecap="round" fill="none"/>')


DEGRADES = '''
  <linearGradient id="{p}or" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFE3A3"/><stop offset=".55" stop-color="#E7B04F"/><stop offset="1" stop-color="#B9802A"/></linearGradient>
  <linearGradient id="{p}emer" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#16B866"/><stop offset="1" stop-color="#04502B"/></linearGradient>
  <linearGradient id="{p}vertc" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#2BD47D"/><stop offset="1" stop-color="#0B8F4E"/></linearGradient>
  <linearGradient id="{p}nuit" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1C3766"/><stop offset="1" stop-color="#091628"/></linearGradient>
  <radialGradient id="{p}lum" cx=".28" cy=".2" r=".75"><stop offset="0" stop-color="#fff" stop-opacity=".22"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></radialGradient>
  <filter id="{p}ombre" x="-20%" y="-20%" width="140%" height="140%"><feDropShadow dx="0" dy="6" stdDeviation="7" flood-color="#000" flood-opacity=".28"/></filter>
'''

VARIANTES = {
    # nom : (fond, croissant, coupe, serpent, liseré du serpent, lumière)
    'emeraude': ('url(#{p}emer)', 'url(#{p}or)', '#FFFFFF', 'url(#{p}or)', '#05502C', True),
    'nuit':     ('url(#{p}nuit)', 'url(#{p}or)', 'url(#{p}vertc)', '#FFFFFF', '#0E2140', True),
    'blanc':    ('#FFFFFF', 'url(#{p}vertc)', '#13254A', '#0B8F4E', '#FFFFFF', False),
}


def icone(variante, p='', arrondi=112, plein=False):
    fond, cr, cp, sp, li, lum = [v.replace('{p}', p) if isinstance(v, str) else v for v in VARIANTES[variante]]
    rx = 0 if plein else arrondi
    oeil = '#0E2140' if variante == 'nuit' else '#FFFFFF'
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">'
            f'<defs>{DEGRADES.replace("{p}", p)}</defs>'
            f'<rect width="512" height="512" rx="{rx}" fill="{fond}"/>'
            + (f'<rect width="512" height="512" rx="{rx}" fill="url(#{p}lum)"/>' if lum else '')
            + f'<g transform="translate(34 4)">'
            f'<path d="{CROISSANT}" fill="{cr}"/>'
            f'<g transform="translate(298 228) scale(1.1)" filter="url(#{p}ombre)">{coupe(cp, sp, li, oeil)}</g>'
            f'</g></svg>')


def icone_adaptative(variante='emeraude', p='a', k=0.6):
    """Icône adaptative Android : fond plein + dessin réduit dans la zone sûre (cercle de 66/108)."""
    svg = icone(variante, p=p, plein=True)
    return svg.replace('<g transform="translate(34 4)">',
                       f'<g transform="translate(256 256) scale({k}) translate(-264.5 -256)"><g transform="translate(34 4)">').replace('</g></svg>', '</g></g></svg>')


# « ç » du nom : boîte 60 × 100, ligne de base y = 70. Croissant = « c », queue du serpent = cédille.
def glyphe_c(col_c, col_queue, p=''):
    return (f'<svg viewBox="4 0 41 100" class="g" aria-hidden="true">'
            f'<path d="M44 24 A26 26 0 1 0 44 64 A21 21 0 1 1 44 24 Z" fill="{col_c}"/>'
            f'<path d="M27 66 C40 68 40 77 33 81 C27 85 26 91 32 95" fill="none" stroke="{col_queue}" stroke-width="4.8" stroke-linecap="round"/>'
            f'<circle cx="32.6" cy="95.6" r="2.7" fill="{col_queue}"/></svg>')


def nom(col, col_c, col_queue):
    return f'<span class="nom" style="color:{col}">Lfarma{glyphe_c(col_c, col_queue)}ien</span>'


# Fichiers SVG autonomes
for v in VARIANTES:
    open(os.path.join(SORTIE, f'lfarmacien-icone-{v}.svg'), 'w', encoding='utf-8').write(icone(v, p=v[0]))
    open(os.path.join(SORTIE, f'lfarmacien-icone-{v}-carre.svg'), 'w', encoding='utf-8').write(icone(v, p=v[0], plein=True))

open(os.path.join(SORTIE, 'lfarmacien-icone-emeraude-adaptative.svg'), 'w', encoding='utf-8').write(icone_adaptative())

# Petites icônes neutres pour l'écran du téléphone (pas de vraies marques)
APPS = [('#3B82F6', 'Messages', '<rect x="26" y="32" width="60" height="42" rx="12" fill="#fff"/><path d="M38 72 l-6 14 l18 -12" fill="#fff"/>'),
        ('#F59E0B', 'Photos', '<circle cx="56" cy="56" r="22" fill="none" stroke="#fff" stroke-width="9"/>'),
        ('#64748B', 'Réglages', '<circle cx="56" cy="56" r="14" fill="#fff"/><circle cx="56" cy="56" r="28" fill="none" stroke="#fff" stroke-width="8" stroke-dasharray="9 7"/>'),
        ('#EF4444', 'Agenda', '<rect x="28" y="30" width="56" height="54" rx="8" fill="#fff"/><rect x="28" y="30" width="56" height="14" rx="6" fill="#FCA5A5"/>'),
        ('#8B5CF6', 'Musique', '<path d="M46 34 v36 a10 10 0 1 1 -6 -9 V30 l30 -6 v36 a10 10 0 1 1 -6 -9 V32 Z" fill="#fff"/>'),
        ('#0EA5E9', 'Météo', '<circle cx="48" cy="48" r="16" fill="#FDE68A"/><rect x="38" y="56" width="44" height="22" rx="11" fill="#fff"/>'),
        ('#10B981', 'Caisse', '<rect x="30" y="38" width="52" height="36" rx="6" fill="#fff"/><circle cx="56" cy="56" r="8" fill="#10B981"/>'),
        ]


def app_neutre(c, glyphe):
    return f'<svg viewBox="0 0 112 112"><rect width="112" height="112" rx="26" fill="{c}"/>{glyphe}</svg>'


icones_tel = ''.join(f'<div class="app"><div class="ic">{app_neutre(c, g)}</div><span>{n}</span></div>' for c, n, g in APPS[:4])
icones_tel += f'<div class="app"><div class="ic">{icone("emeraude", p="t")}</div><span>Lfarmaçien</span></div>'
icones_tel += ''.join(f'<div class="app"><div class="ic">{app_neutre(c, g)}</div><span>{n}</span></div>' for c, n, g in APPS[4:])

tailles = ''.join(f'<div class="t"><div style="width:{s}px;height:{s}px">{icone("emeraude", p=f"s{s}")}</div><small>{s} px</small></div>' for s in (16, 32, 48, 72, 120))
tailles_n = ''.join(f'<div class="t"><div style="width:{s}px;height:{s}px">{icone("nuit", p=f"n{s}")}</div><small>{s} px</small></div>' for s in (16, 32, 48, 72, 120))

HTML = f'''<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Lfarmaçien — logo de l'application</title>
<style>
@font-face {{ font-family: 'Archivo Narrow'; font-weight: 700; src: url('archivo-narrow-latin-700-normal.woff2') format('woff2'); }}
* {{ box-sizing: border-box; margin: 0; }}
body {{ font-family: "Archivo Narrow", "Aptos Narrow", sans-serif; font-weight: 700; background: #08111F; color: #fff; padding: 28px; width: 1400px; }}
h1 {{ font-size: 30px; }} h1 b {{ color: #E7B04F; }}
.intro {{ color: #B9C6D8; font-size: 16px; margin: 6px 0 22px; font-weight: 600; }}
.rang {{ display: grid; gap: 20px; margin-bottom: 20px; }}
.r3 {{ grid-template-columns: repeat(3, 1fr); }}
.r2 {{ grid-template-columns: 1.15fr 1fr; align-items: start; }}
.panneau {{ border-radius: 22px; padding: 26px; overflow: hidden; position: relative; }}
.lab {{ font-size: 13px; letter-spacing: 3px; text-transform: uppercase; opacity: .7; margin-bottom: 16px; }}
.grande {{ width: 210px; height: 210px; margin: 6px auto 20px; filter: drop-shadow(0 18px 30px rgba(0,0,0,.35)); }}
.nom {{ font-size: 58px; line-height: 1; letter-spacing: -.8px; white-space: nowrap; display: inline-block; }}
.nom .g {{ height: 1em; width: .41em; vertical-align: -.3em; overflow: visible; }}
.centre {{ text-align: center; }}
.sous {{ font-size: 13px; letter-spacing: 3.4px; text-transform: uppercase; margin-top: 8px; opacity: .75; }}
.v-emer {{ background: linear-gradient(160deg, #0C9853, #04432A); }}
.v-nuit {{ background: linear-gradient(160deg, #142C52, #070F1D); }}
.v-blanc {{ background: #fff; color: #13254A; }}
/* téléphone */
.tel {{ width: 330px; height: 470px; border-radius: 46px; background: #000; padding: 12px; margin: 0 auto; box-shadow: 0 30px 60px rgba(0,0,0,.5); }}
.ecran {{ height: 100%; border-radius: 36px; background: linear-gradient(170deg, #1E4D7A, #0E2140 55%, #0A3B2A); padding: 56px 18px 0; position: relative; }}
.heure {{ position: absolute; top: 16px; left: 28px; font-size: 15px; }}
.grille-app {{ display: grid; grid-template-columns: repeat(4, 1fr); gap: 22px 10px; }}
.app {{ display: flex; flex-direction: column; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 600; color: #fff; }}
.app .ic {{ width: 60px; height: 60px; }} .app .ic svg {{ width: 100%; height: 100%; display: block; }}
.widget {{ margin-top: 26px; background: rgba(8,17,31,.82); border-radius: 22px; padding: 14px 16px; display: flex; gap: 12px; align-items: center; }}
.widget .ic {{ width: 44px; height: 44px; flex: none; }}
.widget b {{ font-size: 15px; display: block; }} .widget span {{ font-size: 12.5px; color: #B9C6D8; font-weight: 600; }}
/* page Facebook (maquette neutre) */
.fb {{ background: #fff; color: #13254A; border-radius: 22px; overflow: hidden; }}
.couv {{ height: 210px; background: linear-gradient(120deg, #04432A, #0C9853 60%, #13A862); position: relative; overflow: hidden; display: flex; align-items: center; padding-left: 250px; }}
.couv .deco {{ position: absolute; right: -60px; top: -70px; width: 360px; height: 360px; opacity: .14; }}
.couv .accroche {{ font-size: 34px; line-height: 1.1; color: #fff; position: relative; }}
.couv .accroche em {{ font-style: normal; color: #FFE3A3; }}
.profil {{ display: flex; gap: 18px; align-items: flex-start; padding: 0 26px 22px; margin-top: -70px; position: relative; }}
.rond {{ width: 168px; height: 168px; border-radius: 50%; overflow: hidden; border: 6px solid #fff; flex: none; box-shadow: 0 6px 18px rgba(0,0,0,.18); }}
.rond svg {{ width: 100%; height: 100%; display: block; }}
.profil h3 {{ font-size: 34px; margin-top: 80px; }} .profil p {{ color: #44526A; font-size: 15px; font-weight: 600; margin-top: 4px; }}
.bouton {{ display: inline-block; margin-top: 10px; background: #0B8F4E; color: #fff; padding: 9px 16px; border-radius: 10px; font-size: 15px; }}
/* tailles */
.tailles {{ display: flex; gap: 22px; align-items: flex-end; flex-wrap: wrap; }}
.t {{ display: flex; flex-direction: column; align-items: center; gap: 8px; }} .t svg {{ width: 100%; height: 100%; display: block; }}
.t small {{ font-size: 12px; opacity: .7; }}
.clair {{ background: #F2F5F9; color: #13254A; }}
.sombre {{ background: #0D1B30; }}
</style></head><body>
<h1>Lfarma<b>ç</b>ien — le logo de l'application</h1>
<p class="intro">Le hilal fait le « c » de Lfarmaçien, la coupe d'Hygie et son serpent sont au creux du hilal ; dans le nom, la queue du serpent devient la cédille. Une seule forme, en trois couleurs.</p>

<div class="rang r3">
  <div class="panneau v-emer centre"><div class="lab">Émeraude · couleur principale</div>
    <div class="grande">{icone("emeraude", p="a")}</div>
    {nom("#fff", "#E7B04F", "#FFE3A3")}<div class="sous">logiciel de pharmacie</div></div>
  <div class="panneau v-nuit centre"><div class="lab">Nuit · prestige</div>
    <div class="grande">{icone("nuit", p="b")}</div>
    {nom("#fff", "#E7B04F", "#2BD47D")}<div class="sous">comptoir · tiers payant · stock</div></div>
  <div class="panneau v-blanc centre"><div class="lab">Blanc · documents, factures</div>
    <div class="grande">{icone("blanc", p="c")}</div>
    {nom("#13254A", "#0B8F4E", "#0B8F4E")}<div class="sous">le logiciel de l'officine</div></div>
</div>

<div class="rang r2">
  <div class="fb">
    <div class="couv"><div class="deco">{icone("emeraude", p="d", plein=True)}</div>
      <div class="accroche">Le comptoir, le tiers payant<br>et le stock, <em>dans un seul logiciel.</em></div></div>
    <div class="profil"><div class="rond">{icone("emeraude", p="e", plein=True)}</div>
      <div><h3>Lfarmaçien</h3><p>Logiciel de pharmacie · Maroc</p><span class="bouton">Envoyer un message</span></div></div>
  </div>
  <div class="panneau sombre"><div class="lab">Sur le téléphone du pharmacien</div>
    <div class="tel"><div class="ecran"><span class="heure">9:41</span>
      <div class="grille-app">{icones_tel}</div>
      <div class="widget"><div class="ic">{icone("emeraude", p="w")}</div><div><b>Ventes du jour : 8 420 DH</b><span>3 produits à commander · 1 lot périme ce mois</span></div></div>
    </div></div></div>
</div>

<div class="rang r2">
  <div class="panneau clair"><div class="lab">Reste lisible en petit (onglet, favicon)</div><div class="tailles">{tailles}</div></div>
  <div class="panneau sombre"><div class="lab">Version nuit en petit</div><div class="tailles">{tailles_n}</div></div>
</div>
</body></html>'''

open(os.path.join(ICI, 'logo-final.html'), 'w', encoding='utf-8').write(HTML)
print('ok', CROISSANT)
