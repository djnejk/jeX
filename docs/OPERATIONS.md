# Provoz

## Oznámení a fronta

Inbox je součástí aplikace. E-mail a push se konfigurují v soukromém config.php; ve výchozí ukázce jsou vypnuté. V Nastavení si uživatel vybírá kanály jednotlivých událostí. Klientský účet má vlastní preference oznámení.

SMTP podporuje přihlášení a TLS/SSL. U WirePusher nastavte device ID a povolte kanál. Aplikace nevypíná ověřování HTTPS certifikátu; při chybě certifikátu opravte důvěryhodné CA na serveru nebo nastavte wirepusher.ca_file. Na Windows může cURL využít systémové úložiště certifikátů.

Zprávy se ukládají do šifrované fronty. queue:work vybírá splatné položky, rezervuje je a při dočasné chybě naplánuje další pokus. Trvalé chyby jsou viditelné v přehledu fronty spolu s historií pokusů. Správce může zprávu zrušit nebo znovu zařadit. Již zahájený síťový přenos nelze odvolat; při nejistém výsledku transportu může opakování způsobit duplicitní doručení.

Před odesláním se znovu ověřují relevantní preference, platnost pozvánky a klientská oprávnění. Funkce testovacího oznámení vytváří skutečnou zprávu pro worker. Instalace potřebných procesů je v [CRON](CRON.md).

## Monitoring a logy

Provozní přehled v Nastavení zobrazuje poslední běhy cronů, stav fronty a incidenty. Volitelný dohled aktivujte v Nastavení a naplánujte system:monitor. Zapnutí preference samo nenainstaluje scheduler.

Dohled upozorňuje na opožděné nebo chybující procesy, nevyřízené zprávy a expirované rezervace. Opakovaná kontrola stejného problému aktualizuje incident; po nápravě jej uzavře. Úplný výpadek serveru nebo celého scheduleru musí sledovat vnější monitoring.

Souborové logy jsou neveřejné a rotují po 14 dnech. Audit důležitých akcí a historie entit jsou uložené odděleně v databázi. Do webserverových logů nezapisujte tokeny v query ani celé adresy ICS feedů; bezpečný formát je v deploy/nginx-http.conf.

## Zálohy a obnova

Záloha zahrnuje databázi, config.php a privátní PDF archivy. bin/backup.php vytváří ZIP s AES256 a manifestem SHA256. Vyžaduje samostatný hex klíč o délce 32 bajtů; aplikační klíč se jako zálohovací použít nesmí.

Nejprve připravte neveřejný adresář. Klíč uchovávejte odděleně od archivů a jejich kopií mimo server.

```bash
php bin/backup.php key:create /private/jex-backup-key.txt
php bin/backup.php create /private/jex-backup-key.txt /private/jex-backup.zip
php bin/backup.php restore /private/jex-backup-key.txt /private/jex-backup.zip /private/jex-restore jex_restore_manual
```

Obnova používá nový adresář a pro MySQL/MariaDB nové prázdné schéma jex_restore_*. Aktivní databázi ani konfiguraci nepřepisuje. Kontroluje položky archivu, manifest, počty řádků a integritu vazeb. Částečně neúspěšně obnovený cíl nepřepínejte do provozu.

Naplánujte pravidelné zálohy, retenci a obnovovací zkoušky. Samotná existence archivu nezaručuje použitelnost obnovy.

## Údržba

maintenance:cleanup uklízí expirované relace a resety, staré záznamy limitů, dokončené zprávy podle retence a povolené pracovní soubory.

Samostatný souborový úklid nejprve zkontrolujte bez zápisu:

```bash
php bin/console.php maintenance:files
php bin/console.php maintenance:files --apply
```

Smaže pouze povolené soubory starší 7 dnů: neodkazované PDF s archivním názvem a cache .tmp. Odkazy kontroluje vůči původním i opravným dokladům, symlinky ani obecné uživatelské soubory neprochází. Aplikace nepodporuje obecné uživatelské uploady.
