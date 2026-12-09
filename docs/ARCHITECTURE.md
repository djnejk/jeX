# Architektura

jeX je modulární monolit v PHP s JSON API a rozhraním v HTML, CSS a JavaScriptu. Nevyžaduje frontendový build ani aplikační framework. Webové požadavky vstupují přes public/index.php, příkazy na pozadí přes bin/console.php.

## Struktura

| Adresář | Účel |
|---|---|
| public/ | Jediný veřejný adresář, vstupní PHP soubor a statické soubory |
| src/Core/ | HTTP, směrování, databáze, validace, audit a provozní služby |
| src/Auth/ | Přihlášení, profily, relace a API tokeny |
| src/Workspace/ | Projekty, úkoly, poznámky, klienti a ARES |
| src/Billing/ | Faktury, platby, opravy, vratky a opakované služby |
| src/Portal/ | Klientský portál, oprávnění, pozvánky a komunikace |
| src/Calendar/ | Kalendář a export ICS |
| src/Notifications/ | Připomínky, fronta a odchozí transporty |
| templates/, resources/ | HTML šablony a sdílené texty |
| database/migrations/ | Verzované změny databáze |
| storage/ | Neveřejné PDF, logy, zámky a pracovní soubory |
| tests/, tools/ | Testy a vývojové nástroje |

## HTTP a doménová logika

Application a route traity zpracovávají HTTP vstupy a odpovědi. Služby provádějí validaci, autorizaci a doménové operace; repository používají parametrizované PDO dotazy. Stejné služby využívá web i CLI. Stránkování omezuje velikost odpovědí a řazení používá whitelist sloupců.

Backoffice patří vlastníkovi účtu. Portál poskytuje samostatné datové projekce podle klienta, grantu a viditelnosti položek. Oprávnění se kontrolují před výběrem a stránkováním dat, ne až při vykreslování.

## Datové principy

Produkční databáze používá MySQL/MariaDB, InnoDB a utf8mb4. SQLite slouží pro testy a lokální vývoj. Projekty sdílejí jeden model s typem personal/school/order; úkoly a poznámky se propojují kontextovými cizími klíči.

- Časové okamžiky se ukládají v UTC, celodenní termíny jako DATE. Uživatelské časy se převádějí z Europe/Prague.
- Aktualizace používají version pro detekci souběžných změn. Finanční operace navíc využívají transakce, řádkové zámky a unikátní klíče.
- Peníze jsou celé minor units v BIGINT. Sazby a slevy jsou bazické body, množství tisíciny a kurz miliontiny. Podrobnosti jsou v [BILLING](BILLING.md).
- Vystavený doklad uzavírá snapshot údajů a vlastní PDF s kontrolním součtem. Následující změny adresáře, platby ani opravy archiv nepřepisují.

Přehled sloupců a vazeb je v [databázovém slovníku](DATABASE.md). Migrace se spouštějí výslovně přes CLI a chrání je databázový zámek a byte checksum; aplikované soubory se neupravují.

## Události a integrace

Vznik doménové události a související inbox/outbox jsou součástí transakce. Fronta uchovává šifrovaný payload; worker rezervuje úlohy s lease, opakuje dočasné chyby a před doručením ověřuje aktuální kontext. SMTP a WirePusher se nevolají během běžného webového požadavku.

ARES používá serverový HTTPS lookup na pevné adrese, s timeoutem, ověřením IČO a limitem požadavků. Pouze předvyplňuje formulář. Kalendář používá sabre/vobject pro ICS; PDF generuje Dompdf a Markdown zpracovává CommonMark s vypnutým nebezpečným HTML.

Brandové podklady jsou v public/assets/brand. Hlavní logo a favicon mají samostatné exporty; název aplikace se nastavuje v config.php.

## Verze aplikace

Soubor VERSION obsahuje číslo vydání. Patička, systémový přehled a URL CSS/JavaScriptu používají tuto hodnotu společně. Například app.js?v=1.0.0 umožní prohlížeči odlišit soubory nového vydání od dříve uložených. Při dalším vydání měnícím tyto soubory je potřeba zvýšit verzi; samotný deploy stejné verze cache nerozliší.
