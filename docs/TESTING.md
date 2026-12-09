# Vývoj a testy

## Lokální prostředí

```bash
composer install
php bin/console.php config:init
```

Pro vývoj lze použít vlastní MySQL/MariaDB nebo SQLite: v soukromém config.php nastavte database.driver=sqlite a sqlite_path na soubor v storage. Vyplňte owner identitu, spusťte migrace a vytvořte účet:

```bash
php bin/console.php migrate
php bin/console.php user:seed
composer serve
```

Volba user:seed --development je určena pouze pro lokální práci a vytváří dočasné heslo test. Produkční konfigurace ji odmítne. Existující účet se opakovaným seedem nemění.

## Automatické testy

```bash
composer test
npm ci
npx playwright install chromium
npm run test:e2e
```

PHPUnit používá izolovanou SQLite. Pokrývá služby, validaci, role, transakce, peněžní výpočty, časová pásma a serializaci dokumentů. Playwright spouští vlastní server na localhost:3001, připravuje storage/e2e.sqlite a ověřuje průchody UI, oprávnění, mobilní rozvržení a vybrané kontroly přístupnosti přes axe.

Testovací router tools/test-router.php nečte skutečný config.php. ARES má syntetický HttpClient fixture, e-mail a push nahrazují mock transporty. Testovací server ani fixture skripty nepatří do veřejného document rootu.

## MariaDB a instalace

Víceprocesové databázové scénáře spouští `php tools/mysql-integration.php`. Vyžadují samostatný lokální sandbox připravený nástroji mysql-sandbox-init.php nebo mysql-local-init.php. Runner přijímá pouze loopback server a označené jex_test_* schéma; nikdy nepoužívejte produkční konfiguraci. Ověřuje souběh vystavení, fronty, opakování, rezervací, opravných dokladů, vratek a zálohy/obnovy.

Na Windows ověřuje `pwsh -NoProfile -File tools/test-clean-install.ps1` instalaci bez vývojových závislostí do nového adresáře v storage, nové SQLite migrace, health a HTTP odpovědi. Kontroluje autoritativní classmap, verzovanou URL CSS a její MIME typ. Při záměrně neplatné verzi ověřuje, že chyba vrátí jediný HTML dokument bez zbytků rozepsané stránky. Původní config.php nekopíruje.

## Kontroly před commitem

```bash
composer validate --strict
composer audit
npm audit
node tools/check-secrets.mjs --staged
```

Secret scan porovnává připravené soubory s privátními hodnotami bez jejich vypisování a kontroluje obvyklé credential patterny i zakázané artefakty. Přesto vždy zkontrolujte vlastní diff. Pro změnu spouštějte relevantní doménové a UI testy; při změně sdílených služeb rozšiřte regresi.

Databázový slovník obnoví `php tools/schema-doc.php` z migrací v paměťové SQLite. `php tools/audit-money.php` naopak čte aktuální soukromě nakonfigurovanou databázi a ověřuje typy peněžních sloupců, bez zápisu dat.

PDF lze připravit k vizuální kontrole pomocí tools/pdf-review.php a tools/test-finance-proof.php. Používají vlastní konfiguraci a úložiště. Renderujte a zkontrolujte všechny strany, zejména českou diakritiku, tabulky, součty a zalamování delších názvů.
