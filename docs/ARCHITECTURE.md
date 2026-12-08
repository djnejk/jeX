# Architektura

Modulární monolit PHP 8.3+, Composer PSR-4, vlastní front controller a router. HTTP vrstva pouze převádí požadavky a odpovědi; služby sdílejí HTML a /api/v1. PDO repository drží parametrizované dotazy. Žádné uživatelské uploady.

Adresáře: public/ (jediný document root), src/Core, src/Auth, src/Workspace, src/Notifications, templates/, resources/lang/, database/migrations/, bin/, tests/, storage/ (neveřejné).

Produkce MySQL/MariaDB InnoDB utf8mb4, UTC instants a DATE pro celodenní termíny. Lokální SQLite smí sloužit izolovaným testům a lokálnímu vývoji, nenahrazuje integrační test MySQL. Změny domén a vznik notifikací v jedné transakci.

Jeden projects model s type personal/school/order, FK subject_id a client_id. Jeden tasks model, jeden notes model. Kontexty vyjádřit nullable FK s validací konzistence. Soukromá data jsou implicitně interní.

Queue má unikátní dedupe_key, atomickou rezervaci, lease, retry a historii pokusů. Transporty nikdy nevolá webový controller. Finance používají celé minor units v BIGINT, nikoli DECIMAL koruny nebo float. Vystavení faktury uzamkne řadu, uloží snapshot; PDF vzniká ze snapshotu.

Všechny moduly se implementují postupně; konkrétní stav uvádí PROGRESS.md, nikoliv tento cílový návrh.

## Aktuální implementace

Core/Application sestavuje služby explicitní constructor DI a registruje routy. WorkspaceRepository je interní whitelist tabulek, WorkspaceService provádí validaci/owner politiku/transakce/optimistic version. TaxonomyService udržuje skutečné FK vazby tagů. AuthService odděluje login/session/password logiku, PasswordResetService používá QueueService. Frontend app.js načítá JSON do PHP layoutu; bez build kroku. Metadata formulářů poskytuje Schema.

Aktuální datový slovník viz DATABASE_IMPLEMENTED.md, aktuální API viz API.md, skutečný rozsah PROGRESS.md. Služby financí, portálu a kalendáře jsou nyní implementované podle rozšíření 0.4 níže.

## Implementované moduly 0.4

src/Portal odděluje business policy a DTO od PortalRoutes a samostatného portal.js. Billing zahrnuje Decimal, InvoiceService, InvoicePdf, Recurrence, RecurringService a BillingRoutes. CalendarService sdílí existující entity a sestavuje ICS přes sabre/vobject. Core skládá route traity a explicitně injectuje DB/config/root. Žádné ORM ani druhý backend pro mobil. Nové business služby využívají stávající ownership, transakce a queue.

Vystavený doklad a PDF jsou historický snapshot; FS není transakční DB. Při běžném rollbacku vystavení se nový soubor uklidí. Tvrdý pád nebo rollback nadřazené složené operace může zanechat neodkazovaný privátní soubor; nevede k veřejnému přístupu a orphan cleanup zbývá.


## Moduly 0.5

ReminderService navazuje na transakční task write a synchronizuje generation; ReminderRoutes drží HTTP mimo business službu. EventNotifications sdílí dedupe receipt/inbox/outbox pro komunikaci, recurrence a overdue. NotificationPreferences rozhoduje kanály. Worker znovu autorizuje příjemce a relevanci. InboxService přidává filtrovanou paginaci a atomické bulk akce. CLI procesory pouze enqueue; nevolají síťový transport.

## Moduly 0.6

InvitationService koordinuje PortalService/QueueService přes vnořené transakce, drží pending onboarding, token lifecycle a transport guard. HTTP zůstává PortalRoutes, samostatná invitation.php má CSRF a PRG. invitations.js obsluhuje správu, portal.js klientský comment dialog s can_edit/version. SMTP adapter má PHPMailer factory a WirePusher používá HttpClient boundary; výchozí CurlHttpClient ověřuje TLS a nesleduje redirects.

## Moduly 0.7

InvoiceLine sdílí fixní výpočet ceny/slevy/DPH pro faktury a ProjectFinanceService. Poslední spravuje položky, rezervace/snapshoty, náklady a souhrny; HTTP v ProjectFinanceRoutes, UI project-finance.js. InvoiceService vynucuje zachování zdrojových řádků a uvolnění při void. Decimal::jsonMoney chrání wire precision částek nad JS safe integer. money audit je samostatný read-only CLI nástroj.

## Moduly 0.8

OperationsService čte globální command execution stav a owner-scoped queue metriky. CLI system:monitor zapisuje operational_alerts a transakční EventNotifications; UI operations.js v Nastavení/dashboardu pouze čte a mění opt-in s version. Implementation assessment je repo-only dokument, ne produktová logika.

## Moduly 0.9

DashboardService odděluje read business logiku od Application a poskytuje omezené přehledy; dashboard.js doplňuje UI přes stejné editory. Invoice balance a task high filtry fungují také v běžných seznamech. RecurringForecast je společná čistá read projekce pro dashboard/CalendarService, Recurrence poskytuje indexOnOrAfter.

## Současný stav 0.15

Peníze výhradně integer minor units v BIGINT, nikdy DECIMAL koruny. Rozdělené route traity a explicitní constructor DI zůstávají lehkou modulární architekturou. Pagination sdílí bounded count/clamp dotazy; SQL fragmenty smějí pocházet pouze ze služby, nikdy přímo ze vstupu. ClientOverview je owner-scoped read projekce. Audit/history a pět rotovaných log kanálů mají oddělené účely. Backup/FileMaintenance řeší archivy a orphan soubory; starší otevřené poznámky výše jsou historické. Budoucí MFA/PWA/Google adapter jsou navrženy ve FUTURE_EXTENSIONS.md bez nefunkčních přepínačů.
