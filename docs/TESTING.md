# Testy vývojové kostry

```bash
composer test
npm ci
npx playwright install chromium
npm run test:e2e
```

PHP testy ověřují přihlašovací základ, zachování existujícího účtu, logování, rate limit, časové převody a zákaz původního workeru. Test migrace 021 ověřuje odstranění naplněných modulových tabulek se zapnutými cizími klíči, zachování účtu a relace, opakovatelnost a aktuální schéma při nové instalaci. Testy starých modulů jsou dostupné v main; nejsou součástí nové kostry.

Playwright připraví vlastní SQLite v storage/e2e.sqlite a server localhost:3001. Ověřuje prázdné stránky nedokončených sekcí, přeškrtnuté menu, nepřítomnost dialogů a automatických API volání, nedostupnost starých endpointů, přihlášení/odhlášení a mobilní navigaci. Test poznámek pokrývá založení složky, zápis poznámky a zařazení rychlé myšlenky do složky i mezi nezařazené. tools/test-router.php nečte skutečný config.php.

Čistou instalaci bez vývojových závislostí lze na Windows zkontrolovat příkazem pwsh -NoProfile -File tools/test-clean-install.ps1. Pracuje pouze v novém soukromém adresáři v storage.

Scénář registračních značek ověřuje přihlášení, ochranu CSRF, odmítnutí neplatného obrázku a uložení značky bez fotky. V testech se MyCDN nekontaktuje.

Před commitem použijte composer validate --strict, composer audit a node tools/check-secrets.mjs --staged. Databázový slovník obnoví tools/schema-doc.php z migrací v paměťové SQLite. Během této fáze se žádné testy ani přípravné migrace nespouštějí nad produkční databází.
