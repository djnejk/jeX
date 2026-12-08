# CLI a automatizované úlohy

## Implementované příkazy

Vstupní bod php bin/console.php COMMAND; není přístupný přes HTTP. help vypíše podporované příkazy.

| Příkaz | Interval | Účel / opakování / výpadek |
|---|---|---|
| queue:work | Každou minutu | Nejvýše 20 úloh / 50 s dle config, FIFO v prioritě; atomická rezervace. Retry se odkládá; nikdy znovu neposílá sent job. Při výpadku zůstávají pending jobs k pozdějšímu zpracování. |
| reminders:process | Každou minutu | Nejvýše 100 splatných připomínek / cca 50 s, transakční inbox/outbox, generation, catch-up; nikdy synchronní SMTP. |
| tasks:check-overdue | Každých 5 minut | Nová osobní událost jednou na úkol a termín; max. 100 / cca 50 s. |
| invoices:check-overdue | Každou hodinu | Pouze issued a nezaplacený kladný zůstatek po skončení dne splatnosti v Praze; max. 100 / cca 50 s. |
| projects:check-upcoming | Každou hodinu | Projekty do 3 dnů, owner kanály, receipt dedupe; max 100 nových / 50 s. |
| billing:check-upcoming | Každou hodinu | Nejbližší budoucí období aktivní služby do 7 dnů, pauzy/end/index, bez fakturace; max 100 nových / 50 s. |
| queue:recover | Každých 5 minut | Vrátí expirované processing leases do retry, po max_attempts failed. Opakování bez dalších expirovaných lease nic nemění. |
| maintenance:cleanup | Denně | Expirované sessions/resety, limity starší 1 den, terminální queue jobs starší retention_days; delivery attempts přes FK CASCADE. Ostatní doménová data nemaže. |
| system:monitor | Každých 5 minut | Opt-in owner dohled, incident dedupe/generation/resolve, queue backlog/leases/failed. Pouze enqueue, žádné přímé SMTP. |
| system:health-check | Ručně / monitoring | Read-only SELECT 1 a počet migrací, exit 0/1. Zatím neukládá execution log ani neposílá alert. |
| migrate | Při nasazení | Zámek GET_LOCK a checksumy, opakovatelná DDL; neprovádí DROP. MySQL DDL má implicitní commit. |
| user:seed [--development] | Instalace | Existující účet/heslo zachová, doplní chybějící systémovou kategorii. Produkce nesmí použít --development. |
| user:password | Ručně | Nové bezpečné heslo ze stdin, revokace sessions a reset tokenů. |

Queue/recovery/cleanup/reminders/overdue/recurrence mají interní flock v neveřejném storage a cron_execution_logs (start/end/délka/stav/bezpečná chyba). Dva workery mohou existovat na různých strojích díky DB rezervaci, ale souběžné MySQL ověření ještě chybí. Lease musí být delší než maximální timeout jednoho pokusu; výchozí 120 s proti SMTP 30 s. Worker nepřijímá nové úlohy po max_runtime; aktuální transport může doběhnout do timeoutu.

## Crontab pro právě implementované příkazy

Spouštět jako aplikační uživatel s přístupem ke config.php a storage, nikoliv root. Připravit privátní /var/log/jex. Cesty musí odpovídat skutečnému deploymentu.

    * * * * * /usr/bin/php /var/www/jex/current/bin/console.php queue:work >> /var/log/jex/cron.log 2>&1
    * * * * * /usr/bin/php /var/www/jex/current/bin/console.php reminders:process >> /var/log/jex/cron.log 2>&1
    */5 * * * * /usr/bin/php /var/www/jex/current/bin/console.php tasks:check-overdue >> /var/log/jex/cron.log 2>&1
    5 * * * * /usr/bin/php /var/www/jex/current/bin/console.php invoices:check-overdue >> /var/log/jex/cron.log 2>&1
    */5 * * * * /usr/bin/php /var/www/jex/current/bin/console.php queue:recover >> /var/log/jex/cron.log 2>&1
    */5 * * * * /usr/bin/php /var/www/jex/current/bin/console.php system:monitor >> /var/log/jex/cron.log 2>&1
    20 3 * * * /usr/bin/php /var/www/jex/current/bin/console.php maintenance:cleanup >> /var/log/jex/cron.log 2>&1

Interní flock brání překryvu stejného příkazu na jednom stroji. Sdílený storage/DB lock je nutný pro více scheduler hostů, zvláště budoucí finanční příkazy. Ruční spuštění je totožné s tabulkou. Chyby: exit 1, žádné credentials na stdout; cron řádek uloží bezpečný výstup. Rotaci /var/log/jex/cron.log nastavit přes systémový logrotate; aplikace tento externí soubor sama nerotuje.

## Dosud neimplementované automatizace

Fyzický úklid expirovaných tokenů (autorizace jejich expiraci kontroluje) a úklid temp souborů nejsou hotové. Nejsou v aktivním crontabu ani falešně registrované v CLI.

## Nový skutečný příkaz 0.4

billing:process-recurring je implementovaný CLI příkaz, nikoli budoucí placeholder. Nejvýše 100 occurrences a přibližně 50 s na běh (aktuální transakce/PDF se dokončí). Vlastní file flock a cron_execution_logs, řádkový zámek služby, unikátní occurrence, catch-up a last_error. Když některá služba selže, její transakce se vrátí a příkaz skončí exit 1 po ostatních zpracovaných službách. Nespouští e-mail; to zajišťuje zvlášť queue:work.

Přidat do výše uvedeného crontabu (po konfiguraci):

    0 * * * * /usr/bin/php /var/www/jex/current/bin/console.php billing:process-recurring >> /var/log/jex/cron.log 2>&1

Původní zařazení billing:process-recurring mezi neimplementované příkazy je překonáno touto implementací. Verze 0.5 implementuje reminders:process, tasks:check-overdue a invoices:check-overdue. Cron health alerts jsou implementované v 0.8; externí serverový dohled zůstává otevřený.

## Stav instalace 0.5

Výše uvedený crontab je připravený deployment postup, nikoli tvrzení, že již běží na cílovém serveru. Nové příkazy nad finální DB nebyly spuštěny pro testování. Izolovaný tools/test-run-cron.php používá pouze storage/e2e.sqlite a žádný síťový transport. Podrobnosti plánování/obnovy/generation/dedupe viz REMINDERS.md. Změnu po zahájení fyzického transportu nelze odvolat. Execution log zaznamenává skutečný běh příkazu, nikoliv liveness externího scheduleru.

## Dohled 0.8

system:monitor je skutečný CLI příkaz s flock a execution log. Aktivace a tolerance viz OPERATIONS.md. Default disabled pro vlastníka; serverový crontab se nevytvoří změnou preference. Nastavení čte stav i při zastaveném monitoru, ale úplný výpadek procesorů/serveru musí hlídat vnější systém. Nástroje tuto produkční aktivaci/scheduler neinstalovaly.

## Upcoming 0.11

Přidat při skutečném nasazení, dosud neinstalováno:

    10 * * * * /usr/bin/php /var/www/jex/current/bin/console.php projects:check-upcoming >> /var/log/jex/cron.log 2>&1
    15 * * * * /usr/bin/php /var/www/jex/current/bin/console.php billing:check-upcoming >> /var/log/jex/cron.log 2>&1

Oba příkazy mají interní flock, execution log a keyset scan. Opt-in monitor má toleranci 3 h. Po výpadku se zachytí jen dosud platné upcoming okno; žádné upozornění po jeho skončení. Skutečné doručení zajišťuje až queue:work. Bez nové migrace.
