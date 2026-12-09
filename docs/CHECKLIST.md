# Implementační checklist — lokální předání0.15

Aktuální akceptace a limity: LOCAL_ACCEPTANCE.md. Původní obecná devítibodová šablona byla nahrazena skutečnými kontrolami níže; status není odvozen jen z existence souborů. Nasazení/živé transporty jsou odložené. Kompletní PHP154/1051 a Chromium28/28 prošly, lokální MariaDB concurrency/restore a čistá instalace také.

## Aktuální uzavřené místní celky

- [x] LOCAL-001: Pracovní moduly, konverze, kontexty, velké seznamy a Praha; Workspace/Collection/Lookup/Temporal/LocalTime + E2E.
- [x] LOCAL-002: Klienti/portál/granty/pozvánky a revokace/viditelnost; Portal/Invitation/PortalInbox/PortalPagination + E2E.
- [x] LOCAL-003: Faktury/platby/snapshot/PDF/opravné doklady a finance; Invoice/Correction/Money/Finance + E2E, vizuálníPDF proof.
- [x] LOCAL-004: Recurrence/dedupe/catch-up/fair batch a aktuální předpovědi; Recurring/Upcoming + MariaDB multiprocess.
- [x] LOCAL-005: Queue/rate-limit/auth/CSRF/owner-client izolace, bezpečné logy; příslušné PHP + security E2E.
- [x] LOCAL-006: Historie/entity filter/bezpečné before-after/změny nastavení; AuditTest + E2E.
- [x] LOCAL-007: Backup/restore/orphan cleanup; Backup/FileMaintenance + skutečná izolovaná MariaDB obnova.
- [x] LOCAL-008: Responzivita/klávesnice/základní axe light-dark a české formuláře;28 browser scénářů.
- [x] LOCAL-009: Čistá no-dev instalace,19 migrací opakovaně, seed/health/login/APIguard; test-clean-install.ps1.
- [x] LOCAL-010: Samostatná kontrola1520 ID, dokumentace a aktualizovaná širší matice95 %; FINAL_REVIEW a IMPLEMENTATION_STATUS.

## Konkrétní ověřené přírůstky 0.2

Následuje historie konkrétních ověřených přírůstků. Aktuální výsledky a limity jsou nahoře a v LOCAL_ACCEPTANCE; MySQL souběh byl později ověřen izolovaně.

- [x] CORE-101: Composer PSR-4 a lock, composer validate/audit; ověřeno CLI.
- [x] CORE-102: Vlastní router 404/405 a parametrická ID; WorkspaceTest::testRouterParametersAndMethodHandling.
- [x] CORE-103: Nové MariaDB migrace s FK, checksumem a opakovaným během bez změn; CLI a datový slovník.
- [x] AUTH-101: Owner seeder neobnovuje existující heslo; WorkspaceTest::testMigrationsAreRepeatableAndSeedPreservesPassword.
- [x] AUTH-102: Username/e-mail login a sdílený account rate limit; testAuthenticationAndBruteForceLimit.
- [x] AUTH-103: Změna hesla revokuje sessions; testPasswordChangeRevokesAllSessions.
- [x] AUTH-104: Reset má hash tokenu, šifrovaný job, expiraci a jednorázovost; QueueTest.
- [x] TASKS-101: Create/edit přes formulář a reálnou izolovanou DB; E2E owner workflow.
- [x] TASKS-102: Optimistic version odmítne stale update; PHP a HTTP E2E 409.
- [x] TASKS-103: Checklist create/check/edit/order/delete a správný task parent; PHP a E2E.
- [x] TASKS-104: Seznam, tabulka a kanban; kanban state mutation ověřena E2E.
- [x] TASKS-105: Validace kalendářních dat, UTC a Praha DST; TemporalTest a WorkspaceTest.
- [x] NOTES-101: Rychlá myšlenka je systémová kategorie bez povinného názvu; PHP a E2E.
- [x] NOTES-102: Konverze myšlenky na úkol, rollback nevalidního termínu a duplicate protection; PHP a E2E.
- [x] NOTES-103: Markdown escapes HTML a zakazuje unsafe links; TaxonomyTest a browser render.
- [x] NOTES-104: Tag vazby, filtrace, zachování při status patch a rollback invalidního tagu; TaxonomyTest.
- [x] NOTES-105: System/in-use category deletion protection; TaxonomyTest, vlastní kategorie přes E2E.
- [x] PROJECTS-101: Jeden model pro personal/school/order a owner-only FK; PHP validace.
- [x] PROJECTS-102: Backlog modal prefill, cancel a duplicate-safe conversion; PHP a E2E.
- [x] PROJECTS-103: Postup z úkolů bez cancelled, empty 0 procent; WorkspaceTest.
- [x] SCHOOL-101: Období → předmět → projekt → task inheritance; PHP a mobilní E2E.
- [x] SECURITY-101: Owner isolation/cross-owner FK a client deny; WorkspaceTest.
- [x] SECURITY-102: CSRF, Origin, XSS, SQL injection a private config 404; PHP a E2E.
- [x] QUEUE-101: Encrypted payload, dedupe, transactional rollback a bezpečné list API; QueueTest.
- [x] QUEUE-102: Retry backoff, permanent fail, exclusive reserve, expired lease a reset expiry; QueueTest v SQLite.
- [x] SETTINGS-101: Profil a password služby, persisted light/dark/system UI; PHP a E2E.

## Rozpracování navazujících modulů

- [x] PORTAL-201: Client account activation/invitation; InvitationTest + invitations E2E, skutečné doručení neověřeno.
- [x] PORTAL-202: Client-project capability grants.
- [x] PORTAL-203: Public/internal DTO whitelist across all outputs.
- [x] PORTAL-204: Hash-only expiring read-only share tokens.
- [x] PORTAL-205: Client A/B E2E isolation.
- [x] PORTAL-206: Requests approval/rejection/transactional conversion.

- [x] BILLING-201: Exact decimal/minor-unit arithmetic and currency validation.
- [x] BILLING-202: Atomic concurrent sequence reservation.
- [x] BILLING-203: Supplier/customer/line-item immutable snapshots.
- [x] BILLING-204: Partial payments/overpayment/storno.
- [x] BILLING-205: Private PDF generation, archival and authorized download.
- [x] BILLING-206: Enqueue invoice email with generated attachment.

- [x] RECURRING-201: Weekly/monthly/quarterly/semiannual/annual/custom schedule.
- [x] RECURRING-202: Anchor day 29/30/31 without drift.
- [x] RECURRING-203: Leap years, pause/end and changed-price history.
- [x] RECURRING-204: Unique occurrence period and catch-up after outage.
- [x] RECURRING-205: Draft default and explicit permission for automatic issue.

- [x] CALENDAR-201: Shared aggregation of actual source entities.
- [x] CALENDAR-202: Independent events and source filters.
- [x] CALENDAR-203: Month/week/day/upcoming UI.
- [x] CALENDAR-204: Hashed feed tokens create/revoke/regenerate.
- [x] CALENDAR-205: Stable ICS UID, escaping, line folding, all-day exclusive DTEND.
- [x] CALENDAR-206: Feed scope and client data isolation.

- [x] OPERATIONS-201: Dedicated MySQL test database.
- [x] OPERATIONS-202: Concurrent MySQL queue and invoice tests.
- [ ] OPERATIONS-203: Linux PHP 8.3/Nginx installation smoke.
- [x] OPERATIONS-204: Encrypted database/config/PDF backup and verified restore.
- [x] OPERATIONS-205: Separate file log channels and retention.
- [x] OPERATIONS-206: Full per-requirement final audit.

## Konkrétní ověřené přírůstky 0.4

- [x] PORTAL-301: Přímé klientské účty a deaktivace s revokací; PortalTest a portal E2E. E-mail invitation doplněna v 0.6.
- [x] BILLING-301: Sekvenční roční čísla, duplicate-issue ochrana, SQL row lock a unikátní klíč; InvoiceTest. Souběžné MySQL ověření BILLING-202 zůstává otevřené.
- [x] BILLING-302: Přeplatek jedné faktury nesnižuje jinou pohledávku, měny odděleny; InvoiceTest.
- [x] BILLING-303: Klientské PDF vyžaduje vlastní obchodní identitu a grant, DTO bez interních platebních poznámek; InvoiceTest.
- [x] CALENDAR-301: ICS přes sabre/vobject včetně standard validatoru, stabilních UID, UTC/DST, cancellation, line folding a hash tokenů; CalendarTest + calendar E2E.
- [x] RECURRING-301: Neúplný auto-issue vrátí celou occurrence/invoice transakci, zachová cursor, další běh uspěje po opravě; RecurringTest.
- [x] REMINDERS-301: Absolutní a relativní připomínky úkolů, přepočet a cancel při dokončení; ReminderTest a reminders E2E.
- [x] NOTIFICATIONS-301: Preference událostí/kanálů, transport-level mock a cron liveness monitoring.
- [x] BILLING-304: Samostatné billing-items, plánované ceny/náklady a slučování do faktur; ProjectFinanceTest + project-finance E2E, MySQL souběh otevřený.
- [ ] BILLING-305: Další cizoměnové DPH/kurzy, volitelné QR a odborný předprodukční audit; úplné opravné doklady jsou již ověřené v CORRECTIONS-1001.

- [x] SEARCH-301: Globální hledání zahrnuje číslo/odběratele faktury, owner-only scope a funkční odkaz na fakturu; billing E2E.

## Konkrétní ověřené přírůstky 0.5

- [x] REMINDERS-302: Generation a worker relevance guard proti stale/manual retry; rollback inbox/outbox, catch-up, chybějící termín, znovuotevření a ruční vypnutí; ReminderTest.
- [x] NOTIFICATIONS-302: Owner per-event kanály, version, dostupnost transportu a guard po změně preference; NotificationPreferencesTest + reminders E2E. Zbytek NOTIFICATIONS-301 zůstává otevřený.
- [x] NOTIFICATIONS-303: Klientské granty/task visibility revalidované před transportem, staré unscoped jobs cancelled; PortalTest a NotificationPreferencesTest.
- [x] NOTIFICATIONS-304: Overdue úkol/faktura, Prague midnight vs UTC, částečné platby/přeplatky/reversal, dedupe na termín a keyset batch; OverdueTest.
- [x] INBOX-301: Hledání/filtry/stránkování/bulk s atomickou ownership kontrolou a whitelistované deep links; InboxTest + inbox E2E + mobilní vizuální kontrola.
- [x] CRON-301: reminders:process, tasks:check-overdue a invoices:check-overdue skutečně implementované CLI příkazy; izolovaný cron→inbox E2E. Instalace crontabu na cílovém serveru neověřena.
- [x] NOTIFICATIONS-305: Výchozí připomínky, upcoming project/service, klientské preference a monitoring cron liveness.

## Konkrétní ověřené přírůstky 0.6

- [x] PORTAL-302: Pending neaktivní účet, hash-only pozvánka, 72h expiry, one-use přijetí vlastním heslem, rotace/revokace a zrušení starých jobs; InvitationTest a invitations E2E.
- [x] PORTAL-303: Vlastní komentář v klientském dialogu, version, současné capability/autor/task scope, bezpečný HTML výstup a čas úpravy; PortalTest + invitations E2E.
- [x] NOTIFICATIONS-306: PHPMailer adapter s reálným MIME, UTF-8/escaping/alternativou/PDF, STARTTLS/SMTPS konfigurace a safe errors; TransportTest bez síťového odesílání.
- [x] NOTIFICATIONS-307: WirePusher HTTP boundary mock, RFC3986, Unicode bounds, timeout, 429/5xx/network retry vs 4xx/redirect, disabled/endpoint guard; TransportTest. Reálný cURL/TLS/provider kontrakt neověřen.
- [x] TESTING-301: E2E scénáře izolují rate-limit okna ve vlastní SQLite fixture; produkční limiter zůstává beze změny a během každého scénáře aktivní.

## Konkrétní ověřené přírůstky 0.7

- [x] MONEY-401: Read-only finální schema audit, 15 BIGINT peněžních sloupců, žádné decimal/float, uložené haléře; tools/audit-money.php.
- [x] MONEY-402: Sdílený InvoiceLine, jedno zaokrouhlení základu po slevě bez overflow; MoneyTest (0,10+0,20, půlhaléř, zlomek množství/sleva, DPH, maximum). Vydané snapshoty se nemění.
- [x] MONEY-403: JSON přesné celé číslice nad JS safe integer, BigInt frontend a explicitní aggregate overflow; MoneyTest.
- [x] BILLING-401: Ready položky → jeden koncept, version/ownership/currency guard, rollback, duplicate reservation, snapshots a uvolnění při void; ProjectFinanceTest + E2E.
- [x] BILLING-402: Interní náklady/plány a finanční kategorie odděleně podle měn, žádný únik přes client finance, stránkování; ProjectFinanceTest + mobilní E2E kontrola.

## Konkrétní ověřené přírůstky 0.8

- [x] OPERATIONS-401: Owner-safe cron/queue přehled, opt-in/version/startup grace, failed/stuck/late, backlog/leases, bez payloadů; OperationsTest a operations E2E.
- [x] OPERATIONS-402: CLI monitor incident dedupe/resolve/generation a queued relevance guard, žádné synchronní odesílání; OperationsTest.
- [x] PROGRESS-401: Manuální funkční matice 180 kontrol s důkazy/mezerami a reprodukovatelným výpočtem přibližně 80 %; individuální finální akceptace původních REQ zůstává otevřená.
- [ ] OPERATIONS-403: Cílový scheduler a externí dohled při úplném výpadku serveru.

- [x] BRANDING-401: Originální imagegen logo jeX, webový brand a favicon/Apple Touch exporty, sdílené browser šablony, izolovaný smoke a vizuální desktop/mobile kontrola; BRANDING.md.

## Konkrétní ověřené přírůstky 0.9

- [x] DASHBOARD-501: Owner-scoped školní termíny/komunikace/unread/konkrétní faktury/recurring a všechny rychlé akce; DashboardTest + dashboard E2E.
- [x] DASHBOARD-502: Prague UTC hranice, done/cancelled/paid/void filtry, celé haléře, skutečné balance/high filtry a kotvy komentářů; DashboardTest + E2E v America/New_York.
- [x] CALENDAR-501: Sdílený read-only recurring forecast s kotvou, pauzami/end a bez side effects; CalendarTest + DashboardTest.
- [x] UI-501: Mobilní stretch panelů a jednokolonkové projektové karty dashboardu; vizuální review a E2E bez horizontálního přetečení.

- [x] PROFILE-601: Editace username/email s reautentizací, revokace sessions/resetů, cross-identifier kolize a rename-safe seeder; ProfileTest + profile E2E.
- [x] PROFILE-602: Nahrazeno výslovným pokynem uživatele 8. 12. 2026: pouze čeština a Europe/Prague, přepínání se nepožaduje.

- [x] REMINDERS-601: Owner/version výchozí předstihy a kanály, transakční nové úkoly, waiting, snapshot a opt-out; ReminderDefaultsTest + E2E.

- [x] NOTIFICATIONS-701: Upcoming project/service, Prague okna, pause/end/cursor, receipt dedupe, muted receipt, keyset batch a stale queue guard; UpcomingTest + upcoming E2E.
- [x] CRON-701: Implementované projects:check-upcoming/billing:check-upcoming s lock/log a monitor tolerancí; cílový scheduler zůstává otevřený.

- [x] PORTAL-801: Klientské inbox/email preference v portálu, whitelist/version/CSRF/owner-client izolace, muted receipt a queued cancellation; ClientNotificationPreferencesTest + client-notifications E2E.

- [x] COLLECTIONS-901: Whitelist sort/direction, page validation/clamp/cap, note flags, Prague due range/DST; CollectionTest + collections E2E.
- [x] PROJECTS-901: Postup všech úkolů v přehledu bez N+1, total metadata a odkazy z detailu na celé task/note seznamy; 105-task test.
- [x] COLLECTIONS-902: Vyhledávané/stránkované lookupy nad bootstrap 500, backlog a další velké detaily.

- [x] LOOKUPS-1001: Hledání/stránky/exact IDs, výběr i edit mimo bootstrap 500, scoped finance tasks, calendar a invoices; LookupTest + lookup E2E.
- [x] UI-1001: Bez prompt/confirm v assets, checklist edit/escape/delete dialog; dialogs E2E.
- [x] BACKLOG-1001: Bounded detail/list s total/page, single item scope pro edit/convert; CollectionTest.
- [x] QUEUE-1001: Safe filters/pages a paged attempts; QueueAdminTest.
- [x] LOGGING-1001: Pět oddělených JSON kanálů, whitelist context a rotace; LoggerTest.

## Ověřené lokální přírůstky 0.14

- [x] AUDIT-1001: Migrace016, bezpečný kontext a owner history; AuditTest + history E2E.
- [x] SECURITY-1001: Akční rate limit s Retry-After; RateLimiterTest.
- [x] BACKUP-1001: Oddělený AES256 klíč, šifrovaný DB/config/PDF archiv, ověřená izolovaná SQLite/MariaDB obnova; BackupTest + mysql-integration.
- [x] MAINTENANCE-1001: Dry-run/explicit apply orphan PDF/temp, ochrana referenced PDF; FileMaintenanceTest.
- [x] CORRECTIONS-1001: Úplná oprava bez nezrušených plateb, neměnné záporné haléře a vlastní PDF, autorizace/idempotency; InvoiceCorrectionTest + corrections E2E + vizuální proof.
- [x] MONEY-1001: Read-only finální schema audit 16 BIGINT money columns, žádný DECIMAL/FLOAT.
- [x] API-1001: Hash-only owner bearer tokens, password challenge/expiry/revoke/session rotation; ApiTokenTest + cookie-less HTTP E2E.
- [x] TIME-1001: Prague explicitní výběr podzimního výskytu a odmítnutí jarní mezery; LocalTimeTest.
- [x] PORTAL-1001: Inbox cursor a revalidace aktuálních oprávnění/viditelnosti; PortalInboxTest.
- [x] MYSQL-1001: Samostatná lokální MariaDB, multiprocess issue/queue/recurrence/allocations a encrypted restore, 13 kontrol OK.
- [x] PUSH-1001: Reprodukce errno60, ověřené Windows native CA bez vypnutí TLS, read-only HTTP200, safe klasifikace; TransportTest.
- [ ] PUSH-1002: Skutečné doručení na zařízení; zatím nebylo nástroji odesláno.
- [x] PORTAL-1002: Odstranit cap200 z klientských faktur a doplnit stránkování velkých portálových seznamů.
- [x] ACCEPTANCE-1001: Individuálně přezkoumat původní REQ a přepočítat historickou procentní matici.

## Finální lokální doplnění 0.16

- [x] FX-1601: EUR/USD s českým DPH, integer kurz/daň CZK, validita k DUZP a stop opakování při expiraci.
- [x] CORRECTIONS-1601: Více částečných/úplných snížení, kumulativní haléře, původní kurz/PDF, specifické přílohy a klientské přístupy.
- [x] REFUNDS-1601: Evidence skutečných vratek/storno, idempotence, souběh, čisté zůstatky ve všech finančních přehledech.
- [x] UPGRADE-1601: SQLite i MariaDB legacy upgrade do020 zachová snapshoty/PDF, ledger se backfilluje idempotentně.
- [x] ACCEPTANCE-1601: Úplné PHP/Chromium, 19 MariaDB kontrol, čistá no-dev instalace a render všech stran změněných PDF; výsledky v LOCAL_ACCEPTANCE.
- [ ] DEPLOYMENT-1601: Domluvené následné nasazení, scheduler, HTTPS a živé doručení/externí kalendář.

- [x] CLIENTS-ARES-001: Nový i existující klient: zadat IČO, Načíst z ARES, zkontrolovat/upravit a uložit. Checksum, normalizace, adresa/DIČ, kontakty/DPH zachované, bezpečné chyby, stale guard, owner/CSRF/rate-limit; AresTest a ares E2E.
