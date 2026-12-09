# API v1 — skutečný rozsah 0.9

Webové API používá stejnou PHP session jako HTML. POST/PATCH/DELETE vyžaduje X-CSRF-Token z meta tagu; JSON Content-Type application/json, request max 256 KiB. HTML login/logout má _csrf. Origin musí odpovídat base_url, pokud je přítomen. Mobilní bearer tokens jsou zatím návrh.

Úspěch {data}, seznam {data,meta:{page,per_page,total,pages}}. Chyba {error:{code,message,fields},request_id}. Všechny backoffice API routy vyžadují session a role=owner. Client dostane 403, cizí owner entity 404. No-store odpovědi. Neznámá routa 404, nesprávná metoda 405, nevalidní vstup 422, CSRF 419, stale version/duplicate convert 409, rate limit 429, DB nedostupnost 503.

## Kolekce

tasks, notes, projects, study-periods, subjects, clients:

- GET /api/v1/{collection}: q, status, page (od 1), per_page (1–100).
- GET /api/v1/{collection}/{id}: data a related (checklist, projektové úkoly/poznámky/backlog/progress; poznámka má bezpečně renderovaný Markdown).
- POST /api/v1/{collection}: vytvoření, 201.
- PATCH /api/v1/{collection}/{id}: částečná změna, povinné version posledního čtení, 200.

DELETE hlavních entit není vystaven; archivace přes status=archived tam, kde to stavový model dovoluje. Úkoly používají done/cancelled, bez samostatné archivace.

Filtry tasks: project_id, subject_id, priority, when=today/tomorrow/week/upcoming/overdue/none a tag_id. Projects: type, subject_id, client_id a tag_id. Notes: category_id/project_id/subject_id/tag_id. Subjects: period_id. Ostatní vlastní řazení dosud není dostupné. Day boundaries pro UTC termíny odpovídají Europe/Prague včetně DST.

Základní data: title, description, status; whitelist a UI metadata vrací GET /api/v1/bootstrap (schema, lookups, user, unread, strings). projects.type=personal/school/order; school vyžaduje subject_id, order client_id. Tasks priority 0–4, due_date=YYYY-MM-DD nebo due_local=YYYY-MM-DDTHH:mm (Praha) nebo due_at=UTC YYYY-MM-DD HH:mm:ss, nikdy DATE a instant současně. Tags jsou text se jmény oddělenými čárkou (max 20, každé 60 znaků). Server ignoruje pokusy přepsat owner_id/id/created_at/completed_at.

## Vnořené operace

| Metoda / cesta | Vstup a výsledek |
|---|---|
| POST /api/v1/tasks/{id}/checklist | title, position; vrací aktuální checklist |
| PATCH /api/v1/tasks/{id}/checklist/{item} | title/completed/position |
| DELETE /api/v1/tasks/{id}/checklist/{item} | Odstranění pouze z vlastního úkolu |
| POST /api/v1/projects/{id}/backlog | title, description, position, priority, status |
| PATCH /api/v1/projects/{id}/backlog/{item} | Stejná pole + povinné version; converted nelze editovat |
| POST /api/v1/notes/{id}/convert | Pole nového úkolu, předvyplněný zdroj; 201, duplikát 409 |
| POST /api/v1/backlog/{id}/convert | Pole úkolu, společná transakce a source lock |
| GET /api/v1/search?q=... | Vlastní úkoly/poznámky/projekty/předměty/klienti, max 6 na typ |
| GET /api/v1/dashboard | Agregované reálné osobní údaje |

## Nastavení, kategorie a fronta

- GET /api/v1/settings, PATCH /settings/profile (full_name/email), PATCH /settings/theme (light/dark/system), POST /settings/password (current_password/password). Změna hesla invaliduje sessions a vrátí redirect=/login.
- GET/POST /api/v1/note-categories a /api/v1/tags, PATCH/DELETE odpovídající /{id}. Systémová kategorie chráněna, použitou kategorii nelze smazat. Tag delete odstraní tag a jeho vazby.
- GET /api/v1/queue: max 100 bez payloadu. POST /api/v1/queue/{id}/control action=retry/cancel. POST /api/v1/notifications/test channel=email/push: enqueue, při vypnutém transportu 422.
- GET /api/v1/inbox, PATCH /api/v1/inbox/{id} s is_read/status=open/resolved/archived. Zatím max 100 a bez hromadného endpointu.

## HTML autentizace

GET/POST /login, POST /logout, GET/POST /forgot-password (email) a /reset-password (token/password). Reset request vrací obecnou odpověď bez prozrazení existence účtu, IP limit 5 za 15 minut, link platí 30 minut. Neodesílá synchronně. Přímé API auth pro mobil ještě není implementováno.

## Známá omezení

Lookup bootstrap max 500 entit / typ, projektové detaily max 100 úkolů a poznámek bez UI stránkování. Globální hledání obsahuje také čísla a odběratele faktur, stále pouze v owner-only rozhraní. Preference notifikací a inbox mají endpointy 0.5 níže. Nevytvářet druhou business logiku pro HTML.

## Nové API 0.4

Všechny změny vyžadují session + CSRF. Owner-only kromě explicitně označených klientských/read-only endpointů. Prefix všech API cest je /api/v1.

| Rozhraní | Operace / význam |
|---|---|
| /clients/{id}/accounts | GET/POST účty obchodního klienta, přímé bezpečné heslo |
| /client-accounts/{id} | PATCH active=0/1, revokace sessions |
| /client-accounts/{id}/billing | PATCH enabled=0/1 přístup ke všem vlastním klientským fakturám |
| /projects/{id}/access, /grants | GET přehled; POST enabled, user_id, view_tasks/can_comment/request_task/view_finance/view_invoices |
| /projects/{id}/sharing, /sharing/{id}/control | POST nový link; POST action=rotate/revoke; token vrácen jen při vytvoření |
| /portal/projects, /portal/projects/{id} | GET klientské whitelist projekce a souhrny podle grantu |
| /portal/invoices, /portal/invoices/{id}, /portal/invoices/{id}/pdf | GET pouze klientské vlastní vydané faktury s oprávněním; žádné interní payment notes |
| /portal/password | POST vlastní current_password/password, revokace sessions a redirect |
| /projects/{id}/comments | GET scoped komentáře, POST body/task_id/visibility; client nemůže zvolit internal |
| /projects/{id}/comments/{item} | PATCH body/version; client pouze vlastní viditelné komentáře |
| /portal/projects/{id}/requests | POST klient title/body; nevytváří přímo úkol |
| /projects/{id}/requests, /client-requests/{id}/review | GET owner; POST approve/reject/convert + response a pole nového úkolu |
| /settings/billing | GET/PATCH supplier, bank, VAT, number_format, due_days/currency/note; žádné SMTP ani PDF directory |
| /invoices | GET q/state/client_id/project_id/page/per_page, POST koncept s items/supplier/customer/billing |
| /invoices/{id} | GET detail; PATCH pouze draft, celé položky a version |
| /invoices/{id}/issue, /pdf | POST version → uzavřený snapshot + číslo + PDF; GET privátní archiv |
| /invoices/{id}/payments | POST amount (decimal text), paid_on, method, note a idempotency_key |
| /invoices/{id}/payments/{item}/reverse | POST reason, záznam se nemaže |
| /invoices/{id}/void, /send | POST důvod; POST recipient/subject/message/idempotency_key → job s privátním PDF |
| /billing/overview | GET skutečné invoice/payment souhrny, oddělené měny, bez kompenzace cizích přeplatků |
| /projects/{id}/services, /services/{id} | GET/POST služby; GET detail/history a PATCH s version |
| /calendar | GET from/to/sources (čárkou oddělené kategorie), odvozené události |
| /calendar/events, /calendar/events/{id} | POST; GET/PATCH vlastní událost s version, all_day a datumy nebo starts_local/ends_local |
| /calendar/feeds, /calendar/feeds/{id}/control | GET/POST title/sources; POST rotate/revoke |

Anonymní GET /share?token=... je read-only DTO zakázky a veřejných úkolů. GET /calendar/feed/TOKEN.ics exportuje whitelist zdrojů vlastníka bez přihlášení. Oba raw tokeny jsou pouze jednorázově zobrazeny a v DB hashované. HTML portálu /portal a /portal/projects/{id}, /portal/invoices/{id} mají samostatný frontend a nepoužívají interní bootstrap.

## API 0.5 — owner-only, session a CSRF pro změny

| Cesta / metoda | Kontrakt |
|---|---|
| GET /tasks/{id}/reminders | data: připomínky vlastního úkolu; channels: technicky zapnuté email/push |
| POST /tasks/{id}/reminders | kind relative/absolute, offset_minutes 0–525600 nebo absolute_local YYYY-MM-DDTHH:mm (Praha), email_enabled/push_enabled/enabled 0/1 |
| PATCH /tasks/{id}/reminders/{reminder} | Stejný celý formulář + version; explicitně znovu naplánuje generation |
| DELETE /tasks/{id}/reminders/{reminder} | JSON version; vypne, zneplatní generation a neodeslané jobs, historii nemaže |
| GET /settings/notifications | data: event_type/label/inbox/email/push/version/inbox_required; channels: technická dostupnost |
| PATCH /settings/notifications | event_type, inbox/email/push JSON boolean nebo 0/1, version (0 při prvním uložení); neznámý typ 422, stale 409 |
| GET /inbox | q max150, status open/resolved/archived, read 0/1, page, per_page 1–100; data + meta(total,page,per_page,unread) |
| POST /inbox/bulk | ids seznam 1–100 ID, action read/unread/resolve/reopen/archive; celá dávka autorizována atomicky |

Připomínky/overdue se nikdy nespouštějí přes HTTP. Příkazy a chování při výpadku viz CRON a REMINDERS.

## API 0.6 — pozvánky a editace komentářů

| Cesta / metoda | Kontrakt |
|---|---|
| GET /clients/{id}/invitations | Owner-only historie bez tokenu/hash/payloadu, job_status/last_error a email_enabled |
| POST /clients/{id}/invitations | Owner + CSRF: full_name, username, email, delivery link/email; vytvoří inactive pending účet a pozvánku. Email disabled → 422 bez změn. Link vrátí url jednou. |
| POST /invitations/{id}/control | Owner + CSRF: action revoke/resend, pro resend delivery. Resend cooldown 60 s → 429, přijatá pozvánka → 409, cizí ID → 404. |
| GET /projects/{id}/comments | Navíc can_edit odvozené z capability/author, stále scoped viditelností. |
| PATCH /projects/{id}/comments/{item} | Existující body/version backend nyní používá i klientský editační dialog. |

HTML GET/POST /accept-invitation?token=... je anonymní formulář s CSRF; token se spotřebuje až při úspěšném POST a následuje 303 /invitation-accepted. Žádné auto-login, žádné implicitní granty. Podrobná pravidla a limity: INVITATIONS.md.

## API 0.7 — peníze a finance zakázek

Všechny cesty owner-only; změny vyžadují CSRF. API prefix /api/v1.

| Cesta / metoda | Kontrakt |
|---|---|
| GET /projects/{id}/finance | items/costs/summary/meta; billing_page/cost_page, po 50 řádcích; souhrny nad všemi záznamy, oddělené měny |
| POST /projects/{id}/billing-items | title, description (interní), quantity text 3 místa, unit, unit_price text 2 místa, discount_percent, vat_percent, currency, state planned/ready/cancelled, task_id |
| PATCH /projects/{id}/billing-items/{item} | Celý formulář + version; rezervovaný zdroj 409 |
| POST /projects/{id}/costs | title, description, amount text, currency, state planned/incurred/cancelled, incurred_on |
| PATCH /projects/{id}/costs/{item} | Celý formulář + version |
| POST /projects/{id}/invoice-items | items:[{id,version}], volitelné issue_date/due_date; atomicky jeden koncept a rezervace; smíšená měna 422, stale/already assigned 409 |

Invoice detail má source_items s historickým názvem, billing_item_id, released_at. PATCH takového draftu připustí hlavičku, ale odmítne změnu řádků/měny/projektu. Existující invoice void uvolní rezervace pouze za platných původních pravidel. Neměnné vydané PDF zůstává beze změny.

Všechna *_minor jsou celé jednotky (CZK haléře), běžně JSON integer nebo celočíselný text PDO; nad JS safe integer 2^53−1 vždy přesný celočíselný text. Klient má používat BigInt, nikoli parseFloat. Input unit_price/amount zůstává desetinný text koruny pro formuláře a backend jej přesně škáluje; uložená data nemají desetinnou čárku. Podrobnosti MONEY.md.

## API 0.8 — provozní dohled

- GET /system/operations: owner-only preferences/checked_at/cron/queue/alerts, pouze bezpečné metriky bez payloadu. Read-only.
- PATCH /settings/operations: owner + CSRF, enabled 0/1 a version (výchozí 0), uloží aktivaci nebo uzavře incidenty při vypnutí. Stale 409.
- Generování incidentů pouze CLI system:monitor; žádný HTTP cron endpoint. Kanál system_alert v existujících event preferencích, inbox povinný. Podrobnosti OPERATIONS.md.

## API 0.9 — rozšířený dashboard

- GET /dashboard (owner): původní pole + overdue_tasks, important_tasks, in_progress_tasks, project_groups, school_deadlines, client_comments, unpaid_invoices, overdue_invoices, recurring, today; stats navíc unread/in_progress. Bounded projekce a datové konvence viz DASHBOARD.md. Čtení nemá vedlejší zápisy.
- GET /invoices: balance=unpaid/overdue, skutečný kladný zůstatek issued po nestornovaných platbách; neznámá volba 422. Lze kombinovat s dosavadními filtry.
- GET /tasks: priority=high znamená otevřené priority 3 a 4; zbytek dosavadních filtrů zůstává.
- Owner komunikace má kotvy #comment-ID pro bezpečné dashboard odkazy. ICS/kalendář recurring výhled nyní respektuje pauzy přes společný read-only forecast.


## Bezpečný profil

PATCH /api/v1/settings/profile: full_name, email, username; current_password povinné při změně email/username. Owner + CSRF. Username lowercase ASCII 3–80, [a-z0-9][a-z0-9._-]*. 422 validace/heslo, 409 kolize. Odpověď saved, reauthenticate; při změně identity též redirect=/login a zneplatnění všech sessions/resetů. Jazyk/zóna zatím pevné cs/Europe/Prague.

## Výchozí připomínky

GET/PATCH /api/v1/settings/reminder-defaults (owner/CSRF pro PATCH): enabled, offsets (list 1–5 různých celých minut 0–525600), email_enabled, push_enabled, version. Default enabled=0, offsets=[60], externí kanály=0, version=0. Konflikt version 409, validace 422. POST tasks podporuje apply_default_reminders=0 pro vynechání; výchozí 1. Předvolby se kopírují jen do nového úkolu v jeho transakci.

## Upcoming oznámení

GET/PATCH settings/notifications podporuje také project_upcoming (projekt do 3 dnů) a service_upcoming (nejbližší období do 7 dnů). Default inbox=true/email=false/push=false, stejné owner/CSRF/version kontrakty. Generování pouze CLI; neexistuje HTTP trigger. Odkaz inboxu vede na vlastní projekt/zakázku.

## Klientské preference oznámení

GET /api/v1/portal/notifications vrací data.preferences (event_type, label, inbox, email, push=false, version) a data.email_available. PATCH stejné cesty: event_type client_comment/client_request, inbox/email boolean nebo 0/1, version; volitelné push pouze false/0. Aktivní klient/firma/vlastník, CSRF, data pouze aktuálního účtu bez cílového user_id. Owner 403, neznámý typ/kanál 422, stale version 409. Default inbox/email true. Reset/pozvánka/ruční invoice send mají vlastní pravidla.

## Pracovní seznamy 0.13

GET tasks/notes/projects/study-periods/subjects/clients: sort=default|title|created_at|updated_at, tasks/projects navíc due|priority; direction=asc|desc (pouze pro explicitní sort). Page kladné celé do 1000000, clamp na poslední stránku; per_page kladné celé, cap 100, default 30. Meta přidává sort/direction. Neplatné řazení/číslo 422. Notes pinned/processed=0|1; tasks/projects due_from/due_to ISO datum, včetně obou dnů v Praze, from<=to. Projects data přidává progress={total,done,percent}, všechny nezrušené úkoly vlastníka; detail related.tasks_meta/notes_meta obsahují skutečné počty vedle bounded 100 výsledků.

## Lokální dokončování 0.14

GET /api/v1/lookups/{projects|tasks|notes|subjects|study_periods|clients|tags|note_categories}: owner, q max150 escapované LIKE, page, optional ids=1,2 do100. DTO id/title, meta total/page/pages/per_page (50; ids100). Context project_id tasks/notes; subject_id tasks/projects/notes; period_id subjects; client_id projects; type projects. GET projects/{id}/backlog: q/status/page/per_page<=100 default50; GET projects/{id}/backlog/{item}: owner item. Project detail podporuje backlog_page a backlog_meta. GET queue nově safe filters status/channel/type/page/per_page(default25 max100), meta; GET queue/{id}/attempts po50 s page a metadata, bez citlivého payloadu.

## Audit, tokeny a opravné doklady 0.14

- GET /api/v1/history: owner, source=activity|audit, q, entity, from/to (Prague datum), page; data/meta po50. Audit vrací pouze bezpečný whitelist kontextu.
- GET /api/v1/settings/tokens: owner, all=0|1, page; po50 metadata bez hashe/hodnoty. POST: name(max80), days(1–90/default30), current_password; vrátí token pouze jednou. DELETE /settings/tokens/{id}: okamžité zneplatnění vlastního tokenu.
- Authorization: Bearer jex_… platí pouze na /api/v1/, v produkci HTTPS; neplatná Bearer hlavička se nepřepne na cookie účet. Platný bearer nevyžaduje CSRF; session/cookie zápisy nadále ano. Rotace session_version a expirace zneplatní token.
- POST /api/v1/invoices/{id}/correction: owner, reason, reason_date, optional issue_date, idempotency_key(16–64). Úplná oprava issued faktury bez nezrušených plateb. GET stejné cesty /pdf a POST /send pro autorizovaný archiv/frontu. Invoice detail přidává correction metadata. Klient GET /api/v1/portal/invoices/{id}/correction/pdf sdílí stejné aktuální oprávnění jako původní faktura.
- GET /api/v1/portal/inbox: data={items,next_cursor,has_more}, cursor; po50, aktuální přístup se kontroluje při každém čtení. Již nepoužívat starý kontrakt data=array.
- Task due_occurrence, calendar starts_occurrence/ends_occurrence a reminder absolute_occurrence: earlier|later pro dvojznačný podzimní lokální čas. Jarní mezera 422, do DB se uloží jednoznačné UTC.
- Akční rate limit vrací 429 a Retry-After; další podrobnosti v RateLimiter a testech. Read-only CLI diagnostika push nemá veřejný HTTP trigger.

## Dokončení seznamů 0.15

- GET portal/projects a portal/invoices nyní vrací data pole + meta, page/per_page(1–100, default50), clamp na poslední stránku. Projekty mají q; faktury project_id. Základní seznam faktur už nemá skrytý cap200.
- GET portal/projects/{id}: tasks/notes/comments/requests/invoices/services mají samostatná *_meta; stránky tasks_page/notes_page/comments_page/requests_page/invoices_page/services_page. Postup agreguje všechny zveřejněné nezrušené úkoly. Finance/viditelnost/granty se znovu kontrolují na každé stránce. Anonymní share podporuje tasks_page a drží token v URL, bez dalších klientských dat.
- GET portal/projects/{id}/tasks: klientský scoped DTO id/title, q/page/per_page; pouze veřejné úkoly a view_tasks. Nepoužívá owner lookup.
- GET projects/{id}/comments a requests mají data/meta po50. Comments focus={id} najde stránku aktuálně dostupného komentáře pro odkazy z dashboardu. GET clients/{id}/invitations rovněž data/meta, email_enabled zůstává samostatné pole.
- GET projects/{id}/services: data/meta, page. GET services/{id}: occurrences a occurrences_meta, occurrences_page. Žádné tiché omezení historie na prvních100.
- GET clients/{id}/overview: owner, finance odděleně podle měny, orders počty podle stavu a services data/meta; services_page. Koncepty/zrušené faktury ani stornované platby se nevydávají za uhrazený výnos.
- GET history přidává entity_id. Detail každé pracovní entity odkazuje na filtrovanou celou historii.
- GET invoices: sort=created|number|issue_date|due_date|total_minor, direction=asc|desc, stabilní ID tie-break, validace stránky a clamp. Dosavadní filtry zachovány.
- Projekty přijímají summary(max500) a icon z whitelistu projects/orders/school/tasks/notes/calendar/settings. Klienti vat_payer=0|1; DIČ samotné nezapíná plátcovství. Migrace019.

## Načtení klienta z ARES

POST /api/v1/clients/ares, owner session/bearer (session vyžaduje CSRF), JSON {"company_id":"6947"}. Server doplní úvodní nuly na8 číslic a ověří kontrolní číslici. Limit20 požadavků za minutu a ownera. Vrací data: company_id/title/vat_id/street/city/postal_code/country; nejde o uložení klienta. Chybějící údaje jsou prázdné, stav vat_payer ani kontakty se neodvozují. Uložení zůstává standardní POST/PATCH klienta s kontrolou verze.

422 neplatné IČO,404 subjekt nenalezen,429 rate limit,502 neplatná/nesouhlasná odpověď,503 výpadek/timeout upstreamu. Přístup klienta403, anonymní401, chybná session CSRF419. URL upstreamu je pevná HTTPS, bez redirectů a bez uživatelsky zadaných adres. Uživateli se nevypisují raw síťové chyby ani upstream tělo.

Zdroj: [oficiální katalog veřejných služeb ARES, Ministerstvo financí](https://www.mfcr.cz/assets/attachments/2024-02-16_ARES-Technical-documentation-Catalog-of-public-services.pdf). API nevyžaduje nový klíč v privátní konfiguraci. Do ARES odchází pouze vyhledávané IČO. Interní automatizované testy mají syntetický HttpClient fixture; skutečné údaje subjektů se do testovací databáze nekopírují.
