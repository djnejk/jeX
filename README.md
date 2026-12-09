# jeX by DjDevs.eu

Osobní organizační aplikace v PHP 8.3+ s MySQL/MariaDB, českým responzivním rozhraním a verzovaným JSON API. **Vydání 1.0.0: funkční ověření dokončeno, serverové nasazení a živé doručení podle domluvy později.** Skutečný rozsah a pokračování: [PROGRESS](docs/PROGRESS.md). Průběžná kontrola ustanovení: [FINAL_REVIEW](docs/FINAL_REVIEW.md).

## Co lze používat

- Přihlášení, odhlášení, omezení pokusů, evidence a revokace sessions, změna hesla a obnova přes šifrovanou e-mailovou frontu.
- Jednotné soukromé, školní a zakázkové projekty; úkoly, checklisty, backlog a bezpečný převod na úkol.
- Poznámky s Markdownem, rychlé myšlenky, kontexty, kategorie, štítky, připnutí, zpracování a archivace.
- Studijní období a předměty, adresář klientů, dashboard ze skutečných dat, globální hledání, seznam/tabulka/kanban úkolů.
- Profil, světlý/tmavý/automatický vzhled, správa kategorií a štítků, přehled a ovládání notifikační fronty. Inbox s hledáním, filtry, stránkováním, přímými odkazy a hromadnými akcemi.

Fungují klientský portál a sdílení, komunikace a požadavky, faktury/PDF/platby, opakované služby, kalendář a ICS. Verze 0.5 přidává relativní/absolutní připomínky úkolů, nastavení kanálů a upozornění na úkoly/faktury po termínu. Verze 0.6 doplňuje klientské pozvánky a editaci vlastních komentářů. Doplněné jsou monitoring, bezpečné zálohy/obnova, audit/historie, API tokeny, úplné i částečné opravné doklady, evidence vratek a cizoměnové české DPH a velké portálové seznamy. Podrobnosti a omezení: docs/PROGRESS.md a docs/REMINDERS.md.

## Instalace a spuštění

PHP >=8.3, Composer, PDO MySQL, mbstring, sodium, curl, intl, dom. Pro testy SQLite; pro prohlížečové testy Node.js. Web nepotřebuje Node ani frontendový build.

    composer install
    php bin/console.php config:init
    # Ručně vyplňte privátní config.php.
    php bin/console.php migrate
    php bin/console.php user:seed --development
    composer serve

Otevřete http://localhost:3000. Vývojový účet je admin, počáteční heslo test, pokud byl nově vytvořen vývojovým seederem. Seeder existující heslo nikdy nepřepisuje. V nastavení si nastavte vlastní heslo; tím se zneplatní všechna přihlášení.

Před migracemi vyplňte vlastní databázi v config.php. Sekce owner určuje identitu nového hlavního účtu. config:init existující konfiguraci nepřepíše a seeder existující účet nemění.

V produkci: php bin/console.php user:seed bez --development, heslo ze stdin v soukromém terminálu. Heslo nedávejte do argumentu/historie shellu. Existujícímu účtu lze změnit heslo příkazem php bin/console.php user:password. Nastavte HTTPS, production=true, správné base_url, secure cookies a heslo alespoň 14 znaků. Produkce s dočasným heslem přihlášení odmítne. **Produkční připravenost celého systému zatím nebyla potvrzena.**

## Databáze

config.php → database: driver=mysql, host, port, database, username, password. Soubor není verzován, .env se nepoužívá. Přidělený účet smí vytvářet nové aplikační tabulky. migrate používá DB zámek a kontrolní součty; neupravujte už aplikované migrace. Žádné automatické migrace během HTTP. Aktuální struktura: [DATABASE_IMPLEMENTED](docs/DATABASE_IMPLEMENTED.md).

## Testy

    composer test
    composer audit
    composer validate --strict
    npm ci
    npx playwright install chromium
    npm run test:e2e

PHP testy používají in-memory SQLite. Playwright zakládá výhradně storage/e2e.sqlite, spouští testovací server na portu 3001 a nepoužívá skutečný config.php. Testy nikdy neodesílají skutečný e-mail ani push. Testovací server nesmí být veřejně nasazen. Aktuálně160 PHP testů /1101 assertions a29 E2E prošlo. Samostatná lokální MariaDB má19 ověřených kontrol včetně souběhu a obnovy. Čistý no-dev install také prošel; skutečné doručení/produkční provoz odložené. Podrobnosti a reprodukce: [LOCAL_ACCEPTANCE](docs/LOCAL_ACCEPTANCE.md).

## Provoz

- [Nginx, PHP-FPM a zálohování](docs/DEPLOYMENT.md), konfigurace v deploy/.
- [Aktuální CLI a crontab](docs/CRON.md).
- [SMTP, WirePusher a fronta](docs/NOTIFICATIONS.md).
- [API](docs/API.md), [bezpečnost](docs/SECURITY.md), [oprávnění](docs/PERMISSIONS.md).

config.example.php má SMTP/WirePusher vypnuté; skutečná privátní konfigurace se může lišit (WirePusher uživatel zapnul). Přístupy patří pouze do config.php. Odchozí zprávy odesílá výhradně CLI worker. Upload uživatelských souborů není součástí aplikace.

## Nové moduly 0.4

- Zakázka → klientské přístupy, zveřejněné položky, komunikace, schválení/konverze požadavků a bezpečné sdílení: [PORTAL](docs/PORTAL.md).
- Menu Faktury a fakturační nastavení: [BILLING](docs/BILLING.md). Dodavatel a bankovní údaje se nastavují v aplikaci, přístupy SMTP pouze v config.php.
- Zakázka → Opakované služby: [RECURRING](docs/RECURRING.md). Aktivovat hodinový CLI cron až po konfiguraci. Automatické vystavení je standardně blokováno privátním přepínačem i individuálním souhlasem služby.
- Menu Kalendář, ICS správa v Nastavení: [CALENDAR](docs/CALENDAR.md). Veřejný feed je omezen tokenem a vybranými zdroji, nikoli session. Nikdy nezveřejňuje interní popisy ani finance anonymního sdílecího odkazu.


## Připomínky a oznámení 0.5

Připomínky se nastavují v detailu úkolu, kanály v Nastavení. Procesory reminders:process, tasks:check-overdue a invoices:check-overdue pouze vytvářejí inbox/outbox; skutečný transport obstarává queue:work. Instalace scheduleru a limity viz [CRON](docs/CRON.md) a [REMINDERS](docs/REMINDERS.md).

## Klientské pozvánky 0.6

V detailu klienta lze zvolit pozvání odkazem nebo email frontou. Účet se aktivuje až po nastavení vlastního hesla přes platnou pozvánku. Při vypnutém SMTP použijte link režim. Pravidla a ověření: [INVITATIONS](docs/INVITATIONS.md).

## Peníze a finance zakázek 0.7

Veškeré ceny/platby/náklady jsou BIGINT v nejmenší měnové jednotce, CZK v celých haléřích. Read-only audit finální DB: [MONEY](docs/MONEY.md). Zakázka má cenové položky, interní náklady, souhrny po měnách a převod vybraných položek do konceptu s ochranou proti dvojí fakturaci: [PROJECT_FINANCE](docs/PROJECT_FINANCE.md).

## Stav a provozní dohled 0.8

Orientačně **80 % rozsahu implementováno** podle ručně posouzených 180 funkčních kontrol: [IMPLEMENTATION_STATUS](docs/IMPLEMENTATION_STATUS.md). Zbývající produkční ověření zůstávají otevřená. Nastavení a dashboard obsahují přehled cronů/fronty, volitelný system:monitor vytváří deduplikované incidenty: [OPERATIONS](docs/OPERATIONS.md). Zapnutí preference neinstaluje serverový scheduler.

## Dashboard 0.9

Školní termíny, klientské zprávy, neuhrazené faktury, nevyřízená pravidelná fakturace a rychlé akce jsou na hlavním přehledu. Přesné časy zůstávají v Praze i v jiném pásmu prohlížeče. Výhled recurring respektuje pauzy také v ICS: [DASHBOARD](docs/DASHBOARD.md).

Nastavení profilu nyní dovoluje změnit i přihlašovací jméno; změna username/emailu vyžaduje současné heslo a nové přihlášení. Podrobnosti a omezení: [PROFILE.md](docs/PROFILE.md).

Verze 0.10 přidává volitelné výchozí připomínky nových úkolů v Nastavení; v editoru je lze vynechat. Aplikace je podle rozhodnutí uživatele pouze česky a v Europe/Prague.

Verze 0.11 přidává owner upozornění na blížící se projekty a období služeb. Kanály v Nastavení; nové hodinové příkazy a omezení: [UPCOMING.md](docs/UPCOMING.md), [CRON.md](docs/CRON.md).

Verze 0.12 přidává klientům [nastavení oznámení](docs/CLIENT_NOTIFICATIONS.md) přímo v portálu, s nezávislou volbou inboxu a e-mailu pro zprávy a odpovědi na požadavky.

Verze 0.13 rozšiřuje [pracovní seznamy](docs/COLLECTIONS.md) o řazení, volbu velikosti stránky, filtry termínů/poznámek a skutečný postup projektů.

## Vydání 1.0.0

Úplné výsledky, podporovaný rozsah faktur a odložené kroky: [LOCAL_ACCEPTANCE](docs/LOCAL_ACCEPTANCE.md). Aktuální širší odhad95 % zahrnuje i dosud neověřenou produkci a rozšířené kontroly; není to odhad zbývajícího programování.

Zálohy a izolovaná obnova: [BACKUP](docs/BACKUP.md); údržba: [MAINTENANCE](docs/MAINTENANCE.md); bezpečný WirePusher TLS check: [WIREPUSHER](docs/WIREPUSHER.md). Produkční závislosti vyžadují i ext-curl a ext-zip s AES256. Testy nikdy nespouštějte s finálním config.php ani na finálních doménových datech.

Veřejné vydání: **1.0.0**, git tag `v1.0.0`. Repozitář obsahuje pouze ukázkovou konfiguraci a syntetická testovací data; vlastní nastavení patří do ignorovaného config.php. Před produkčním seedem nastavte vlastní owner identitu a silné heslo.

Klientský formulář nabízí **Načíst z ARES** podle IČO: doplní název, sídlo a DIČ před uložením. Kontakty a plátcovství zůstávají ruční; podrobnosti a API viz [API](docs/API.md#načtení-klienta-z-ares). Bez DB migrace nebo nového API klíče, při aktualizaci obnovte Composer autoload pomocí instalačního příkazu.
