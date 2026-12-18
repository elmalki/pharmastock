# Génère le kit d'installation PharmaStock (Word + Excel), papier à en-tête KMT.
# Usage : python onboarding/_generer.py onboarding P:/Devs/kmt-site/public/favicon-512.png
import re, sys, os
from docx import Document
from docx.shared import Pt, Cm, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_COLOR_INDEX
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.oxml.ns import qn
from docx.oxml import OxmlElement
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment
from openpyxl.worksheet.datavalidation import DataValidation

OUT, LOGO = sys.argv[1], sys.argv[2]
os.makedirs(OUT, exist_ok=True)

NAVY = RGBColor(0x13, 0x25, 0x4A)
GOLD = RGBColor(0xC8, 0x92, 0x2E)
GREY = RGBColor(0x55, 0x5F, 0x6D)
FONT = "Aptos Narrow"
KMT = {
    "nom": "KMT Services Privé",
    "adresse": "Lotissement Al Firdaouss, N° 39, 87200 Biougra — Chtouka Aït Baha",
    "tel": "+212 671 891 892",
    "email": "contact@kmt-service.com",
    "web": "kmt-service.com",
}
CASE = "☐"


def shade(cell, hexcolor):
    shd = OxmlElement("w:shd")
    shd.set(qn("w:val"), "clear"); shd.set(qn("w:color"), "auto"); shd.set(qn("w:fill"), hexcolor)
    cell._tc.get_or_add_tcPr().append(shd)


def no_borders(table):
    b = OxmlElement("w:tblBorders")
    for e in ("top", "left", "bottom", "right", "insideH", "insideV"):
        el = OxmlElement(f"w:{e}"); el.set(qn("w:val"), "nil"); b.append(el)
    table._tbl.tblPr.append(b)


def runs(par, text, bold=False, size=None, color=None, italic=False):
    """[[...]] = à compléter (surligné jaune). **x** = gras."""
    for part in re.split(r"(\[\[.*?\]\]|\*\*.*?\*\*)", text):
        if not part:
            continue
        r = par.add_run()
        if part.startswith("[["):
            r.text = "[" + part[2:-2] + "]"; r.font.highlight_color = WD_COLOR_INDEX.YELLOW; r.bold = bold
        elif part.startswith("**"):
            r.text = part[2:-2]; r.bold = True
        else:
            r.text = part; r.bold = bold
        r.italic = italic; r.font.name = FONT
        if size: r.font.size = Pt(size)
        if color: r.font.color.rgb = color
    return par


class Doc:
    def __init__(self, fichier, titre_court):
        self.fichier = fichier
        d = self.d = Document()
        st = d.styles["Normal"]
        st.font.name = FONT; st.font.size = Pt(11)
        st.element.rPr.rFonts.set(qn("w:eastAsia"), FONT)
        st.paragraph_format.space_after = Pt(4); st.paragraph_format.line_spacing = 1.12
        s = d.sections[0]
        s.page_height, s.page_width = Cm(29.7), Cm(21)
        s.left_margin = s.right_margin = Cm(2.0)
        s.top_margin = Cm(3.4); s.bottom_margin = Cm(2.0)
        s.header_distance = Cm(0.9); s.footer_distance = Cm(0.8)
        t = s.header.add_table(1, 2, Cm(17)); no_borders(t)
        c0, c1 = t.rows[0].cells
        c0.width = Cm(2.2); c1.width = Cm(14.8)
        c0.paragraphs[0].add_run().add_picture(LOGO, width=Cm(1.8))
        p = c1.paragraphs[0]; p.alignment = WD_ALIGN_PARAGRAPH.RIGHT
        runs(p, "PharmaStock", bold=True, size=15, color=NAVY)
        p = c1.add_paragraph(); p.alignment = WD_ALIGN_PARAGRAPH.RIGHT
        runs(p, "Logiciel de gestion d'officine · " + KMT["nom"], size=9, color=GOLD)
        p = c1.add_paragraph(); p.alignment = WD_ALIGN_PARAGRAPH.RIGHT
        runs(p, f'Assistance : {KMT["tel"]} · {KMT["email"]}', size=8.5, color=GREY)
        for par in c1.paragraphs: par.paragraph_format.space_after = Pt(0)
        s.header.paragraphs[0].text = ""
        f = s.footer.paragraphs[0]; f.alignment = WD_ALIGN_PARAGRAPH.CENTER
        runs(f, f"{KMT['nom']} · {KMT['adresse']} · {KMT['web']}\n{titre_court}", size=7.5, color=GREY)

    def p(self, text="", bold=False, size=None, align=None, color=None, italic=False, after=None, before=None):
        par = self.d.add_paragraph(); runs(par, text, bold, size, color, italic)
        par.alignment = {"c": WD_ALIGN_PARAGRAPH.CENTER, "r": WD_ALIGN_PARAGRAPH.RIGHT,
                         "j": WD_ALIGN_PARAGRAPH.JUSTIFY}.get(align)
        if after is not None: par.paragraph_format.space_after = Pt(after)
        if before is not None: par.paragraph_format.space_before = Pt(before)
        return par

    def titre(self, text, sous=None):
        self.p(text, bold=True, size=18, color=NAVY, align="c", after=2)
        if sous: self.p(sous, size=10.5, color=GOLD, align="c", after=10)

    def h(self, text):
        par = self.p(text, bold=True, size=13, color=NAVY, before=10, after=3)
        par.paragraph_format.keep_with_next = True

    def h2(self, text):
        par = self.p(text, bold=True, size=11, color=GOLD, before=6, after=2)
        par.paragraph_format.keep_with_next = True

    def li(self, text, level=0):
        par = self.d.add_paragraph(style="List Bullet" if level == 0 else "List Bullet 2")
        runs(par, text); par.paragraph_format.space_after = Pt(2)

    def coche(self, text):
        """Ligne de liste à cocher."""
        par = self.d.add_paragraph()
        par.paragraph_format.left_indent = Cm(0.6); par.paragraph_format.first_line_indent = Cm(-0.6)
        par.paragraph_format.space_after = Pt(3)
        runs(par, CASE + "  ", size=12, color=NAVY); runs(par, text)

    def encadre(self, text, fond="FFF4DC"):
        t = self.d.add_table(1, 1); t.alignment = WD_TABLE_ALIGNMENT.CENTER
        c = t.cell(0, 0); shade(c, fond)
        lignes = text.split("\n")
        runs(c.paragraphs[0], lignes[0], size=10.5)
        for ln in lignes[1:]:
            runs(c.add_paragraph(), ln, size=10.5)
        for par in c.paragraphs: par.paragraph_format.space_after = Pt(2)
        self.d.add_paragraph().paragraph_format.space_after = Pt(2)

    def table(self, rows, widths, size=9.5, entete=True):
        t = self.d.add_table(rows=len(rows), cols=len(rows[0]))
        t.style = "Table Grid"; t.alignment = WD_TABLE_ALIGNMENT.CENTER
        for i, row in enumerate(rows):
            for j, val in enumerate(row):
                c = t.cell(i, j); c.width = Cm(widths[j])
                lignes = str(val).split("\n")
                par = c.paragraphs[0]; par.paragraph_format.space_after = Pt(1)
                tete = entete and i == 0
                runs(par, lignes[0], bold=tete, size=size, color=(RGBColor(255, 255, 255) if tete else None))
                for ln in lignes[1:]:
                    q = c.add_paragraph(); q.paragraph_format.space_after = Pt(1); runs(q, ln, size=size)
                if tete: shade(c, "13254A")
        self.d.add_paragraph().paragraph_format.space_after = Pt(2)

    def saut(self):
        self.d.add_page_break()

    def save(self):
        self.d.save(os.path.join(OUT, self.fichier)); print("ok", self.fichier)


# ---------------------------------------------------------------- 01 — à envoyer avant
d = Doc("01-A-preparer-avant-l-installation.docx", "Kit d'installation — 1. À préparer avant notre venue")
d.titre("Votre installation PharmaStock", "Ce qu'il faut préparer avant notre venue · une journée suffit pour démarrer")
d.p("Madame, Monsieur le Pharmacien,", after=4)
d.p("Nous installons PharmaStock dans votre officine le [[date de l'installation]], à partir de [[heure]]. "
    "Pour que tout soit prêt le soir même, merci de réunir les éléments ci-dessous. Le fichier Excel joint "
    "(« Fiche officine ») vous permet de tout noter au même endroit ; renvoyez-le-nous de préférence **trois jours avant**.", align="j")

d.h("1. L'identité de l'officine")
d.p("Elle figure sur les factures, les feuilles de soins et les bordereaux de tiers payant :")
for x in ["Nom de l'officine et nom du pharmacien titulaire",
          "Adresse et téléphone",
          "N° INPE de l'officine et ICE"]:
    d.coche(x)

d.h("2. Les personnes qui utiliseront PharmaStock")
d.p("Chaque personne a son propre compte : on ne partage jamais un mot de passe. Pour chacune : nom, adresse e-mail et rôle.")
d.table([["Rôle", "Pour qui", "Ce qu'il peut faire"],
         ["Administrateur", "Le titulaire", "Tout, y compris créer les comptes et voir la page Sécurité"],
         ["Pharmacien", "Pharmacien adjoint", "Ventes, achats, stock, tiers payant, page Sécurité"],
         ["Vendeur", "Préparateurs, vendeurs", "Ventes au comptoir et consultation du stock"]], [3.2, 4.3, 9.5])
d.encadre("**Double authentification obligatoire** pour l'Administrateur et les Pharmaciens : chacun doit avoir, le jour J, "
          "son **téléphone** avec l'application **Google Authenticator** (ou Microsoft Authenticator) déjà installée. "
          "À chaque connexion, PharmaStock demandera le code à 6 chiffres affiché par cette application. "
          "C'est ce qui protège les données de vos patients si un mot de passe est volé.")

d.h("3. Votre stock actuel")
d.p("Deux façons de reprendre le stock ; vous pouvez combiner les deux :")
d.li("**Par fichier Excel** : demandez à votre ancien logiciel un export du stock, ou remplissez le modèle joint "
     "(« Modèle stock initial »). Colonnes : Code-barres, Désignation, Quantité, Péremption (MM/AA), Lot, Prix de vente.")
d.li("**Par scan, le jour J** : on scanne les boîtes avec une douchette ou la caméra du téléphone. "
     "Le code DataMatrix des boîtes donne directement le lot et la date de péremption.")
d.p("La base des médicaments marocains (≈ 5 900 références) est déjà dans PharmaStock : quand un code-barres est connu, "
    "la désignation et le prix public se remplissent seuls. Les prix de cette base datent de 2014 : vérifiez-les pour vos produits.",
    italic=True, size=10, color=GREY)

d.h("4. Fournisseurs, clients en compte, tiers payant")
for x in ["**Fournisseurs** (grossistes, laboratoires) : société, contact, téléphone, adresse, e-mail",
          "**Clients en compte** (qui achètent à crédit) : nom et téléphone",
          "**Organismes de tiers payant** avec qui vous travaillez (AMO, mutuelles) : nom, taux de prise en charge, "
          "base de calcul (prix public ou prix de référence), tiers payant ou non. L'AMO-CNSS est déjà prévue."]:
    d.coche(x)

d.h("5. Le matériel")
for x in ["Un ordinateur ou une tablette au comptoir, avec **Google Chrome** à jour",
          "Une connexion internet (en cas de coupure, la caisse continue de vendre et envoie les ventes au retour du réseau)",
          "Une imprimante A4 pour les factures, feuilles de soins et bordereaux",
          "Facultatif : une douchette code-barres USB (la caméra d'un téléphone suffit pour commencer)",
          "Le téléphone Android du titulaire, pour l'application « PharmaStock Chef » (ventes et alertes en direct)"]:
    d.coche(x)

d.h("6. Les documents à signer le jour J")
d.p("Nous les apportons ; prévoyez le **cachet de l'officine** :")
for x in ["Le contrat de sous-traitance des données (loi 09-08) entre l'officine et KMT",
          "La déclaration CNDP de l'officine, déjà remplie, et le mandat qui nous permet de la déposer pour vous",
          "Le procès-verbal de mise en service, signé en fin de journée"]:
    d.coche(x)
d.p("Une question avant le jour J ? " + KMT["tel"] + " · " + KMT["email"], bold=True, color=NAVY, before=8)
d.save()

# ---------------------------------------------------------------- 02 — déroulé de la journée
d = Doc("02-Deroule-de-la-journee-d-installation.docx", "Kit d'installation — 2. Déroulé de la journée")
d.titre("Journée d'installation", "Liste à cocher, pour l'équipe KMT et le titulaire · officine : [[nom de l'officine]]")

d.h("Avant le jour J — côté KMT")
for x in ["Fiche officine reçue et complète (identité, comptes, fournisseurs, organismes)",
          "Espace de l'officine créé sur notre serveur : base de données à part, adresse en HTTPS",
          "Identité de l'officine renseignée (nom, titulaire, adresse, téléphone, INPE, ICE) — elle apparaît sur les documents",
          "Aucune donnée de démonstration dans l'espace du client",
          "Sauvegarde de nuit active pour cette base",
          "Fichier de stock reçu et contrôlé : colonnes reconnues, quantités en nombres entiers, péremptions lisibles (ex. 08/27)",
          "Contrat de sous-traitance, déclaration CNDP et mandat imprimés en deux exemplaires",
          "APK « PharmaStock Chef » à jour sur la clé USB ou le téléphone de l'intervenant"]:
    d.coche(x)

d.h("Matin (≈ 9 h – 12 h) — mise en route")
d.h2("Comptes et sécurité — 30 min")
for x in ["Le titulaire se connecte, change son mot de passe (10 caractères au moins, lettres et chiffres)",
          "Il active la double authentification (Profil → scanner le QR code avec l'application, saisir le code)",
          "Codes de récupération **imprimés ou recopiés** et rangés en lieu sûr par le titulaire (jamais par KMT)",
          "Création des autres comptes (menu du compte → Utilisateurs) avec le bon rôle",
          "Chaque pharmacien active à son tour sa double authentification",
          "Page **Sécurité** ouverte avec le titulaire : tous les comptes obligés ont la double authentification « Activée »"]:
    d.coche(x)
d.h2("Paramétrage — 30 min")
for x in ["Paramétrage → Fournisseurs : saisie des fournisseurs de la fiche",
          "Paramétrage → Clients : clients en compte",
          "Paramétrage → Catégories : quelques catégories utiles (facultatif)",
          "Tiers payant : vérifier l'AMO-CNSS (taux, base), ajouter les mutuelles de la fiche"]:
    d.coche(x)
d.h2("Stock initial — 1 h 30 à 2 h")
for x in ["Appro. → Inventaire initial → onglet **Importer Excel** : envoyer le fichier préparé",
          "Lire le compte rendu : lignes importées, lignes en erreur (n° de ligne et raison) ; corriger et renvoyer **seulement les lignes en erreur**",
          "Compléter au scan (onglet **Scanner**) ce qui manque : le DataMatrix donne lot et péremption",
          "Contrôle par sondage avec le titulaire : 10 produits pris au hasard (quantité, prix, péremption)",
          "Produits → Calendrier péremptions : vérifier que les dates sont cohérentes"]:
    d.coche(x)
d.encadre("**Attention :** chaque import **ajoute** du stock, il ne remplace pas. Envoyer deux fois le même fichier double les quantités. "
          "En cas d'erreur sur une ligne, on renvoie uniquement les lignes corrigées. "
          "Une ligne de l'inventaire ne peut être supprimée que si aucune boîte n'a encore été vendue.")

d.h("Après-midi (≈ 14 h – 17 h) — prise en main")
for x in ["Formation de 30 minutes avec toute l'équipe (voir la fiche « Formation »)",
          "**Première vente réelle** au comptoir, encaissée par un vendeur, en présence de l'intervenant",
          "Première vente avec tiers payant : part organisme / part patient, feuille de soins imprimée",
          "Essai sans internet : couper le Wi-Fi, faire une vente sur la page de vente restée ouverte, rétablir le Wi-Fi, vérifier qu'elle apparaît dans Ventes",
          "Premier approvisionnement saisi (une livraison du jour si possible)",
          "App « PharmaStock Chef » installée sur le téléphone du titulaire, connexion avec le code à 6 chiffres, notification de vente reçue",
          "Raccourci de PharmaStock sur l'écran d'accueil du poste du comptoir"]:
    d.coche(x)

d.h("Fin de journée")
for x in ["Caisse : le solde affiché correspond aux ventes du jour encaissées dans PharmaStock",
          "Contrat de sous-traitance et déclaration CNDP signés, cachet apposé ; un exemplaire reste à l'officine",
          "Procès-verbal de mise en service signé (page suivante)",
          "Rendez-vous de suivi fixé : appel à **J+1**, passage ou appel à **J+7**"]:
    d.coche(x)

d.h("Le lendemain et la première semaine — côté KMT")
for x in ["J+1 : la sauvegarde de la nuit existe pour cette base",
          "J+1 : appel au titulaire — questions, blocages, ventes de la veille bien remontées",
          "J+7 : revue du stock (produits sans prix, péremptions manquantes), des créances clients et des échéances fournisseurs",
          "J+30 : point avec le titulaire — utilisation par l'équipe, besoins, dépôt CNDP confirmé"]:
    d.coche(x)

d.saut()
d.titre("Procès-verbal de mise en service", "PharmaStock — " + KMT["nom"])
d.p("Officine : [[nom de l'officine]] — titulaire : [[nom du pharmacien]]", after=2)
d.p("Adresse : [[adresse]]", after=2)
d.p("Adresse de connexion : https://[[adresse de l'officine]]", after=2)
d.p("Date de mise en service : [[date]]", after=8)
d.table([["Point vérifié ensemble", "OK", "Remarque"],
         ["Comptes créés, un par personne", "", ""],
         ["Double authentification activée (titulaire et pharmaciens)", "", ""],
         ["Codes de récupération conservés par le titulaire", "", ""],
         ["Fournisseurs, clients en compte et organismes saisis", "", ""],
         ["Stock initial importé et contrôlé par sondage", "", ""],
         ["Vente, vente en tiers payant et approvisionnement testés", "", ""],
         ["Vente sans internet testée", "", ""],
         ["Application « PharmaStock Chef » installée", "", ""],
         ["Équipe formée (30 min)", "", ""]], [10.5, 1.3, 5.2])
d.p("Nombre d'articles en stock à la mise en service : [[nombre]] — valeur du stock : [[montant]] DH", before=4)
d.p("Réserves éventuelles : [[à compléter]]", after=14)
t = d.d.add_table(1, 2); no_borders(t)
for cell, txt in zip(t.rows[0].cells, ("Pour l'officine\nLe pharmacien titulaire\nSignature et cachet",
                                       "Pour KMT Services Privé\nL'intervenant, [[nom]]\nSignature")):
    for k, ln in enumerate(txt.split("\n")):
        par = cell.paragraphs[0] if k == 0 else cell.add_paragraph()
        runs(par, ln, bold=(k < 2), size=10.5); par.paragraph_format.space_after = Pt(1)
    cell.add_paragraph().paragraph_format.space_after = Pt(48)
d.save()

# ---------------------------------------------------------------- 03 — formation
d = Doc("03-Formation-30-minutes.docx", "Kit d'installation — 3. Formation de l'équipe (30 min)")
d.titre("Formation de l'équipe — 30 minutes", "Sur le vrai poste du comptoir, avec les vrais produits · chacun manipule")
d.table([["Temps", "Thème", "Ce qu'on montre", "Qui"],
         ["0–5 min", "Se connecter", "Adresse de PharmaStock, son propre compte, code à 6 chiffres pour titulaire et pharmaciens. "
          "Profil : changer son mot de passe. Ne jamais prêter son compte.", "Tous"],
         ["5–15 min", "Vendre", "Bouton vert **Nouvelle Vente** → scanner ou chercher → panier → client si besoin → mode de paiement "
          "(espèces, chèque, TPE, en compte, crédit…) → remise → **Calcul monnaie** → **Valider la vente**. "
          "Les boîtes qui périment en premier sortent en premier.", "Tous"],
         ["15–19 min", "Tiers payant", "Sur la vente : prise en charge AMO ou mutuelle, part organisme / part patient, "
          "feuille de soins. Menu **Tiers payant** : relevés, bordereaux, paiements, rejets.", "Pharmaciens"],
         ["19–23 min", "Recevoir une commande", "**Appro. → Nouvel approvisionnement** : fournisseur, n° de bon et de facture, "
          "produits, lot et péremption, échéance. **Échéances fournisseur** : ce qu'on doit payer et quand.", "Pharmaciens"],
         ["23–26 min", "Surveiller le stock", "**Produits** : liste, calendrier des péremptions, périmés. "
          "**Destockages** : sortir une boîte cassée ou périmée.", "Tous"],
         ["26–28 min", "Caisse", "Solde, entrées et sorties du jour, **Vider la caisse** (montant et motif).", "Titulaire"],
         ["28–30 min", "Piloter", "**Dashboard** : ventes du jour, bénéfice, créances, dettes, alertes. "
          "App **PharmaStock Chef**. Page **Sécurité** : comptes et connexions. Questions.", "Titulaire"]],
        [1.9, 2.7, 10.3, 2.1], size=9.5)
d.h("Trois exercices avant de partir")
d.li("Chaque vendeur fait seul une vente de deux produits, dont un scanné, payée en espèces avec rendu de monnaie.")
d.li("Un pharmacien fait une vente avec prise en charge AMO et imprime la feuille de soins.")
d.li("Un pharmacien saisit une petite livraison (deux produits, avec lot et péremption).")
d.h("Les bons réflexes")
d.li("Toujours scanner plutôt que chercher : moins d'erreurs de produit et de prix.")
d.li("Coupure d'internet : **ne pas fermer la page de vente**. Les ventes partent dès que le réseau revient.")
d.li("Un écran inhabituel, un message d'erreur : une photo avec le téléphone et un message à l'assistance.")
d.li("On se déconnecte en quittant un poste partagé.")

d.saut()
d.titre("Mémo comptoir", "À imprimer et à garder près du poste")
d.table([["Je veux…", "Je fais…"],
         ["Vendre", "Bouton vert **Nouvelle Vente** → scanner → **Valider la vente**"],
         ["Rendre la monnaie", "Sur la vente : **Calcul monnaie**"],
         ["Vendre à crédit", "Choisir le client, paiement **En compte** ou **Crédit**"],
         ["Tiers payant (AMO, mutuelle)", "Sur la vente : prise en charge → imprimer la feuille de soins"],
         ["Retrouver une vente", "Menu **Ventes**"],
         ["Recevoir une livraison", "**Appro. → Nouvel approvisionnement**"],
         ["Voir ce qui va périmer", "**Produits → Calendrier péremptions**"],
         ["Sortir une boîte abîmée", "**Destockages → Destocker**"],
         ["Voir la caisse", "Menu **Caisse**"],
         ["Internet coupé", "Garder la page de vente ouverte et continuer à vendre"],
         ["Mot de passe oublié / code perdu", "Le titulaire utilise un code de récupération ; sinon appeler l'assistance"]],
        [5.5, 11.5], size=11)
d.p("Assistance KMT : " + KMT["tel"] + " · " + KMT["email"], bold=True, color=NAVY, align="c", before=8)
d.save()

# ---------------------------------------------------------------- Excel
NAVYX, BLANC = "13254A", "FFFFFF"
tete_font = Font(name=FONT, bold=True, color=BLANC, size=11)
tete_fill = PatternFill("solid", fgColor=NAVYX)
note_font = Font(name=FONT, italic=True, color="555F6D", size=10)


def entete(ws, cols, largeurs, texte_cols=()):
    for i, (c, w) in enumerate(zip(cols, largeurs), 1):
        cell = ws.cell(row=1, column=i, value=c)
        cell.font, cell.fill = tete_font, tete_fill
        cell.alignment = Alignment(vertical="center", wrap_text=True)
        ws.column_dimensions[cell.column_letter].width = w
        if i in texte_cols:
            for r in range(2, 3001):
                ws.cell(row=r, column=i).number_format = "@"
    ws.row_dimensions[1].height = 30
    ws.freeze_panes = "A2"


# Modèle de stock : UNE seule feuille, en-têtes identiques au modèle de l'application (import direct).
wb = Workbook(); ws = wb.active; ws.title = "Stock"
entete(ws, ["Code-barres", "Désignation", "Quantité", "Péremption (MM/AA)", "Lot", "Prix de vente"],
       [18, 42, 11, 19, 16, 14], texte_cols=(1, 4, 5))
for r in range(2, 3001):
    ws.cell(row=r, column=6).number_format = "0.00"
dv = DataValidation(type="whole", operator="greaterThanOrEqual", formula1="0", allow_blank=True,
                    errorTitle="Quantité", error="Nombre entier de boîtes (0 ou plus).")
ws.add_data_validation(dv); dv.add("C2:C3000")
wb.save(os.path.join(OUT, "04-Modele-stock-initial.xlsx")); print("ok 04-Modele-stock-initial.xlsx")

# Fiche officine : à remplir par le pharmacien, saisie par KMT (pas d'import direct).
wb = Workbook(); ws = wb.active; ws.title = "Officine"
ws.column_dimensions["A"].width = 34; ws.column_dimensions["B"].width = 50
ws["A1"] = "Fiche officine — PharmaStock"; ws["A1"].font = Font(name=FONT, bold=True, size=14, color=NAVYX)
ws["A2"] = "À remplir et à renvoyer à KMT trois jours avant l'installation : " + KMT["email"]; ws["A2"].font = note_font
for i, lib in enumerate(["Nom de l'officine", "Pharmacien titulaire", "Adresse", "Ville", "Téléphone",
                         "N° INPE", "ICE", "Date d'installation souhaitée", "Nombre de postes au comptoir",
                         "Ancien logiciel (s'il y en a un)"], 4):
    ws.cell(row=i, column=1, value=lib).font = Font(name=FONT, bold=True)
    ws.cell(row=i, column=2).fill = PatternFill("solid", fgColor="FFF4DC")
    ws.cell(row=i, column=2).number_format = "@"

feuilles = [
    ("Utilisateurs", ["Nom et prénom", "Adresse e-mail", "Rôle (Administrateur / Pharmacien / Vendeur)", "Téléphone"],
     [28, 32, 38, 18], (4,), ("C", '"Administrateur,Pharmacien,Vendeur"')),
    ("Fournisseurs", ["Société", "Contact", "Téléphone", "Adresse", "E-mail"], [30, 24, 18, 40, 30], (3,), None),
    ("Clients en compte", ["Nom", "Téléphone"], [36, 18], (2,), None),
    ("Organismes", ["Nom (AMO, mutuelle…)", "Type (AMO / Mutuelle)", "Taux de prise en charge (%)",
                    "Base (Prix public / Prix de référence)", "Tiers payant (Oui / Non)"],
     [30, 22, 18, 30, 18], (), ("E", '"Oui,Non"')),
]
for nom, cols, larg, txt, liste in feuilles:
    w = wb.create_sheet(nom); entete(w, cols, larg, texte_cols=txt)
    if liste:
        v = DataValidation(type="list", formula1=liste[1], allow_blank=True); w.add_data_validation(v)
        v.add(f"{liste[0]}2:{liste[0]}300")
wb["Organismes"].append(["AMO – CNSS", "AMO", 70, "Prix de référence", "Non"])
wb.save(os.path.join(OUT, "05-Fiche-officine.xlsx")); print("ok 05-Fiche-officine.xlsx")
