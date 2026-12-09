# Automatické úlohy

Procesy na pozadí se spouštějí přes `php bin/console.php COMMAND`. Neexistuje veřejná URL pro spouštění cronu. Použijte aplikačního uživatele s přístupem ke config.php a storage, například www.

| Příkaz | Interval | Účel |
|---|---|---|
| reminders:process | Každou minutu | Zpracování splatných připomínek |
| queue:work | Každou minutu | Doručování e-mailů a push zpráv |
| tasks:check-overdue | Každých 5 minut | Upozornění na úkoly po termínu |
| queue:recover | Každých 5 minut | Obnova expirovaných rezervací fronty |
| system:monitor | Každých 5 minut | Kontrola cronů a fronty, provozní incidenty |
| billing:process-recurring | Každou hodinu | Zpracování období opakovaných služeb |
| invoices:check-overdue | Každou hodinu | Upozornění na neuhrazené faktury po splatnosti |
| projects:check-upcoming | Každou hodinu | Blížící se termíny projektů |
| billing:check-upcoming | Každou hodinu | Blížící se období služeb |
| maintenance:cleanup | Denně | Úklid expirovaných záznamů a pracovních souborů |

## Příklad crontabu

Nahraďte cestu PHP a aplikace podle instalace. Adresář /var/log/jex musí existovat a být zapisovatelný aplikačním uživatelem; cron.log rotujte systémovým logrotate.

```cron
* * * * * /usr/bin/php /var/www/jex/current/bin/console.php reminders:process >> /var/log/jex/cron.log 2>&1
* * * * * /usr/bin/php /var/www/jex/current/bin/console.php queue:work >> /var/log/jex/cron.log 2>&1
*/5 * * * * /usr/bin/php /var/www/jex/current/bin/console.php tasks:check-overdue >> /var/log/jex/cron.log 2>&1
*/5 * * * * /usr/bin/php /var/www/jex/current/bin/console.php queue:recover >> /var/log/jex/cron.log 2>&1
*/5 * * * * /usr/bin/php /var/www/jex/current/bin/console.php system:monitor >> /var/log/jex/cron.log 2>&1
0 * * * * /usr/bin/php /var/www/jex/current/bin/console.php billing:process-recurring >> /var/log/jex/cron.log 2>&1
5 * * * * /usr/bin/php /var/www/jex/current/bin/console.php invoices:check-overdue >> /var/log/jex/cron.log 2>&1
10 * * * * /usr/bin/php /var/www/jex/current/bin/console.php projects:check-upcoming >> /var/log/jex/cron.log 2>&1
15 * * * * /usr/bin/php /var/www/jex/current/bin/console.php billing:check-upcoming >> /var/log/jex/cron.log 2>&1
20 3 * * * /usr/bin/php /var/www/jex/current/bin/console.php maintenance:cleanup >> /var/log/jex/cron.log 2>&1
```

Crontab používá časové pásmo systémového scheduleru. Logika termínů uvnitř jeX používá Europe/Prague nezávisle na hodině spuštění.

## Průběh a chyby

Příkazy mají vlastní souborový zámek a zapisují začátek, výsledek a délku běhu do cron_execution_logs. Časové a dávkové limity omezují jeden průchod; další běh pokračuje ve zbývající práci. Stav je vidět v Nastavení a v provozním přehledu.

Fronta používá rezervace s lease a opakování dočasných chyb. queue:recover uvolňuje expirované rezervace. Připomínky a upozornění zprávy pouze připravují, fyzické doručení zajišťuje queue:work. Automatické vystavení faktury vyžaduje souhlas v konfiguraci i u konkrétní služby.

Při chybě zkontrolujte výstup příkazu, storage/logs a provozní přehled. Bezpečné diagnostické příkazy:

```bash
php bin/console.php system:health-check
php bin/console.php system:push-check
php bin/console.php help
```

health-check ověřuje databázi. push-check ověřuje HTTPS spojení s veřejnou stránkou WirePusher, neodesílá zprávu na zařízení.
