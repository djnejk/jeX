# Lokální nastavení větve dev

Větev dev není náhradou produkčního vydání. Je určená pro postupnou tvorbu prázdných sekcí a změny se z ní automaticky nepublikují.

```bash
composer install
php bin/console.php config:init
```

V config.php nastavte vlastní vývojové připojení. Pro izolovaný vývoj lze použít database.driver=sqlite a sqlite_path na soubor v storage. Identitu nového hlavního účtu určuje owner. config:init existující konfiguraci nepřepisuje.

```bash
php bin/console.php migrate
php bin/console.php user:seed
composer serve
```

Stávající konfiguraci a účet používejte dál. Po změně schématu spusťte `php bin/console.php migrate` nad ověřenou testovací databází, aby localhost používal aktuální schéma. V tomto projektu slouží dřívější MariaDB výhradně k testování. Migrace 021 odstranila staré modulové tabulky a zachovala přihlašovací základ. Destruktivní zásahy provádějte pouze po ověření cíle, záloze a výslovném pokynu vlastníka.

Dostupné CLI příkazy: config:init, migrate, user:seed, user:password a system:health-check. Staré crony a workery nejsou součástí vývojové kostry.

## Fotky v registru vozidel

V soukromém `config.php` nastavte v části `files` klíče `base_url` (HTTPS adresa MyCDN bez `/api.php`) a `token` (API token). JeX potřebuje PHP rozšíření cURL a Fileinfo. Značku bez fotky lze uložit i bez připojení k MyCDN.

MyCDN musí zpřístupnit zdrojové soubory a náhledy pouze přihlášenému správci nebo požadavku s hlavičkou `X-Api-Token`. JeX čte metadata serverově přes `api.php` a poskytuje náhled po ověření vlastníka. Přihlašovací údaje k MyCDN a token patří do soukromé konfigurace.

Pro limit 10 MB nastavuje `composer serve` hodnoty PHP automaticky. Při ručním spuštění použijte `php -d upload_max_filesize=10M -d post_max_size=11M -S localhost:3000 index.php`. Pro Nginx a PHP-FPM nastavte odpovídající limity také na obou serverech.

## Kořen webu

Vstupní soubor `index.php` a statické soubory v `assets/` jsou přímo v kořeni projektu. Lokálně spouštějte `composer serve` nebo `php -S localhost:3000 index.php`. V obou případech funguje `index.php` jako router vestavěného PHP serveru a přímo zpřístupňuje pouze povolené soubory z `assets/`. Pokud potřebujete přístup z místní sítě, použijte `php -S 0.0.0.0:3000 index.php`. Argument `index.php` je nutný k ochraně soukromých souborů v kořeni projektu.

Pokud nastavujete Nginx, použijte [vzor konfigurace](../deploy/nginx.conf) a upravte cestu ke kořeni projektu a socket PHP-FPM. Vzor povoluje spuštění pouze `index.php` a přímé servírování vybraných typů souborů z `assets/`. Ostatní požadavky zpracuje aplikace nebo skončí chybou 404. Obecné pravidlo pro spouštění PHP souborů ani `try_files $uri` mimo `assets/` do konfigurace nepřidávejte. Před načtením konfigurace spusťte `nginx -t`.
