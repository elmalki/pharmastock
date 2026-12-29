# Lfarmaçien — app iPhone (coque Capacitor 8)

L'app iOS est une coque qui charge l'app web en ligne : **https://pharmastock.kmt-service.com** (`server.url` dans `capacitor.config.json`).
Rien du Laravel n'est embarqué : une mise à jour du site est visible dans l'app sans nouveau build.

- Nom : **Lfarmaçien** · bundle id : `com.kmtservice.lfarmacien` (à confirmer par l'utilisateur avant de créer la fiche App Store Connect).
- Icône : `resources/icon-1024.png` (1024×1024, RGB, sans transparence).
- Le projet `ios/` est dans la branche (Capacitor SPM). Build actuel : 1.0 (7) (plugin @capacitor/keyboard en resize native : la page se réduit au-dessus du clavier, fond clair #f4f6f5) ; build 6 : même coque que le 5 ; build 5 : même coque ; build 4 : même coque que le 3 ; build 3 : le menu « Patients » (pharma.kmt-service.com, Lfarmaçien Patients) s'ouvre dans l'app (server.allowNavigation).

## Sur le Mac (Xcode 26.3)

```bash
cd mobile
npm install
npx cap add ios          # Capacitor 8 : projet SPM, sans CocoaPods
npx cap sync ios
npx cap open ios
```

Dans Xcode :
1. Icône : `App/App/Assets.xcassets/AppIcon.appiconset` → remplacer l'image 1024 par `resources/icon-1024.png`.
2. Target App → Signing & Capabilities : équipe Apple de l'utilisateur, bundle id ci-dessus.
3. Version 1.0.0, build 1. Product → Archive → Distribute → App Store Connect → TestFlight (test interne).

Créer la fiche App Store Connect et envoyer le build demandent l'accord de l'utilisateur.
Notes : `~/.claude/notes/ios-app-store.md`.

## À savoir

- Test interne TestFlight : sans examen Apple. Test externe et App Store : examen ; une coque web seule risque un refus (règle 4.2).
- Android : `bash scripts/build-apk.sh` (JDK 21, SDK du PC) → `dist-apk/Lfarmacien.apk`, signé debug, à installer directement. Même coque et même config que l’iPhone.
- Les liens vers d'autres domaines (wa.me…) s'ouvrent dans Safari.
