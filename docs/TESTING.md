# Testovací strategie

PHPUnit: router, validace, auth, role/IDOR, stavové přechody, peněžní aritmetika, recurrence (31. den, únor, leap year), ICS escaping/folding a DST.

Integrace: izolovaná SQLite pro rychlou zpětnou vazbu a samostatná MySQL pro migrace, FK, souběh řad, konverze a queue SKIP LOCKED/lease. Nikdy produkční DB. Transakční rollback, konflikt version a dedupe opakovaných příkazů.

E2E: přihlášení, vytvoření projektu a úkolu, checklist, myšlenka → úkol, škola, klient A/B izolace, vystavení a PDF, částečná platba, opakovaná služba a mock notifikace. Mobilní viewport, klávesnice, prázdné stavy, 404/419/422. SMTP/Push pouze mock.

Výsledky konkrétních běhů budou v PROGRESS a FINAL_REVIEW. Neprovedený test nesmí být označen jako splněný.

## Provedené běhy

8. 12. 2026: 27 PHP testů, 106 assertions, pět Chromium E2E scénářů prošlo. PHP 8.5.7. Unit/integration DB je in-memory SQLite; E2E je storage/e2e.sqlite přes tools/test-router.php, který vůbec nenačítá config.php. Prohlížečové snímky desktop dashboardu a mobilního dark settings viz ignorované test-results/dashboard.png a mobile.png.

Opravené problémy odhalené E2E: přístupné názvy selectů, Escape v search inputu a dostupnost odhlášení na nízkém viewportu (scroll sidebar). Testy nejsou pouhým lintem.

PHPUnit soubory: WorkspaceTest (auth/CRUD/IDOR/conversion/checklist/school/router), QueueTest (crypto/dedupe/rollback/retry/lease/reset), TemporalTest (UTC vs Prague day), TaxonomyTest (tags/categories/Markdown/context). Playwright testuje skutečné formuláře a DB ukládání v odděleném prostředí. Scénáře finance/ICS/recurrence/portál byly doplněny ve verzi 0.4 níže; MySQL concurrency a skutečné doručení zůstávají plánem.

## 0.4 — předchozí ověřený celek

52 PHPUnit testů / 300 assertions a osm Chromium E2E scénářů. Přibyly PortalTest, InvoiceTest, RecurringTest, CalendarTest a browser billing/portal/calendar. Calendar obsahuje i validátor standardu, detekci duplicitních default properties a přesné 75okt. folding. Datové scénáře jsou in-memory nebo storage/e2e.sqlite. Nástroje nad finální DB provedly pouze migrace a health-check, nikoliv testovací účty/faktury/služby.

PDF visual fixture tools/pdf-review.php vytváří 65 řádků, dvě sazby DPH a českou diakritiku do storage/pdf-review; všech pět stran renderováno Popplerem a prohlédnuto. Snímky E2E v test-results jsou ignorované, nikoli produkční data. Testovat multi-process MySQL, PHP 8.3 a cílový Linux/Nginx samostatně před produkční akceptací.


## 0.5 — předchozí ověřený celek

73 PHPUnit testů / 426 assertions a 10 Chromium E2E. Nové ReminderTest, NotificationPreferencesTest, OverdueTest, InboxTest a PortalTest worker reauthorization. Prohlížeč testuje reminder dialog/rebase/completion/preference persistence a skutečný isolated cron → inbox, 31 zpráv přes dvě stránky, archive bulk, filtr a deep link. Mobilní inbox vizuálně zkontrolován bez horizontálního přetečení. tools/test-run-cron.php nikdy nenačítá config.php a neumí síťový transport. MariaDB obdržela jen migrace 009–011; produkční procesory ani testovací CRUD se nespouštěly. Skutečné doručení, víceprocesová MariaDB a serverový crontab nadále neověřené.

## 0.6 — předchozí ověřený celek

93 PHPUnit testů / 571 assertions, 11 Chromium scénářů. InvitationTest: pending/one-use/hash/expiry/revoke/rotation/cooldown/IP limit/ownership/rollback/worker/session reset. PortalTest: dvě identity stejného klienta, can_edit, revoked capability, stale version a bez duplicitního inboxu. TransportTest: reálný PHPMailer MIME s náhradním send a HTTP boundary mock pro push; žádný síťový přenos. invitations E2E: owner UI/disabled SMTP/link, potvrzení hesla, anonymní aktivace a klientský login/edit/XSS/dead token. Mobilní portál vizuálně zkontrolován.

E2E fixtures.js před každým scénářem čistí pouze login_attempts v pevně určené storage/e2e.sqlite přes CLI test-reset-limits.php. Scénáře tak nevyčerpávají navzájem okna přihlášení; produkční konfigurace/rate limit se nemění a v rámci každého scénáře běží normálně. Finální DB dostala pouze migraci 012 a read-only health-check, žádné testovací invitation údaje. MySQL concurrency, skutečné SMTP/cURL/TLS/provider a Linux stále nejsou ověřené.

## 0.7 — předchozí ověřený celek

106 PHPUnit testů / 653 assertions a 12 Chromium E2E. MoneyTest ověřuje celé haléře a chybu dvojího zaokrouhlení, overflow a JSON precision. ProjectFinanceTest ověřuje zdrojové položky/rezervace/rollback/měny/snapshoty/platby/uvolnění, náklady, stránkování a klientskou neviditelnost. E2E project-finance provádí reálné formuláře s 0,10/123,45 Kč, kontroluje API 10/12345 haléřů, náklad 4567 a koncept 12375, hlavičku a zrušení. Mobilní finance vizuálně zkontrolovány. tools/audit-money.php read-only ověřil všech 15 BIGINT peněžních sloupců ve finální MariaDB; nad jejími daty se nevykonávaly business testy. Multi-process MySQL a odborný účetní audit zůstávají otevřené.

## 0.8 — předchozí ověřený celek

112 PHPUnit testů / 686 assertions, 13 Chromium E2E. OperationsTest: disabled/grace/old history, failed/stuck/recovery/recur dedupe, backlog/lease bezpečné metriky, configure version/role, queued stale alert cancellation. operations E2E reálně spouští izolovaný monitor, ověřuje jeden incident, bezpečný report, opt-in/disable a mobilní table scroll. Mobilní přehled vizuálně zkontrolován; scoped tabulka má minimální šířku, horizontální scroll uvnitř panelu. MariaDB přijala jen migraci 014 a read-only kontroly; žádné testovací incidenty nad finálními daty.

Odhad implementace je samostatná ručně posouzená matice 180 kontrol (IMPLEMENTATION_STATUS.md), nevypočítává se z počtu testů. Kompletní produkční akceptace a MySQL souběh zůstávají otevřené.

## 0.9 — poslední ověřený celek

118 PHPUnit testů / 721 assertions a 14 Chromium scénářů. DashboardTest pokrývá Prague midnight/status, školu/projektové skupiny, owner/client scope, comments/unread a clipping, celé zůstatky po platbě, paid/draft/void a recurring pause/end/no writes. CalendarTest ověřuje pause/index/end projekci. dashboard E2E má America/New_York timezone, reálnou klientskou zprávu, 9981 haléřů, školu, recurring a rychlé formuláře/anchor; mobilní dashboard vizuálně zkontrolován a scoped CSS oprava znovu ověřena cíleným scénářem. Finální DB pouze index migration 015 + read-only zdraví/money schema audit, nikoliv business testy.

## Rozšíření profilu po 0.9

ProfileTest: 2 testy/18 assertions, isolated SQLite, role/validace/cross-column kolize/password/revokace sessions-resetů/idempotentní seed po přejmenování. Nový Chromium profile E2E ověřuje celý formulář, chybné heslo, logout/login novým jménem a obnovu fixture; kompletní sada 15 scénářů prošla. Bez zápisu testovacích dat do finální DB a bez skutečných notifikací.

## Výchozí připomínky 0.10

ReminderDefaultsTest: 3 testy/32 assertions ověřují opt-in, validaci/role/owner scope/version, čekání bez termínu, přesné Prague datumy, izolaci existujících snapshotů, opt-out, dokončený úkol, transakční rollback, převody poznámky/backlogu a duplicity. Nový reminder-defaults.spec.js ověřuje skutečné nastavení, reload, vytvoření přes editor, per-task opt-out a zachování plánů po vypnutí. Vše izolovaná SQLite.

Regresní sada při vývoji odhalila přístup k chybějícímu přepínači ve sdíleném backlog formuláři; opravena výchozí hodnota při nepřítomnosti pole. Konverze poznámky/backlogu mají samostatné atomické testy; nezdvojují připomínky při opakovaném převodu.

## Upcoming 0.11

UpcomingTest ověřuje Prague midnight, okna a stavy projektu, změny termínu/dedupe/owner scope, service pause/end/cursor/no invoice, 104-record keyset batch, muted receipt a zrušení queued emailu po dokončení. Mock transport, žádná síť. upcoming E2E spouští izolované CLI, kontroluje jediné inbox zprávy, funkční odkazy, neměnnou cenu 12345 haléřů/cursor/occurrences a preference.

## Klientské preference 0.12

ClientNotificationPreferencesTest: defaulty/role/validace/version, izolace i v rámci stejné firmy, muted receipt a žádný replay, nezávislé odpovědi na požadavky, preference a deaktivace ruší queued email před mock transportem. client-notifications E2E: skutečné formuláře/reload, CSRF 419, version 409, owner/client 403, zachování historie a vypnutí nových inbox zpráv, mobil bez overflow. Jen SQLite/mock.

## Pracovní seznamy 0.13

CollectionTest: stable title/due sorting/null-last, SQL sort injection, page clamp a number validation/cap, owner isolation, Prague 23hodinový DST den s UTC termíny, notes flags včetně 0, projekt 105 tasků/progress a metadata. Collections E2E: 32 úkolů přes API, skutečné UI sort/page/date/URL/reload, notes filtry, progress a view-all link, mobil bez overflow. Zjištěna kompatibilita per_page=999=>100 v dřívějším testu, zachována.

Po doplnění většího datasetu se ukázala závislost starého workflow E2E na první stránce Kanbanu. Test nyní filtruje konkrétní Process thought před jeho změnou stavu; nevyžaduje, aby všechny záznamy byly na první stránce. Nový test současně ověřuje reálný přechod mezi třemi stránkami.

Finální regresní běh 0.13: 133 PHP testů/844 assertions a 19 Chromium E2E scénářů OK. PHP 8.5.7 + izolovaná SQLite. Větší datasety jsou testovací a nebyly vložené do finální MariaDB.

## Lokální dokončování 0.14

LookupTest 510 projektů, DTO/owner/context/wildcard/paging; lookup E2E zachová vazbu mimo500 při edit/reload/filter. Dialog E2E nedovolí native dialog, ověří checklist edit/escape/remove. CollectionTest 55 backlog nápadů a single-item owner scope. QueueAdminTest 104 jobs/51 attempts a žádné payloady/adresáti. LoggerTest 5 rotovaných JSON kanálů a whitelist citlivého contextu. První úplná sada před loggingem prošla 137 PHP /879 a 21 browser scénářů.

## Aktuální lokální ověření 0.15

Úplná sada po hlavním dokončení:151 PHP/1040 assertions a28 Chromium E2E. Navazující Invitation/Collection testy přidaly dvě kontroly (historie105 pozvánek a počty overdue); poslední počty jsou v LOCAL_ACCEPTANCE/PROGRESS. Focused ověření po doplnění pagination pozvánek/backup cursoru:9 PHP/86,2 E2E. Calendar/security po čisté UTC aritmetice:3 E2E. Závěrečná úplná sada se eviduje samostatně.

tools/mysql-integration.php prochází13 kontrol ve skutečné izolované loopback MariaDB11.4.14, včetně multiprocess číselných řad/queue/recurrence/rezervací a AES obnovy. Reálný config.php nikdy nenačítá. tools/test-clean-install.ps1 kopíruje pouze verzovatelné soubory do nového privátního storage/install-proof-*; instaluje no-dev závislosti, vytvoří vlastní SQLite/config, dvakrát migruje, seeduje vývojového ownera a ověří health/loginHTTP200/anonymníAPI401. Testovací server3002 po sobě ukončí, finální DB ani SMTP/push nepoužije.

Security E2E kontroluje401/403/404/413/419, origin/CSRF, neplatný bearer, nepublikování config/storage, hlavičky/cookies a SQL payload jako hledaný text. Axe kontroluje hlavní stránky/editor v light/dark, základní klávesnicové scénáře jsou v E2E. Jde o interní kontrolu, nikoli tvrzení o úplné penetrační nebo WCAG certifikaci. Před nasazením ověřit cílový Linux/PHP8.3/FPM/HTTPS a skutečné doručení dle domluvy.
