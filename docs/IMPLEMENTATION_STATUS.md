# Průběžný odhad implementace — 1.0.0

Posouzeno 2026-12-09. **Přibližně 95 % rozsahu implementováno.** Výpočet normalizované matice: 95.8 % (172.5/180 bodů).

Manuální technický odhad podle normalizovaných funkčních kontrol; hotovo=1, částečně=0.5, chybí/neověřeno=0. Není to časový odhad ani produkční připravenost. Nejde o individuální akceptaci všech 1520 vět/odrážek; opakování, příklady, mimo-scope uploady/Android/offline a organizační instrukce nejsou samostatné funkce.

Kontroly: 170 implementovaných, 5 částečných, 5 otevřených. Každá kontrola má stejnou váhu; nejde o odhad hodin ani ceny zbývající práce. Částečné položky mají půl bodu. Zbývající body zahrnují odložený cílový deployment, skutečné doručení/externí kalendář a širší produkční audit. Lokální MariaDB concurrency, šifrovaná obnova i čistá místní instalace už prošly. Kompletní daňové režimy ani certifikace přístupnosti se tímto neslibují. Číslo nemá přesnost na jednotky procent, proto uživateli uvádíme zaokrouhlení na 5 procentních bodů.

Matice je ručně posouzená podle kódu a dosavadních testů; existence souboru sama není důkaz splnění. Skript pouze ověřuje cesty/ID a reprodukuje výpočet. Původní REQ nadále sleduje FINAL_REVIEW.md. Budoucí změna vyžaduje ruční aktualizaci stavů/důkazů, nikoli odvození procenta z počtu testů nebo verzí.

| Oblast | Kontrol | Body | Odhad |
|---|---:|---:|---:|
| Platforma | 8 | 7.5 | 94 % |
| Autentizace | 7 | 7 | 100 % |
| Dashboard a navigace | 9 | 9 | 100 % |
| Poznámky | 8 | 8 | 100 % |
| Škola | 6 | 6 | 100 % |
| Projekty a backlog | 8 | 8 | 100 % |
| Úkoly | 10 | 10 | 100 % |
| Zakázky a finance | 10 | 10 | 100 % |
| Klienti | 5 | 5 | 100 % |
| Portál a sdílení | 10 | 10 | 100 % |
| Inbox a komentáře | 6 | 6 | 100 % |
| Faktury | 10 | 10 | 100 % |
| Opakovaná fakturace | 7 | 7 | 100 % |
| Kalendář a ICS | 8 | 7.5 | 94 % |
| Notifikace | 7 | 7 | 100 % |
| Fronta | 8 | 8 | 100 % |
| Transporty | 6 | 4.5 | 75 % |
| Crony a monitoring | 7 | 5 | 71 % |
| Nastavení | 7 | 7 | 100 % |
| UX | 8 | 7.5 | 94 % |
| Bezpečnost | 6 | 5.5 | 92 % |
| Historie a logy | 7 | 7 | 100 % |
| API a testování | 8 | 7 | 88 % |
| Dokumentace a předání | 4 | 3 | 75 % |

## Platforma

Vazba na původní sekce: REQ-03-*, REQ-04-*, REQ-28-*. Důkazy: `src/Core`, `tests/WorkspaceTest.php`, `tools/test-clean-install.ps1`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-01-01 | Front controller a PHP/Composer PSR-4 | Implementováno a lokálně ověřeno | — |
| CAP-01-02 | Verzované restartovatelné migrace a checksumy | Implementováno a lokálně ověřeno | — |
| CAP-01-03 | PDO prepared statements a transakce/savepointy | Implementováno a lokálně ověřeno | — |
| CAP-01-04 | Privátní config bez tajemství v repozitáři | Implementováno a lokálně ověřeno | — |
| CAP-01-05 | Celé haléře a kontrolované integer výpočty | Implementováno a lokálně ověřeno | — |
| CAP-01-06 | Modulární architektura a dependency injection | Implementováno a lokálně ověřeno | — |
| CAP-01-07 | Cílový Nginx/PHP-FPM deployment | Částečně | Konfigurace existuje, Linux/PHP 8.3/TLS běh neověřen. |
| CAP-01-08 | FK, indexy a historické snapshoty | Implementováno a lokálně ověřeno | — |

## Autentizace

Vazba na původní sekce: REQ-05-*. Důkazy: `src/Auth`, `tests/WorkspaceTest.php`, `tests/QueueTest.php`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-02-01 | Přihlášení/odhlášení a bezpečný hash hesla | Implementováno a lokálně ověřeno | — |
| CAP-02-02 | IP a account rate limit | Implementováno a lokálně ověřeno | — |
| CAP-02-03 | Sessions, expirace a revokace | Implementováno a lokálně ověřeno | — |
| CAP-02-04 | Změna hesla s kontrolou současného | Implementováno a lokálně ověřeno | — |
| CAP-02-05 | Jednorázový reset přes šifrovanou frontu | Implementováno a lokálně ověřeno | — |
| CAP-02-06 | Seeder s produkční ochranou vývojového hesla | Implementováno a lokálně ověřeno | — |
| CAP-02-07 | Správa celého profilu | Implementováno a lokálně ověřeno | Jazyk a pásmo pevné podle výslovného rozhodnutí uživatele. |

## Dashboard a navigace

Vazba na původní sekce: REQ-06-*, REQ-07-*. Důkazy: `src/Core/Application.php`, `public/assets/app.js`, `public/assets/billing.js`, `src/Workspace/DashboardService.php`, `tests/DashboardTest.php`, `tests/e2e/dashboard.spec.js`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-03-01 | Navigace skutečně implementovaných sekcí | Implementováno a lokálně ověřeno | — |
| CAP-03-02 | Dnešní a nadcházející úkoly | Implementováno a lokálně ověřeno | — |
| CAP-03-03 | Počty priorit a termínů | Implementováno a lokálně ověřeno | — |
| CAP-03-04 | Aktivní projekty a rychlé myšlenky | Implementováno a lokálně ověřeno | — |
| CAP-03-05 | Nedávná aktivita | Implementováno a lokálně ověřeno | — |
| CAP-03-06 | Skutečné invoice/payment souhrny podle měn | Implementováno a lokálně ověřeno | — |
| CAP-03-07 | Oddělené přehledy školy a komunikace | Implementováno a lokálně ověřeno | — |
| CAP-03-08 | Přehled neuhrazených dokladů a recurring | Implementováno a lokálně ověřeno | — |
| CAP-03-09 | Všechny rychlé dashboard akce | Implementováno a lokálně ověřeno | — |

## Poznámky

Vazba na původní sekce: REQ-08-*. Důkazy: `src/Workspace`, `tests/TaxonomyTest.php`, `tests/e2e/workspace.spec.js`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-04-01 | Poznámky a rychlé myšlenky se sdíleným modelem | Implementováno a lokálně ověřeno | — |
| CAP-04-02 | Kategorie a chráněná systémová kategorie | Implementováno a lokálně ověřeno | — |
| CAP-04-03 | Štítky a filtry | Implementováno a lokálně ověřeno | — |
| CAP-04-04 | Bezpečný Markdown a formátovací ovládání | Implementováno a lokálně ověřeno | — |
| CAP-04-05 | Připnutí, zpracování a archivace | Implementováno a lokálně ověřeno | — |
| CAP-04-06 | Vazby na projekt/úkol/školu/klienta | Implementováno a lokálně ověřeno | — |
| CAP-04-07 | Transakční převod na úkol bez duplicit | Implementováno a lokálně ověřeno | — |
| CAP-04-08 | Plný editor a velké lookupy | Implementováno a lokálně ověřeno | — |

## Škola

Vazba na původní sekce: REQ-09-*. Důkazy: `src/Workspace`, `tests/WorkspaceTest.php`, `tests/e2e/workspace.spec.js`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-05-01 | Studijní období a jediná aktuální volba | Implementováno a lokálně ověřeno | — |
| CAP-05-02 | Předměty, učitel a zkratka | Implementováno a lokálně ověřeno | — |
| CAP-05-03 | Hierarchie období/předmět/projekt/úkol | Implementováno a lokálně ověřeno | — |
| CAP-05-04 | Školní projekt s povinným kontextem | Implementováno a lokálně ověřeno | — |
| CAP-05-05 | Poznámky a seznamy v kontextu | Implementováno a lokálně ověřeno | — |
| CAP-05-06 | Velké školní seznamy a detail | Implementováno a lokálně ověřeno | — |

## Projekty a backlog

Vazba na původní sekce: REQ-10-*, REQ-12-*. Důkazy: `src/Workspace`, `tests/WorkspaceTest.php`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-06-01 | Jediná entita pro personal/school/order | Implementováno a lokálně ověřeno | — |
| CAP-06-02 | Stavy, priorita, termíny a barva | Implementováno a lokálně ověřeno | — |
| CAP-06-03 | Detail projektu se skutečným postupem | Implementováno a lokálně ověřeno | — |
| CAP-06-04 | Backlog s vlastním stavem | Implementováno a lokálně ověřeno | — |
| CAP-06-05 | Transakční konverze backlogu na úkol | Implementováno a lokálně ověřeno | — |
| CAP-06-06 | Ochrana kontextu a opakovaného převodu | Implementováno a lokálně ověřeno | — |
| CAP-06-07 | Úplná historie a velký detail | Implementováno a lokálně ověřeno | — |
| CAP-06-08 | Kontextové nabídky bez nativních promptů | Implementováno a lokálně ověřeno | — |

## Úkoly

Vazba na původní sekce: REQ-11-*. Důkazy: `src/Workspace`, `src/Notifications/ReminderService.php`, `tests/ReminderTest.php`, `src/Notifications/ReminderDefaults.php`, `tests/ReminderDefaultsTest.php`, `tests/e2e/reminder-defaults.spec.js`, `tests/CollectionTest.php`, `tests/e2e/collections.spec.js`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-07-01 | Centrální úkoly a jednotné reference | Implementováno a lokálně ověřeno | — |
| CAP-07-02 | Stavy a automatické completed_at | Implementováno a lokálně ověřeno | — |
| CAP-07-03 | Priority, plánované a přesné UTC termíny | Implementováno a lokálně ověřeno | — |
| CAP-07-04 | Checklist přidání/změna/odebrání | Implementováno a lokálně ověřeno | — |
| CAP-07-05 | Seznam/tabulka/kanban | Implementováno a lokálně ověřeno | — |
| CAP-07-06 | Hledání a základní filtry | Implementováno a lokálně ověřeno | — |
| CAP-07-07 | Absolutní a relativní připomínky | Implementováno a lokálně ověřeno | — |
| CAP-07-08 | Přepočet/cancel/generation/catch-up | Implementováno a lokálně ověřeno | — |
| CAP-07-09 | Úplné řazení a rozsáhlé lookupy | Implementováno a lokálně ověřeno | — |
| CAP-07-10 | Výchozí připomínky z osobního nastavení | Implementováno a lokálně ověřeno | — |

## Zakázky a finance

Vazba na původní sekce: REQ-13-*. Důkazy: `src/Billing/ProjectFinanceService.php`, `tests/ProjectFinanceTest.php`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-08-01 | Zakázka navázaná na obchodního klienta | Implementováno a lokálně ověřeno | — |
| CAP-08-02 | Plánované a ready cenové položky | Implementováno a lokálně ověřeno | — |
| CAP-08-03 | Množství/cena/sleva/DPH v celých škálách | Implementováno a lokálně ověřeno | — |
| CAP-08-04 | Více položek do jednoho konceptu | Implementováno a lokálně ověřeno | — |
| CAP-08-05 | Rezervace, snapshoty a ochrana duplicit | Implementováno a lokálně ověřeno | — |
| CAP-08-06 | Uvolnění při povoleném void | Implementováno a lokálně ověřeno | — |
| CAP-08-07 | Oddělené plán/draft/issued/payment kategorie | Implementováno a lokálně ověřeno | — |
| CAP-08-08 | Interní plánované/vzniklé náklady | Implementováno a lokálně ověřeno | — |
| CAP-08-09 | Souhrny a stránkování podle měn | Implementováno a lokálně ověřeno | — |
| CAP-08-10 | Souběžné rezervace na MariaDB | Implementováno a lokálně ověřeno | — |

## Klienti

Vazba na původní sekce: REQ-14-*. Důkazy: `src/Portal`, `src/Workspace`, `tests/PortalTest.php`, `src/Workspace/ClientOverviewService.php`, `tests/PortalPaginationTest.php`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-09-01 | Adresář a obchodní identita oddělená od účtu | Implementováno a lokálně ověřeno | — |
| CAP-09-02 | Osoba/podnikatel/firma a fakturační kontakty | Implementováno a lokálně ověřeno | — |
| CAP-09-03 | Více účtů/zakázek pro klienta | Implementováno a lokálně ověřeno | — |
| CAP-09-04 | Archivace bez smazání historie | Implementováno a lokálně ověřeno | — |
| CAP-09-05 | Kompletní klientský detail/historie | Implementováno a lokálně ověřeno | — |

## Portál a sdílení

Vazba na původní sekce: REQ-15-*. Důkazy: `src/Portal`, `tests/PortalTest.php`, `tests/InvitationTest.php`, `tests/e2e/invitations.spec.js`, `tests/PortalPaginationTest.php`, `tests/e2e/portal-collections.spec.js`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-10-01 | Přímé klientské účty a deaktivace | Implementováno a lokálně ověřeno | — |
| CAP-10-02 | 72h one-use pozvánky link/email frontou | Implementováno a lokálně ověřeno | — |
| CAP-10-03 | Explicitní projektové capabilities | Implementováno a lokálně ověřeno | — |
| CAP-10-04 | Whitelist DTO a interní/client texty | Implementováno a lokálně ověřeno | — |
| CAP-10-05 | Veřejné úkoly/poznámky a skrytá práce | Implementováno a lokálně ověřeno | — |
| CAP-10-06 | Read-only share s expiry/rotation/revoke | Implementováno a lokálně ověřeno | — |
| CAP-10-07 | Požadavek s approve/reject/convert | Implementováno a lokálně ověřeno | — |
| CAP-10-08 | Vlastní faktury/PDF jen s oprávněním | Implementováno a lokálně ověřeno | — |
| CAP-10-09 | Vlastní heslo a revokace sessions | Implementováno a lokálně ověřeno | — |
| CAP-10-10 | Klientské UI a úplné preference | Implementováno a lokálně ověřeno | — |

## Inbox a komentáře

Vazba na původní sekce: REQ-16-*. Důkazy: `src/Notifications/InboxService.php`, `tests/InboxTest.php`, `tests/PortalTest.php`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-11-01 | Inbox se stavem read/open/resolved/archived | Implementováno a lokálně ověřeno | — |
| CAP-11-02 | Filtry/hledání/paginace/bulk/deep links | Implementováno a lokálně ověřeno | — |
| CAP-11-03 | Komentáře k zakázce i veřejnému úkolu | Implementováno a lokálně ověřeno | — |
| CAP-11-04 | Vlastní editace s version a současným grantem | Implementováno a lokálně ověřeno | — |
| CAP-11-05 | Transakční logické notifikace bez duplicit | Implementováno a lokálně ověřeno | — |
| CAP-11-06 | Typová metadata a související komunikace | Implementováno a lokálně ověřeno | Metadata a provázané komentáře ověřené; samostatný chat/thread systém původní zadání nepožaduje. |

## Faktury

Vazba na původní sekce: REQ-17-*. Důkazy: `src/Billing`, `tests/InvoiceTest.php`, `tests/e2e/billing.spec.js`, `tests/FinanceAdjustmentsTest.php`, `tests/e2e/finance-adjustments.spec.js`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-12-01 | Samostatný/klientský/zakázkový koncept | Implementováno a lokálně ověřeno | — |
| CAP-12-02 | Více řádků a přesná částková matematika | Implementováno a lokálně ověřeno | — |
| CAP-12-03 | Dodavatel/odběratel/banka/symboly | Implementováno a lokálně ověřeno | — |
| CAP-12-04 | Roční číselná řada a zamčené vystavení | Implementováno a lokálně ověřeno | — |
| CAP-12-05 | Neměnný snapshot a privátní PDF archiv | Implementováno a lokálně ověřeno | — |
| CAP-12-06 | Český vícestránkový PDF dokument | Implementováno a lokálně ověřeno | — |
| CAP-12-07 | Částečné platby/přeplatky/storno platby | Implementováno a lokálně ověřeno | — |
| CAP-12-08 | Email enqueue s autorizovanou PDF přílohou | Implementováno a lokálně ověřeno | — |
| CAP-12-09 | Úplné storno všech daňových dokladů | Implementováno a lokálně ověřeno | — |
| CAP-12-10 | Podporované CZK/EUR/USD a české DPH s platným kurzem | Implementováno a lokálně ověřeno | Speciální daňové režimy/reverse-charge nejsou automatizované. Původní neurčitý název všechny režimy zpřesněn na skutečný český rozsah. |

## Opakovaná fakturace

Vazba na původní sekce: REQ-13-*. Důkazy: `src/Billing/RecurringService.php`, `tests/RecurringTest.php`, `src/Notifications/UpcomingService.php`, `tests/UpcomingTest.php`, `tests/e2e/upcoming.spec.js`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-13-01 | Den/týden/měsíc/rok a násobky | Implementováno a lokálně ověřeno | — |
| CAP-13-02 | Kotvení 29/30/31 a leap years | Implementováno a lokálně ověřeno | — |
| CAP-13-03 | Pauzy a ukončení | Implementováno a lokálně ověřeno | — |
| CAP-13-04 | Default draft a dvojí auto-issue opt-in | Implementováno a lokálně ověřeno | — |
| CAP-13-05 | Catch-up, occurrence dedupe a rollback | Implementováno a lokálně ověřeno | — |
| CAP-13-06 | Historie ceny/období a oddělené recurring zdroje | Implementováno a lokálně ověřeno | — |
| CAP-13-07 | Předběžná upozornění před obdobím | Implementováno a lokálně ověřeno | Pevná okna 3 dny projekt / 7 dnů služba; scheduler a skutečné doručení zůstávají neověřené. |

## Kalendář a ICS

Vazba na původní sekce: REQ-18-*. Důkazy: `src/Calendar`, `tests/CalendarTest.php`, `tests/e2e/calendar.spec.js`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-14-01 | Odvozené skutečné zdroje bez kopírování úkolů | Implementováno a lokálně ověřeno | — |
| CAP-14-02 | Samostatné celodenní/časové události | Implementováno a lokálně ověřeno | — |
| CAP-14-03 | Měsíc/týden/den/seznam a filtry | Implementováno a lokálně ověřeno | — |
| CAP-14-04 | Více scoped feedů, hash/rotation/revoke | Implementováno a lokálně ověřeno | — |
| CAP-14-05 | UID/SEQUENCE/cancellation/escaping/folding | Implementováno a lokálně ověřeno | — |
| CAP-14-06 | UTC a celodenní exclusive DTEND | Implementováno a lokálně ověřeno | — |
| CAP-14-07 | Podzimní dvojznačný čas | Implementováno a lokálně ověřeno | — |
| CAP-14-08 | Odběr externím kalendářem | Částečně | ICS validátor prošel, skutečná Google synchronizace neověřena. |

## Notifikace

Vazba na původní sekce: REQ-19-*. Důkazy: `src/Notifications`, `tests/NotificationPreferencesTest.php`, `tests/OverdueTest.php`, `src/Notifications/UpcomingService.php`, `tests/UpcomingTest.php`, `tests/e2e/upcoming.spec.js`, `src/Notifications/ClientNotificationPreferences.php`, `tests/ClientNotificationPreferencesTest.php`, `tests/e2e/client-notifications.spec.js`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-15-01 | Skutečné reminder/overdue/communication/recurring zdroje | Implementováno a lokálně ověřeno | — |
| CAP-15-02 | Per-event owner kanály s version | Implementováno a lokálně ověřeno | — |
| CAP-15-03 | Revalidace relevance a grantu před transportem | Implementováno a lokálně ověřeno | — |
| CAP-15-04 | Bezpečnostní reset/pozvánka samostatnými pravidly | Implementováno a lokálně ověřeno | — |
| CAP-15-05 | Klientské preference kanálů | Implementováno a lokálně ověřeno | Inbox a email pro zprávy a odpovědi na požadavky; klientský push není podporován. Skutečné doručení neověřeno. |
| CAP-15-06 | Blížící se termín projektu | Implementováno a lokálně ověřeno | Pevná okna 3 dny projekt / 7 dnů služba; scheduler a skutečné doručení zůstávají neověřené. |
| CAP-15-07 | Upcoming recurring před obdobím | Implementováno a lokálně ověřeno | Pevná okna 3 dny projekt / 7 dnů služba; scheduler a skutečné doručení zůstávají neověřené. |

## Fronta

Vazba na původní sekce: REQ-20-*. Důkazy: `src/Notifications/QueueService.php`, `tests/QueueTest.php`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-16-01 | Šifrovaný outbox a unikátní dedupe | Implementováno a lokálně ověřeno | — |
| CAP-16-02 | Lease rezervace a SKIP LOCKED SQL | Implementováno a lokálně ověřeno | — |
| CAP-16-03 | Retry/backoff/max attempts | Implementováno a lokálně ověřeno | — |
| CAP-16-04 | Recovery expirovaných lease | Implementováno a lokálně ověřeno | — |
| CAP-16-05 | Bezpečné API list/control bez payloadu | Implementováno a lokálně ověřeno | — |
| CAP-16-06 | Transakční rollback s doménovou změnou | Implementováno a lokálně ověřeno | — |
| CAP-16-07 | Úplná administrace fronty | Implementováno a lokálně ověřeno | — |
| CAP-16-08 | Víceprocesové MySQL ověření workerů | Implementováno a lokálně ověřeno | — |

## Transporty

Vazba na původní sekce: REQ-21-*, REQ-22-*. Důkazy: `src/Notifications`, `tests/TransportTest.php`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-17-01 | PHPMailer UTF-8/HTML/plain/PDF MIME | Implementováno a lokálně ověřeno | — |
| CAP-17-02 | SMTP konfigurace a safe chyby | Implementováno a lokálně ověřeno | — |
| CAP-17-03 | Push RFC3986/bounds/timeout/HTTP klasifikace | Implementováno a lokálně ověřeno | — |
| CAP-17-04 | Adapter mocky bez sítě | Implementováno a lokálně ověřeno | — |
| CAP-17-05 | Skutečný SMTP/TLS test doručení | Chybí / neověřeno | Provozní krok odložen podle uživatele; viz LOCAL_ACCEPTANCE.md a DEPLOYMENT.md. |
| CAP-17-06 | Skutečný WirePusher/provider kontrakt | Částečně | Skutečný read-only cURL/TLS200 ověřen; doručení zařízení a úplný živý response kontrakt neověřené. |

## Crony a monitoring

Vazba na původní sekce: REQ-23-*. Důkazy: `src/Core/OperationsService.php`, `tests/OperationsTest.php`, `docs/CRON.md`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-18-01 | CLI procesory a dokumentovaný plán | Implementováno a lokálně ověřeno | — |
| CAP-18-02 | File locks a execution logs | Implementováno a lokálně ověřeno | — |
| CAP-18-03 | Owner opt-in/grace/late/failed/stuck přehled | Implementováno a lokálně ověřeno | — |
| CAP-18-04 | Queue backlog/leases/failed scope | Implementováno a lokálně ověřeno | — |
| CAP-18-05 | Incident dedupe/resolve/generation | Implementováno a lokálně ověřeno | — |
| CAP-18-06 | Instalace a ověření scheduleru na cílovém serveru | Chybí / neověřeno | Provozní krok odložen podle uživatele; viz LOCAL_ACCEPTANCE.md a DEPLOYMENT.md. |
| CAP-18-07 | Vnější dohled při úplném výpadku serveru | Chybí / neověřeno | Provozní krok odložen podle uživatele; viz LOCAL_ACCEPTANCE.md a DEPLOYMENT.md. |

## Nastavení

Vazba na původní sekce: REQ-24-*. Důkazy: `src/Core/Application.php`, `public/assets/app.js`, `src/Auth/ProfileService.php`, `tests/ProfileTest.php`, `tests/e2e/profile.spec.js`, `src/Notifications/ReminderDefaults.php`, `tests/ReminderDefaultsTest.php`, `tests/e2e/reminder-defaults.spec.js`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-19-01 | Jméno/email/heslo | Implementováno a lokálně ověřeno | — |
| CAP-19-02 | Light/dark/system | Implementováno a lokálně ověřeno | — |
| CAP-19-03 | Billing/ICS/kategorie/štítky | Implementováno a lokálně ověřeno | — |
| CAP-19-04 | Dostupnost kanálů/verze/DB/cron/queue stav | Implementováno a lokálně ověřeno | — |
| CAP-19-05 | Změna username | Implementováno a lokálně ověřeno | — |
| CAP-19-06 | Pevná čeština a Europe/Prague dle rozhodnutí uživatele | Implementováno a lokálně ověřeno | Původní přepínání zrušeno výslovným pokynem 8. 12. 2026; nejde o implementaci více jazyků/pásem. |
| CAP-19-07 | Výchozí reminder předvolby | Implementováno a lokálně ověřeno | — |

## UX

Vazba na původní sekce: REQ-25-*. Důkazy: `public/assets`, `tests/e2e`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-20-01 | Responzivní light/dark vizuální systém | Implementováno a lokálně ověřeno | — |
| CAP-20-02 | Dialogy, formuláře, toasty a prázdné/chybové stavy | Implementováno a lokálně ověřeno | — |
| CAP-20-03 | Asynchronní běžné operace a disable při ukládání | Implementováno a lokálně ověřeno | — |
| CAP-20-04 | Globální hledání s permissions | Implementováno a lokálně ověřeno | — |
| CAP-20-05 | Klávesnice/a11y ve všech scénářích | Částečně | Axe hlavní stránky/editor light/dark a klávesnicové E2E prošly; kompletní manuální audit všech možných stavů není certifikovaný. |
| CAP-20-06 | Všechna potvrzení bez promptů | Implementováno a lokálně ověřeno | — |
| CAP-20-07 | České prostředí a sdílené popisky podle rozhodnutí uživatele | Implementováno a lokálně ověřeno | Pouze čeština; celý katalog dalších jazyků ani přepínač se podle ADR048 nyní nezavádí. |
| CAP-20-08 | Ikonová knihovna | Implementováno a lokálně ověřeno | — |

## Bezpečnost

Vazba na původní sekce: REQ-26-*. Důkazy: `src/Auth`, `src/Core/Application.php`, `docs/SECURITY.md`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-21-01 | CSRF, sessions cookies a bezpečnostní hlavičky | Implementováno a lokálně ověřeno | — |
| CAP-21-02 | Owner/client ownership a IDOR testy | Implementováno a lokálně ověřeno | — |
| CAP-21-03 | Escapování a bezpečný Markdown | Implementováno a lokálně ověřeno | — |
| CAP-21-04 | Privátní tokeny/PDF/config a kontrola secretů | Implementováno a lokálně ověřeno | — |
| CAP-21-05 | Akční/anonymní rate limity | Implementováno a lokálně ověřeno | — |
| CAP-21-06 | Úplný penetrační/load/security audit | Částečně | Interní security review/E2E, dependency/secret audit a velké fixture seznamy prošly; externí pentest/zátěž cílového serveru odložené. |

## Historie a logy

Vazba na původní sekce: REQ-27-*, REQ-31-*. Důkazy: `src/Core/Logger.php`, `docs/SECURITY.md`, `tests/AuditTest.php`, `tests/BackupTest.php`, `tests/FileMaintenanceTest.php`, `tools/mysql-integration.php`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-22-01 | Oddělená DB activity a security audit | Implementováno a lokálně ověřeno | — |
| CAP-22-02 | Bezpečné request chyby a Monolog rotace | Implementováno a lokálně ověřeno | — |
| CAP-22-03 | Úplnost původních/nových hodnot a všech akcí | Implementováno a lokálně ověřeno | — |
| CAP-22-04 | Souborové error/security/cron/delivery kanály | Implementováno a lokálně ověřeno | — |
| CAP-22-05 | Automatický úklid orphan PDF/temp | Implementováno a lokálně ověřeno | — |
| CAP-22-06 | Bezpečný zálohovací skript | Implementováno a lokálně ověřeno | — |
| CAP-22-07 | Prakticky ověřená obnova zálohy | Implementováno a lokálně ověřeno | — |

## API a testování

Vazba na původní sekce: REQ-29-*, REQ-32-*. Důkazy: `docs/API.md`, `tests`, `tools/test-router.php`, `tests/ApiTokenTest.php`, `tests/e2e/security.spec.js`, `tools/mysql-integration.php`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-23-01 | Verzované JSON API pro skutečné moduly | Implementováno a lokálně ověřeno | — |
| CAP-23-02 | Sdílená business logika/validace/status kódy | Implementováno a lokálně ověřeno | — |
| CAP-23-03 | Paginace/filtry/řazení všude | Implementováno a lokálně ověřeno | Pracovní i portálové seznamy, služby/historie a pozvánky mají stránky; bounded přehledy odkazují na celé výsledky. |
| CAP-23-04 | Mobilní autentizační tokeny | Implementováno a lokálně ověřeno | — |
| CAP-23-05 | Izolované PHP/SQLite a Chromium scénáře | Implementováno a lokálně ověřeno | — |
| CAP-23-06 | Peníze/PDF/recurrence/ICS/calendar/transport testy | Implementováno a lokálně ověřeno | — |
| CAP-23-07 | Samostatná MySQL test DB a concurrency scénáře | Implementováno a lokálně ověřeno | — |
| CAP-23-08 | PHP 8.3 Linux/Nginx/FPM smoke | Chybí / neověřeno | Provozní krok odložen podle uživatele; viz LOCAL_ACCEPTANCE.md a DEPLOYMENT.md. |

## Dokumentace a předání

Vazba na původní sekce: REQ-02-*, REQ-34-*, REQ-35-*. Důkazy: `docs`, `AGENTS.md`, `docs/FINAL_REVIEW.md`, `docs/final-review-assessment.json`.

| ID | Kontrola | Stav | Co zbývá |
|---|---|---|---|
| CAP-24-01 | Analýza a 1520 traceable původních ustanovení | Implementováno a lokálně ověřeno | — |
| CAP-24-02 | Architektura/API/security/deployment/runbook | Implementováno a lokálně ověřeno | — |
| CAP-24-03 | Individuální finální akceptace všech REQ | Implementováno a lokálně ověřeno | Každé původní ID má konkrétní modul, ověření, stav a omezení; není to1520 jednotlivých testů ani produkční akceptace. |
| CAP-24-04 | Kompletní produkční Definition of Done | Chybí / neověřeno | Provozní krok odložen podle uživatele; viz LOCAL_ACCEPTANCE.md a DEPLOYMENT.md. |
