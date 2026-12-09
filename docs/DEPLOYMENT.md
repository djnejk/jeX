# Instalace a nasazení

## Prostředí

Použijte 64bit PHP 8.3+ s PHP-FPM, Composer a MySQL 8+ nebo MariaDB 10.6+. Připojení vyžaduje pdo_mysql; knihovny dále používají mbstring, sodium, curl, dom, XML a ZIP s podporou AES256. Závislosti a dostupná rozšíření zkontrolujte příkazem `composer check-platform-reqs --no-dev`.

Aplikační adresář může být například /var/www/jex/current. Webový server musí zpřístupnit pouze jeho podadresář public/. Konfigurace, vendor, storage a databázové exporty zůstávají mimo document root.

## První instalace

```bash
composer install --no-dev --no-interaction --classmap-authoritative
php bin/console.php config:init
```

V novém config.php nastavte:

| Sekce | Nastavení |
|---|---|
| app | production=true, veřejné HTTPS base_url, náhodný key |
| database | Vlastní host, port, databáze, uživatel a heslo |
| owner | Přihlašovací jméno, e-mail a celé jméno hlavního účtu |
| session | secure=true pro HTTPS |
| billing | Neveřejný absolutní pdf_directory a případné povolení auto_issue_enabled |
| smtp | Server, šifrování, odesílatel a přístupové údaje pro odchozí e-mail |
| wirepusher | Device ID a povolení push kanálu |

config:init vygeneruje aplikační klíč a nepřepisuje existující soubor. Při přesunu instalace zachovejte původní klíč: používá se mimo jiné k dešifrování zpráv ve frontě. Přeneste také existující PDF archivy. Technické přístupy patří pouze do config.php, běžné fakturační údaje a preference lze spravovat v aplikaci.

Nastavte config.php například na root:www s oprávněním 640. Uživatel PHP-FPM musí mít přístup ke čtení konfigurace a zápisu do storage a session adresáře. Kód aplikace nemusí být zapisovatelný webovým procesem.

```bash
php bin/console.php migrate
php bin/console.php user:seed
php bin/console.php system:health-check
```

Seeder čte heslo ze standardního vstupu. Existující účet zachová; jeho heslo lze změnit pomocí `php bin/console.php user:password`. Produkční heslo musí mít alespoň 14 znaků a nejvýše 72 bajtů. `--development` vytváří dočasný vývojový účet a v produkci je zakázané.

## Nginx a HTTPS

Výchozí soubory jsou v deploy/:

- nginx-http.conf vložte do globálního http bloku. Definuje formát logu bez query tokenů a rediguje cestu ICS feedu.
- nginx.conf je šablona webu. Upravte doménu, document root a skutečný PHP-FPM socket. Doplňte HTTPS a přesměrování HTTP podle svého serveru.

Povolujte provádění pouze public/index.php. Ostatní PHP a skryté soubory blokujte. Request body je omezené na 256 KiB. Po změně ověřte `nginx -t` a teprve poté načtěte konfiguraci. V panelových instalacích se cesta k PHP může lišit od systémového příkazu php; použijte stejnou verzi pro Composer, FPM i cron.

## Automatické úlohy a kontrola

Nainstalujte [cron](CRON.md) pod aplikačním uživatelem. queue:work odesílá skutečné čekající zprávy podle konfigurace; před aktivací nastavte správné base_url, příjemce a kanály.

Po instalaci ověřte přihlášení, načtení statických souborů, odmítnutí nepřihlášeného API a nedostupnost config.php, .git a storage přes web. Zkontrolujte přístup PHP ke storage, historii cronů a zkušební doručení nakonfigurovaných kanálů.

## Aktualizace

1. Vytvořte [zálohu](OPERATIONS.md#zálohy-a-obnova) databáze, konfigurace a PDF.
2. Aktualizujte kód a spusťte Composer install se stejnými parametry jako při instalaci. Tím se obnoví i autoritativní classmap pro nové třídy.
3. Podle změn vydání spusťte migrate v režimu údržby. Migrace se nespouštějí automaticky během HTTP.
4. Zkontrolujte health, přihlášení, dokumenty a běhy na pozadí; podle konfigurace serveru obnovte PHP OPcache.

Rollback kódu je možný pouze při kompatibilním schématu. Obnovu databáze nejprve ověřujte v odděleném cíli, nikdy přímo přes aktivní instalaci.
