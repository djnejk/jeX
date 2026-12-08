# Databázový návrh

PK jsou číselné bigint; všechny vlastněné entity mají owner_id FK users. Indexy (owner_id,status,due_date) pro úkoly, (owner_id,type,status) pro projekty, (status,available_at,priority) pro queue. FK historických finančních dat RESTRICT; běžné checklisty CASCADE. Archivace projektů/klientů zachová historii.

Users: username a email unikátní, password_hash, role, active, session_version, last_login_at. Sessions: hash ID, user_id, expiry. Reset tokens: hash tokenu, expirace, jednorázová spotřeba.

Studijní období → předměty → projekty. Tasks mají project_id/subject_id, termín DATE nebo UTC DATETIME, status, priority, completed_at, version. Notes mají explicitní FK projekt/předmět/úkol/klient/období, category_id, pinned, processed, archived_at, converted_task_id. Backlog má unikátní converted_task_id a transakční konverzi. Tags přes samostatné vazební tabulky, žádný nekontrolovaný polymorfní FK.

Klient je obchodní subjekt; client_users propojují users s clients, project_permissions určují jednotlivé schopnosti. Comments mají právě jedno project_id/task_id a visibility. Client requests čekají na rozhodnutí vlastníka. Inbox má unikátní event_key+recipient.

Invoices: číslo unikátní po vystavení, currency, supplier/customer snapshot, neměnné řádky, přesné součty. Invoice payments jsou samostatné záznamy včetně storna. Sequences se zamykají v transakci. Recurring occurrences mají UNIQUE(service_id,period_start); uchovají cenu a vzniklou fakturu.

Notification jobs obsahují šifrovaný payload, dedupe_key UNIQUE, attempts, priority, available_at, lease_token, locked_until, finished_at. Delivery attempts neobsahují citlivé URL. Feed/sharing tokens pouze SHA-256 hash. Nastavení per user+key UNIQUE. Cron executions sledují start/end/error. Activity a audit jsou oddělené.

```mermaid
erDiagram
 USERS ||--o{ PROJECTS : owns
 USERS ||--o{ TASKS : owns
 STUDY_PERIODS ||--o{ SUBJECTS : contains
 SUBJECTS ||--o{ PROJECTS : school
 CLIENTS ||--o{ PROJECTS : orders
 PROJECTS ||--o{ TASKS : contains
 PROJECTS ||--o{ BACKLOG_ITEMS : plans
 TASKS ||--o{ CHECKLIST_ITEMS : steps
 PROJECTS ||--o{ NOTES : context
 CLIENTS ||--o{ INVOICES : billed
 INVOICES ||--o{ INVOICE_ITEMS : snapshots
 INVOICES ||--o{ INVOICE_PAYMENTS : receives
 RECURRING_SERVICES ||--o{ RECURRING_OCCURRENCES : generates
 NOTIFICATION_JOBS ||--o{ DELIVERY_ATTEMPTS : records
```

## Skutečné migrace

001_workspace, 002_notifications, 003_tags byly aplikovány na MariaDB 11.4.14 v databázi jex na db.example.com. Úplný aktuální slovník sloupců/FK je v [DATABASE_IMPLEMENTED.md](DATABASE_IMPLEMENTED.md). Tabulky pro finance, klientské granty, komentáře a kalendář byly doplněny migracemi 004–008; tabulky připomínek a preferencí přidávají migrace 009–011. Existující soubory migrací nelze měnit kvůli checksumům.

## Migrace 004–008

004: client_users, project_permissions, sharing_tokens, comments, client_requests a explicitní klientská viditelnost/texty. 005: invoices, invoice_items, invoice_payments a invoice_number_sequences. 006: finanční granty a účetní invoice_access. 007: recurring_services/occurrences/pauses. 008: calendar_events a calendar_feeds. Všech osm migrací nasazeno na finální MariaDB bez testovacího CRUD. Nové testy stále výhradně v oddělené SQLite. Detail každého sloupce a FK je nově regenerovaný DATABASE_IMPLEMENTED.md.

    client_users.user_id UNIQUE: jeden účet má jednu obchodní identitu, klient více účtů.
    project_permissions PRIMARY KEY(project_id,user_id): žádný implicitní přístup.
    invoices UNIQUE(owner_id,number): koncept number=NULL, vydané číslo neměnné.
    invoice_payments UNIQUE(owner_id,idempotency_key): síťový retry nevytváří druhou platbu.
    recurring_occurrences UNIQUE(service_id,period_start): období nelze vyúčtovat dvakrát.

Historické finanční FK jsou RESTRICT, žádné kaskádové mazání vydaných dokladů. Samostatné kalendářové události mají cancelled místo DELETE kvůli ICS tombstone. Tokeny pouze SHA-256, PDF klíč neveřejný.


## Migrace 009–011

009: task_reminders (task/owner FK, schedule/status/generation/version), task_reminder_jobs (job/reminder FK). 010: notification_preferences s PK(user_id,event_type), version. 011: notification_events s PK(user_id,event_key), dedupe i pro vypnuté kanály. Všech jedenáct migrací na určené MariaDB; testovací CRUD zůstává izolovaný. Historii event receipts nyní nemažeme, aby cleanup neobnovil staré overdue zprávy; dlouhodobá archivace/retence zbývá.

## Migrace 012

client_users.onboarding_status (výchozí active pro již existující účty), client_invitations s token_hash UNIQUE, owner/client/user FK, snapshot email, delivery, expires/used/revoked/created a nullable job_id ON DELETE SET NULL. Historie přežívá queue cleanup. Pending účet je inactive. Migrace restartovatelná a nasazená; starší checksumy beze změny. Aktuální slovník DATABASE_IMPLEMENTED.md regenerován.

## Migrace 013 a peněžní audit

billing_items (celé quantity_milli/price/discount/VAT/base/tax/total, owner/project/task/current_invoice FK), billing_item_allocations (source snapshot/history) a project_costs (BIGINT amount_minor). Všechny peníze v celých nejmenších měnových jednotkách; finální audit informace_schema ověřil 15 BIGINT a žádné decimal/float. Migrace 013 nasazena a slovník regenerován, bez testovacích doménových zápisů.

## Migrace 014

operational_alerts s UNIQUE(owner_id,alert_key), active/generation a opened/observed/resolved timestamps. Owner preference dohledového opt-in v application_settings. Migrace nasazena bez testovacích doménových zápisů. Peněžní audit zůstává 15 BIGINT sloupců, žádná decimal/float pole. Slovník regenerován.

## Migrace 015

Podpůrné indexy tasks(owner_id,status,due_at), comments(project_id,created_at), projects(owner_id,type,status,due_date). Bez nových doménových sloupců a bez přepočtu peněz. Nasazena na určené MariaDB; testy zůstávají izolované.

## Migrace 016–019

016 přidává entity/context do auditu; 017 immutable invoice_corrections (samostatná záporná total_minor BIGINT a archiv/snapshot); 018 hash-only API tokeny s expiry/revoke/session_version; 019 project summary/icon a client vat_payer plus indexy historie podle entity. Finální schema i izolovaná MariaDB mají001–019; další migrace020. Aktuální datový slovník je generovaný z nově migrované DB. Peněžních BIGINT je16, žádné desetinné peněžní sloupce.
