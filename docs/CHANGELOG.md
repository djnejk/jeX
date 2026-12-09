# Změny

## Po vydání 1.0.0

- Klientský formulář: tlačítko Načíst z ARES podle IČO pro nový i existující záznam. Doplnění názvu/sídla/DIČ, checksum, ochrana před zastaralou odpovědí a bezpečné chyby. Owner-only serverový proxy s CSRF/rate limit a ověřeným TLS. Bez databázové migrace; při deployi znovu vytvořit Composer autoload.

## 1.0.0 — 9. 12. 2026

První veřejné vydání jeX by DjDevs.eu. Dokončený lokální funkční rozsah včetně přesných haléřů, FX, částečných oprav a vratek. Veřejná konfigurace, seeder, dokumentace a testy používají neutrální identity; soukromé soubory a artefakty jsou ignorované. Konfigurovatelný owner se zachováním existujícího účtu. Nové ověření soukromých hodnot přímo v Git indexu a ochrana bytů migrací před změnou řádkování. Nasazení a živá provozní akceptace následují samostatně.

## 0.16.0-dev — 9. 12. 2026

Cizoměnové české DPH s platným přesným kurzem, vícenásobné částečné opravy a evidence skutečných vratek. Efektivní zůstatky owner/portál/zakázky/kalendář/overdue, samostatné archivní PDF a konkrétní přílohy fronty. Migrace020 zachovává historické archivy. Finální lokální akceptace: LOCAL_ACCEPTANCE.md; nasazení následuje podle domluvy.

## 2026-12-07

- Analýza vstupního zadání, identifikátory a plán modulárního PHP/MySQL systému.
- Před implementací vytvořena architektonická, bezpečnostní, databázová a provozní dokumentace.


## 2026-12-08 — 0.2.0-dev

- Tři nové migrace přímo na uživatelem určené MariaDB; bezpečný idempotentní seeder.
- Funkční auth, společné owner-only moduly, škola, klientský adresář, dashboard, vyhledávání a responzivní light/dark UI.
- Šifrovaná notifikační fronta, CLI worker/recovery/cleanup a obnovování hesla.
- Kategorie, tagy, bezpečný Markdown, optimistic version a transakční konverze.
- 27 PHP a 5 browser E2E testů, dependency audit a průběžná matice požadavků.
- Zbývající funkce explicitně uvedeny v PROGRESS; finanční ani portálový modul není předstírán.

## 2026-12-08 — přejmenování

- Název aplikace, titulky, patička a notifikační texty změněny na jeX by DjDevs.eu; aktualizována i privátní konfigurace.

## 2026-12-08 — 0.4.0-dev

- Portál, klientské účty/granty, izolované DTO, anonymní sdílení, komentáře a schvalování požadavků.
- Fakturační nastavení, přesné částky, číslování/snapshot/PDF, payments/idempotence/storna, finanční projekce a privátní klientské PDF.
- Kotvené opakované služby, pauzy a catch-up fakturace pouze CLI.
- Kalendář se skutečnými zdroji, vlastní události, čtyři pohledy, scoped ICS a redakce log tokenů.
- Savepoint transakce, raw-password validace s bezpečnou délkou, dostupné formulářové labely bez duplicitních ID.
- 52 PHP testů a 8 browser scénářů, osm migrací na určené MariaDB; zbývající práce otevřená v PROGRESS.


## 2026-12-08 — 0.5.0-dev

- Úkolové relative/absolute připomínky, generation, synchronizace termínu/stavu a CLI reminders:process.
- Owner per-event kanály, transakční notification_events receipts a kontrola preference/relevance před transportem.
- tasks:check-overdue a invoices:check-overdue, jednou na termín a pouze relevantní neuhrazený doklad.
- Opětovná kontrola klientského grantu a skrytých úkolů před odesláním.
- Inbox filtry/hledání/stránkování/bulk/deep links a mobilní úpravy.
- Oprava validačního textu čísel a zachování nuly ve sdíleném formuláři.
- 73 PHP testů / 426 assertions, 10 E2E; migrace 009–011 přímo na určené DB, žádná skutečná zpráva odeslána.

## 2026-12-08 — 0.6.0-dev

- Klientské pozvánky link/email, inactive pending účet, 72h one-use token, vlastní heslo/CSRF/PRG, revoke/resend/cooldown a worker guard.
- Klientská editace vlastních komentářů s can_edit/version/scope, bez opakovaných oznámení, Prague timestamps.
- PHPMailer MIME a WirePusher HTTP boundary testy bez skutečné sítě.
- E2E rate-limit isolation ve vlastní SQLite fixture.
- 93 PHP testů / 571 assertions, 11 browser E2E; migrace 012 na určené MariaDB, žádná skutečná zpráva odeslána.

## 2026-12-08 — 0.7.0-dev

- Potvrzeno 15 peněžních BIGINT sloupců přímo na finální MariaDB, CZK haléře.
- Opraven dvojí rounding u zlomku množství/slevy, přesný integer výpočet bez přetečení, ochrana velkých JSON částek.
- Cenové položky, atomický společný koncept, rezervace/history, hlavičkové úpravy a uvolnění při void.
- Interní náklady, oddělené finanční kategorie/měny a stránkování.
- 106 PHP testů / 653 assertions, 12 E2E, migrace 013; žádné business testy nad finálními daty.

## 2026-12-08 — 0.8.0-dev

- Owner cron/queue monitoring, startup grace, incident generation/dedupe/resolve, system:monitor CLI a safe worker guard.
- Dashboard/Nastavení s provozním stavem a opt-in, mobilní table scroll.
- Manuální normalizovaná matice 180 funkčních kontrol: přibližně 80 % rozsahu, dohledatelné důkazy a mezery.
- 112 PHP testů / 686 assertions, 13 browser scénářů, migrace 014. Scheduler/reálné doručení a MySQL souběh neověřené.

## 2026-12-08 — logo jeX

- Originální bitmapové logo přes vestavěný imagegen, webové/retina PNG a favicon ICO/PNG/Apple Touch.
- Nahrazen textový placeholder značky na browser stránkách; společné brand/head partials a přístupná byline.
- Izolovaný browser smoke, kontrola obrázků/favicons a vizuální desktop/mobile review. Žádné finanční ani DB změny.

## 2026-12-08 — 0.9.0-dev

- Dashboard: škola/komunikace/faktury/recurring, všechny rychlé akce, funkční list filtry a comment kotvy.
- Sdílená recurring projekce opravuje pauzy v kalendáři/ICS; čisté čtení bez doménových zápisů.
- Prague časové zobrazení i pro prohlížeč v New Yorku, mobilní layout panely/karty.
- 118 PHP testů / 721 assertions, 14 E2E a migrace 015 (indexy). Funkční matice 146/180 bodů = 81,1 %, orientačně stále 80 %.

## 2026-12-08 — rozšíření profilu po 0.9

- Editovatelné username a bezpečnější změna emailu s ověřením hesla a revokací sessions/reset tokenů. Login kolize přes oba identifikátory, rename-safe owner seed, funkční formulář a izolované testy. Osobní jazyk/zóna zůstávají otevřené.

## 2026-12-08 — 0.10.0-dev

- Výchozí připomínky nových úkolů: owner/verze, až pět předstihů, kanály, transakční kopie, per-task opt-out a čekání bez termínu.
- Čeština a Praha jsou konečné nastavení podle pokynu uživatele; přepínání vyřazeno z plánu.

## 2026-12-08 — 0.11.0-dev

- Upozornění vlastníka na projekt do 3 dnů a období služby do 7 dnů, nastavení kanálů, jednorázový receipt a revalidace fronty. Pauzy/end/cursor respektuje sdílený forecast, žádná změna fakturace. Nové CLI kontroly s lock/log a monitor tolerancí; scheduler neinstalován.

## 2026-12-08 — 0.12.0-dev

- Klientské preference inbox/email pro zprávy a odpovědi na požadavky, vlastní aktivní účet, version a revalidace fronty. Bez migrace, klientského push nebo skutečného odesílání.

## 2026-12-08 — 0.13.0-dev

- Řazení a velikost stránky pracovních seznamů, clamp stránky, note pinned/processed a Prague termínové rozsahy.
- Skutečný postup v přehledu projektů a total/odkazy na kompletní task/note seznamy z detailu. Velké lookupy zůstávají otevřené.

## 2026-12-08 — 0.14.0-dev (průběžně)

- Serverové lookupy bez omezení prvních500 a zachování existujících vazeb.
- Aplikační dialogy, backlog stránkování, queue admin a oddělené rotované file logy.
- Uživatel odložil serverové nasazení; nyní se dokončuje localhost.

## 2026-12-08 —0.15.0-dev, lokální předání

- Odstraněné skryté limity klientských faktur/komunikace/požadavků/pozvánek a historie služeb; scoped stránky, metadata, vyhledání veřejného úkolu a staršího komentáře.
- Klientský finanční/službový přehled, entity history a bezpečný audit nastavení; řazení a validace stránek faktur.
- Migrace019: summary/icon projektu a plátcovství klienta, indexy historie. Otevřené/overdue počty ze všech úkolů.
- Pražské výchozí datum i při jiné browser zóně, kalendářová date-only aritmetika, fair recurring dávky při100 selháních, cleanup unbuffered backup cursoru.
- Bezpečnostní E2E, velké portálové fixture, čistý no-dev install, ruční per-REQ review a aktuální předávací dokumentace. PHP154/1051, browser28/28, MariaDB13 OK. Produkční deployment/živé doručení odložené.
