# API v1

API je dostupné pod prefixem /api/v1 a používá JSON. PDF endpointy vracejí přímo dokument. Webové rozhraní používá stejné služby a oprávnění jako API.

## Autentizace a konvence

Podporované jsou webová session a owner bearer token v hlavičce Authorization: Bearer TOKEN. Session změny vyžadují X-CSRF-Token z meta tagu stránky; HTML formuláře používají _csrf. Pokud je přítomen Origin, musí odpovídat base_url. Bearer autentizace je určena pro API přes HTTPS.

Úspěšná odpověď má data, stránkovaný seznam navíc meta s page/per_page/total/pages. Chyba obsahuje error s code/message/fields a request_id. JSON požadavky mají Content-Type: application/json a limit 256 KiB.

| Stav | Význam |
|---|---|
| 401 | Chybějící nebo neplatné přihlášení |
| 403 | Nedostatečné oprávnění |
| 404 | Neexistující nebo nepřístupný záznam |
| 405 | Nepodporovaná HTTP metoda |
| 409 | Konflikt verze nebo stavu operace |
| 419 | Neplatný session CSRF token |
| 422 | Chyba validace |
| 429 | Překročení limitu požadavků |
| 503 | Nedostupná databáze nebo navazující služba |

Aktualizace záznamu zpravidla vyžaduje version z posledního čtení. Peněžní vstupy jsou desetinný text, například amount="123.45"; *_minor ve výsledku znamená celé nejmenší měnové jednotky. Hodnoty přesahující bezpečný JavaScript integer mohou být vrácené jako celočíselný text. Finanční mutace vyžadují také idempotency_key tam, kde je uvedený.

Následující rozhraní je určené vlastníkovi, pokud není výslovně označeno jako portálové nebo veřejné.

## Pracovní záznamy

Kolekce: tasks, notes, projects, study-periods, subjects, clients.

| Metoda | Cesta | Účel |
|---|---|---|
| GET | /{collection} | Seznam s filtry a stránkováním |
| POST | /{collection} | Nový záznam |
| GET | /{collection}/{id} | Detail a související záznamy |
| PATCH | /{collection}/{id} | Změna s version |
| GET | /bootstrap | Schémata formulářů, základní lookupy a uživatelský kontext |
| GET | /lookups/{table} | Hledání referencí podle q, stránkování a konkrétních ID |
| GET | /search | Globální hledání podle q |
| GET | /dashboard | Souhrny a omezené projekce pro hlavní přehled |

Seznamy podporují q/status/page/per_page a whitelist řazení: default/title/created_at/updated_at, úkoly a projekty také due/priority. direction je asc nebo desc. Konkrétní kontextové filtry závisí na kolekci, například project_id, subject_id, client_id, period_id a tag_id. Poznámky podporují pinned/processed, úkoly a projekty due_from/due_to. Maximální per_page je 100.

Úkol může mít due_date (YYYY-MM-DD), due_local (pražský čas) nebo due_at (UTC), nikoli datum a časový okamžik současně. Při nejednoznačném podzimním čase slouží due_occurrence k výběru výskytu. Projekty mají typ personal/school/order, summary a icon z whitelistu. Hlavní entity se nemažou univerzálním DELETE; použijte příslušný stavový model.

| Metoda | Cesta | Účel |
|---|---|---|
| POST | /tasks/{id}/checklist | Přidání položky |
| PATCH, DELETE | /tasks/{id}/checklist/{item} | Změna nebo odstranění položky |
| POST | /projects/{id}/backlog | Nová položka backlogu |
| PATCH | /projects/{id}/backlog/{item} | Změna s version |
| POST | /backlog/{id}/convert | Převod na úkol |
| POST | /notes/{id}/convert | Převod poznámky na úkol |
| GET, POST | /note-categories, /tags | Kategorie a štítky |
| PATCH, DELETE | /note-categories/{id}, /tags/{id} | Změny kategorií a štítků |

## Klienti a ARES

POST /clients/ares přijímá {"company_id":"6947"}. Server doplní úvodní nuly, ověří kontrolní číslici a vrátí company_id/title/vat_id/street/city/postal_code/country. Žádného klienta neukládá. Chybějící údaje jsou prázdné; kontakty, typ ani vat_payer se neodvozují.

Limit je 20 požadavků za minutu a vlastníka. Neplatné IČO vrací 422, nenalezený subjekt 404, nesouhlasná nebo neplatná odpověď 502 a síťová nedostupnost 503. Vyhledávání používá pevné HTTPS rozhraní bez redirectů. Do registru odchází pouze hledané IČO, bez API klíče. [Oficiální dokumentace ARES](https://www.mfcr.cz/assets/attachments/2024-02-16_ARES-Technical-documentation-Catalog-of-public-services.pdf).

GET /clients/{id}/overview poskytuje souhrn zakázek, služeb a financí po měnách. Seznam služeb má samostatné services_page.

## Klientské přístupy a komunikace

| Metoda | Cesta | Účel |
|---|---|---|
| GET, POST | /clients/{id}/accounts | Klientské účty |
| PATCH | /client-accounts/{id} | Aktivace/deaktivace účtu |
| PATCH | /client-accounts/{id}/billing | enabled: přístup k fakturám klienta |
| GET, POST | /clients/{id}/invitations | Historie a vytvoření pozvánky |
| POST | /invitations/{id}/control | Revokace nebo nové vydání pozvánky |
| GET | /projects/{id}/access | Přehled přístupů |
| POST | /projects/{id}/grants | Oprávnění user_id/enabled/view_tasks/can_comment/request_task/view_finance/view_invoices |
| POST | /projects/{id}/sharing | Nový veřejný odkaz |
| POST | /sharing/{id}/control | action=rotate/revoke |
| GET, POST | /projects/{id}/comments | Komentáře podle role a viditelnosti |
| PATCH | /projects/{id}/comments/{item} | Editace s version, u klienta také autorství |
| GET | /projects/{id}/requests | Požadavky klienta |
| POST | /client-requests/{id}/review | Posouzení, odpověď nebo převod na úkol |

Pozvánky a komentáře mají stránkování. Komentáře podporují focus={id} pro nalezení stránky konkrétního přístupného komentáře. Token pozvánky nebo sdílení se vrací jen při příslušném vytvoření/obměně.

## Fakturace

| Metoda | Cesta | Účel |
|---|---|---|
| GET, PATCH | /settings/billing | Dodavatel, bankovní údaje, DPH, číslování a výchozí hodnoty |
| GET | /billing/overview | Finanční souhrny po měnách |
| GET, POST | /invoices | Seznam a nový koncept |
| GET, PATCH | /invoices/{id} | Detail nebo změna konceptu s version |
| POST | /invoices/{id}/issue | Vystavení, uzavření snapshotu a PDF |
| GET | /invoices/{id}/pdf | Původní archivní PDF |
| POST | /invoices/{id}/payments | Platba: amount/paid_on/method/note/idempotency_key |
| POST | /invoices/{id}/payments/{item}/reverse | Storno chybného zápisu s reason |
| POST | /invoices/{id}/correction | Úplná nebo částečná záporná oprava |
| GET | /invoices/{id}/corrections/{item}/pdf | Konkrétní opravný doklad |
| GET | /invoices/{id}/correction/pdf | Poslední opravný doklad |
| POST | /invoices/{id}/correction/send | Email enqueue s konkrétním correction_id |
| POST | /invoices/{id}/refunds | Evidence skutečné vratky |
| POST | /invoices/{id}/refunds/{item}/reverse | Storno chybně evidované vratky |
| POST | /invoices/{id}/void | Zrušení dokladu v povoleném režimu |
| POST | /invoices/{id}/send | Email enqueue původního PDF |

Seznam faktur podporuje q/state/client_id/project_id, balance=unpaid/overdue, stránkování a řazení created/number/issue_date/due_date/total_minor. Detail vrací původní a efektivní částky, platby, vratky a stránkované corrections/corrections_meta. corrections_page vybírá stránku oprav.

| Metoda | Cesta | Účel |
|---|---|---|
| GET | /projects/{id}/finance | Cenové položky, náklady a souhrny |
| POST | /projects/{id}/billing-items, /projects/{id}/costs | Nová položka nebo náklad |
| PATCH | /projects/{id}/billing-items/{item}, /projects/{id}/costs/{item} | Změna položky |
| POST | /projects/{id}/invoice-items | Převod vybraných položek do konceptu |
| GET, POST | /projects/{id}/services | Opakované služby |
| GET, PATCH | /services/{id} | Detail, historie a změna služby |

Historie služby má occurrences_meta a occurrences_page. Peněžní vstupy, kurz a pravidla opravných dokladů jsou popsané v [BILLING](BILLING.md).

## Kalendář, připomínky a oznámení

| Metoda | Cesta | Účel |
|---|---|---|
| GET | /calendar | Agregace podle from/to a sources |
| POST | /calendar/events | Nová samostatná událost |
| GET, PATCH | /calendar/events/{id} | Detail a změna události |
| GET, POST | /calendar/feeds | Správa ICS odběrů |
| POST | /calendar/feeds/{id}/control | Obměna nebo zrušení tokenu |
| GET, POST | /tasks/{id}/reminders | Připomínky úkolu |
| PATCH, DELETE | /tasks/{id}/reminders/{reminder} | Změna nebo zrušení s version |
| GET, PATCH | /settings/reminder-defaults | Výchozí připomínky nových úkolů |
| GET, PATCH | /settings/notifications | Preference kanálů podle typu události |
| GET | /inbox | Inbox s hledáním, filtry a stránkováním |
| PATCH | /inbox/{id} | is_read a status=open/resolved/archived |
| POST | /inbox/bulk | Hromadné změny inboxu |
| GET | /queue | Stránkovaná metadata fronty bez payloadu |
| POST | /queue/{id}/control | action=retry/cancel |
| POST | /notifications/test | Testovací enqueue pro channel=email/push |

Výchozí připomínky přijímají enabled, offsets (1–5 různých minut 0–525600), email_enabled, push_enabled a version. U nového úkolu lze jejich použití vypnout přes apply_default_reminders=0. Nastavení kanálu neinstaluje cron ani nepřepisuje SMTP přístupy.

## Profil, tokeny a provoz

| Metoda | Cesta | Účel |
|---|---|---|
| GET | /settings | Uživatelské a systémové nastavení |
| PATCH | /settings/profile | full_name/username/email; current_password při změně identity |
| POST | /settings/password | current_password/password |
| PATCH | /settings/theme | theme=light/dark/system |
| GET, POST | /settings/tokens | Metadata tokenů nebo vytvoření name/days/current_password |
| DELETE | /settings/tokens/{id} | Okamžitá revokace vlastního tokenu |
| GET | /history | source=activity/audit, entity/entity_id, q, from/to a page |
| GET | /system/operations | Stav cronů, fronty a incidentů |
| PATCH | /settings/operations | enabled a version pro provozní dohled |

API token má životnost 1–90 dnů (výchozí 30) a jeho hodnota se ukáže jednou. Změna přihlašovací identity nebo hesla zneplatňuje relace; odpověď může obsahovat redirect=/login. Username se normalizuje na malá písmena a má 3–80 ASCII znaků.

## Portálové a veřejné rozhraní

Klient používá /portal/projects, /portal/projects/{id}, /portal/projects/{id}/tasks, /portal/invoices, /portal/invoices/{id} a odpovídající /pdf či /corrections/{item}/pdf. Přístup vždy vychází z aktuálního účtu a grantů.

Projektové detaily mají samostatné stránky tasks_page/notes_page/comments_page/requests_page/invoices_page/services_page a příslušná *_meta. POST /portal/projects/{id}/requests vytváří klientský požadavek. GET /portal/inbox používá cursor a vrací items/next_cursor/has_more. GET/PATCH /portal/notifications spravuje vlastní inbox/email preference; POST /portal/password mění vlastní heslo.

Veřejné GET /share vyžaduje sdílecí token a poskytuje omezený přehled. ICS je mimo API na /calendar/feed/{token}.ics. Přihlášení, odhlášení, reset a přijetí pozvánky používají HTML formuláře s CSRF. Podrobná pravidla přístupu jsou v [SECURITY](SECURITY.md).
