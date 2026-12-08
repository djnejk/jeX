# Nasazení

PHP 8.3+ FPM s pdo_mysql, mbstring, intl, sodium, curl, dom. MySQL 8+ nebo MariaDB 10.6+. composer install --no-dev --classmap-authoritative; soukromý config.php, production=true, platné HTTPS base_url, náhodný app key. DB uživatel s omezenými oprávněními, zvláštní migrátor pro DDL. Nikdy automaticky nemigrovat při HTTP.

Nginx document root /var/www/jex/current/public. Ukázka deploy/nginx.conf. Konfigurace a storage mimo public. Zápis pouze storage a PHP session path. Před nasazením záloha, migrace v maintenance, health a smoke test, potom přepnutí symlinku release. Rollback kódu jen při zpětně kompatibilní DB, jinak obnova zálohy.

Záloha: konzistentní mysqldump --single-transaction přes chráněný defaults-extra-file, storage/invoices a šifrovaná kopie config.php. Uložit mimo server, retence denní 14 / týdenní 8. Obnova do izolované DB a ověření počtů, FK a PDF hashů je povinná; dosud neověřeno. SMTP a WirePusher nastavovat pouze privátně; výchozí disabled.

## Konkrétní konfigurační soubory

Nejprve zahrnout deploy/nginx-http.conf uvnitř globálního http bloku (log_format bez query tokenů), potom server blok deploy/nginx.conf. Doplňte skutečnou cestu k PHP-FPM socketu a TLS certifikáty. Dodaný port 80 blok je výchozí šablona, nikoliv potvrzené produkční HTTPS nasazení. Nginx -t a obnovu ze zálohy ověřit na odděleném stroji.

Záloha pomocí privátního defaults souboru (heslo nikdy v argumentu):

    mysqldump --defaults-extra-file=/etc/jex/backup.cnf --single-transaction --routines --triggers jex > /var/backups/jex/database.sql

Chránit adresář 0700, nastavit umask 077, zašifrovat, kopírovat mimo server. Přidat config.php a aktuální privátní storage/invoices včetně generovaných PDF. Obnova: vytvořit novou izolovanou DB, import SQL, kopie privátního storage a config s přesměrovanou DB, composer install z locku, migrate/health a kontrola počtů/FK/hashů. Tento postup zatím nebyl prakticky proveden a není označen jako ověřený.

## Doplnění 0.4

composer.lock nově zahrnuje Dompdf a sabre/vobject; po deploy provést composer install z locku. Privátní storage musí umožnit PHP zápis pro pdf-cache a archiv invoices, nikdy nezpřístupňovat jako alias Nginx. Při záloze už zálohovat také vystavené PDF, nikoli pouze DB/config. Před obnovou ověřit uložené SHA-256 vůči souborům. Rotace app.key může znepřístupnit staré queue payloady a mění namespace ICS UID; není běžnou změnou nastavení. nginx-http.conf nyní rediguje i token v cestě feedu. Konfigurace nebyla na skutečném Linux serveru otestována.


## Aktualizace 0.5

Nasadit kód společně s migrate (009–011), nikdy neměnit checksumy starších souborů. Přidat reminders:process každou minutu, tasks:check-overdue každých 5 minut a invoices:check-overdue hodinově podle CRON.md. SMTP/push se touto aktualizací nezapínají. Backoffice nastavení kanálů nepřepisuje credentials/config. Crontab na cílovém serveru dosud nebyl nástroji instalován ani provozně ověřen.

## Aktualizace 0.6

Nasadit migraci 012 spolu s kódem; existující účty získají onboarding_status=active. Pozvánky lze použít link režimem bez SMTP. Email režim vyžaduje privátní SMTP enabled a queue:work, nikoliv další cron. Změna automaticky nezapíná skutečné doručování. Ověřit veřejné HTTPS base_url před email pozvánkami, jinak by link směřoval na vývojový localhost.

## Aktualizace 0.7

Vyžaduje 64bit PHP a migraci 013. Po migraci lze read-only spustit php tools/audit-money.php; nevypisuje hodnoty/credentials. Oprava výpočtu nezmění vydané doklady; starší zdrojovou položku s odlišným součtem je před převodem třeba znovu uložit a ověřit. API *_minor nad JS safe integer je text celých číslic. Cron/SMTP konfigurace se touto verzí nemění.

## Aktualizace 0.8

Migrace 014 a volitelný system:monitor každých 5 min, owner musí explicitně povolit dohled. Konkrétní plán/tolerance viz CRON.md/OPERATIONS.md. Nezaměňovat UI opt-in za instalaci scheduleru. Vnější dohled/zálohy/restore/MariaDB concurrency nadále neověřené. Odhad 80 % rozsahu není produkční akceptace.

## Aktualizace 0.9

Aplikovat indexovou migraci 015 se zachováním všech starších checksumů. Nové dashboard/forecast čtení nemění finanční data ani cursor. Žádné nové transport/cron povolení. Cílová MariaDB performance/concurrency akceptace a serverový deployment nadále otevřené.

## Upcoming 0.11

Bez nové migrace. Přidat oba hodinové upcoming příkazy podle CRON.md; opt-in dohled je kontroluje s tolerancí 3 h, proto aktualizovat scheduler společně s kódem. Skutečná instalace zde neprovedena. Default nové události jen inbox, externí kanály vyžadují souhlas a konfiguraci. Žádné skutečné odesílání nebylo testováno.

## Aktuální předání 0.15

Nasazení uživatel výslovně odložil; serverové kroky výše jsou runbook. Migrace001–019, 64bit PHP>=8.3, PDO MySQL, mbstring, sodium, curl, zip s AES a závislosti Composeru. Composer nyní kontroluje curl/zip. Nginx předává Authorization do FPM pro API bearer a zveřejňuje pouze public. Technické přístupy zůstávají v config.php.

Ověřený bezpečný zálohovací/restore postup viz BACKUP.md (prakticky SQLite i lokální MariaDB). Starší ruční mysqldump postup výše je alternativní runbook, jehož skutečná produkční obnova nebyla provedena. Při přesunu ponechat app.key pro dešifrování fronty a archivní soubory; nejdříve ověřit izolovanou obnovu a pak plánovaně přepnout konfiguraci. Rollback kódu jen při kompatibilním schématu; automatický down historických finančních migrací se nedělá. Před destruktivní obnovou skutečného cíle dohodnout odstávku a konkrétní postup.

Čistá lokální instalace no-dev byla prakticky ověřena tools/test-clean-install.ps1 v novém adresáři/SQLite. To nenahrazuje cílový Linux smoke, nastavení scheduleru, HTTPS, DB TLS, SMTP/telefonní doručení a odbornou daňovou akceptaci před produkcí.
