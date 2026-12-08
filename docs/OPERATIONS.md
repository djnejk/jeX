# Provozní dohled — 0.8

## Aktivace a skutečný stav

Dashboard a Nastavení čtou owner-only GET /api/v1/system/operations. Přehled je read-only: ukazuje cron logs, poslední úspěch a toleranci, owner-scoped metriky fronty a historii incidentů. Nevytváří incident pouhým načtením stránky. Pending/processing/retry/sent/failed/cancelled počty nezahrnují cizího vlastníka; zahrnují vlastní klientské účty. Payload, adresy příjemců, lease tokeny a transport credentials se nevracejí.

Defaultně je dohled vypnutý. Owner PATCH /api/v1/settings/operations nastaví enabled=0/1 + version. Zapnutí uloží enabled_at a poskytne počáteční toleranci; starý neúspěšný/running log před aktivací nezpůsobí okamžitý falešný incident. Při vypnutí se uzavřou aktivní incidenty a queued system alert worker již nepředá transportu. Mutace má CSRF, owner row lock a optimistic version.

Zapnutí preference **neinstaluje** scheduler. Příkaz system:monitor musí běžet na serveru. Je monitorována i jeho vlastní historie, ale aplikace nedokáže odeslat zprávu, když neběží žádný cron nebo celý server. Úplný výpadek vyžaduje externí dohled; při otevření Nastavení lze zpoždění vidět bez spuštění procesoru.

## Kritéria

| Příkaz | Tolerance bez úspěchu / maximálního běhu |
|---|---:|
| queue:work | 5 min |
| queue:recover | 15 min |
| reminders:process | 5 min |
| tasks:check-overdue | 15 min |
| invoices:check-overdue | 180 min |
| billing:process-recurring | 180 min |
| maintenance:cleanup | 2880 min |
| system:monitor | 10 min |

Stavy disabled/ok/running/waiting/late/never/failed/stuck jsou odvozené od UTC času, posledního běhu/úspěchu a aktivace. failed se řeší i před překročením stáří. Výpadek cronu, trvale failed zprávy, splatný backlog starší 600 s a expirované processing leases jsou samostatné alert keys. Backoff zpráva, jejíž available_at je v budoucnu, není splatný backlog.

## Incidenty a fronta

system:monitor má stejný CLI flock a cron_execution_logs jako ostatní procesory. OperationsService zamkne vlastníka a transakčně vytvoří/aktualizuje operational_alerts. UNIQUE(owner_id,alert_key) odděluje typ problému. Při prvním vzniku incidentu nebo opětovném výskytu po nápravě se zvýší generation a vznikne jeden event/inbox/outbox. Další kontrola pouze aktualizuje pozorování/body a nespamuje. Když problém zmizí, active=0 + resolved_at, historie zůstává.

system_alert má vždy inbox a volitelné email/push preference. Transport nadále vyžaduje privátně zapnutý kanál a queue:work. Worker znovu ověří monitoring enabled, owner, aktivitu incidentu a generation. Starý vyřešený/vypnutý incident se neodešle. Stav je poslední zjištění procesoru; odstranění chyby těsně před transportem bez další kontroly nemusí být ještě v incidentu zapsané. Již zahájený síťový přenos nejde odvolat.

## Ověření a limity

OperationsTest: disabled default, startup grace, starý running log, failed/stuck/recovery/recur dedupe, backlog/lease metriky, redakce payloadu, version/role a worker cancellation po vypnutí. Chromium operations scénář zapne dohled v izolované SQLite, vytvoří bezpečnou failed fixture, reálně spustí testovací monitor dvakrát, ověří jediný incident a vypnutí/uzavření. Mobilní přehled zkontrolován bez horizontálního přetečení.

Migrace 014 na finální DB vytvořila pouze tabulku. Dohled ani testovací incidenty nebyly nástroji zapnuty nad finálními daty; skutečné email/push se neodesílaly. Serverový crontab, externí dohled, víceprocesová MariaDB, uživatelsky konfigurovatelné tolerance a úplné oddělené souborové log kanály zůstávají otevřené.

Upcoming 0.11 přidává projects:check-upcoming a billing:check-upcoming do sledovaných příkazů s tolerancí 10800 s. Při nasazení je třeba přidat hodinový scheduler, jinak zapnutý dohled po grace oznámí chybějící běh. UI aktivace sama cron neinstaluje.
