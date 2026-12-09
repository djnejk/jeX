<img src="public/assets/brand/jex-logo.png" alt="jeX" width="72" height="72">

# jeX by DjDevs.eu

Webová aplikace pro správu projektů, úkolů, studia a klientských zakázek. Spojuje osobní pracovní prostor, klientský portál a fakturaci v jednom českém rozhraní.

## Funkce

- **Pracovní prostor:** projekty, úkoly, checklisty, kanban, poznámky s Markdownem, štítky a rychlé myšlenky.
- **Studium:** studijní období, předměty a související úkoly a termíny.
- **Klienti a zakázky:** adresář s načtením údajů z ARES, cenové položky, náklady a opakované služby.
- **Klientský portál:** sdílené zakázky, komentáře, požadavky a dokumenty s nastavitelnými oprávněními.
- **Fakturace:** PDF faktury, platby, částečné i úplné opravné doklady, vratky a CZK/EUR/USD.
- **Kalendář a oznámení:** přehled termínů, odběr ICS, připomínky, e-mail a WirePusher.

Rozhraní podporuje světlý a tmavý vzhled a přizpůsobuje se telefonu. Aplikace používá češtinu a časové pásmo Europe/Prague.

## Požadavky

64bit PHP 8.3+, Composer a MySQL 8+ nebo MariaDB 10.6+. Potřebná rozšíření ověří Composer; pro MySQL je navíc potřeba `pdo_mysql`. Zálohy vyžadují ZIP s podporou AES256. Node.js slouží pouze k testům v prohlížeči, frontend se nemusí sestavovat.

## Rychlé spuštění

```bash
composer install
php bin/console.php config:init
```

V novém `config.php` vyplňte připojení k vlastní databázi a identitu hlavního účtu v sekci `owner`. Potom spusťte:

```bash
php bin/console.php migrate
php bin/console.php user:seed
composer serve
```

Seeder si vyžádá heslo; existující účet ani heslo nepřepisuje. Aplikace bude dostupná na [localhost:3000](http://localhost:3000). `config.php` je soukromý a nepatří do Gitu. Pro veřejný server použijte [návod k nasazení](docs/DEPLOYMENT.md).

## Dokumentace

| Téma | Obsah |
|---|---|
| [Používání aplikace](docs/USER_GUIDE.md) | Pracovní prostor, klienti, portál a kalendář |
| [Fakturace](docs/BILLING.md) | Částky, měny, opravné doklady a opakované služby |
| [Nasazení](docs/DEPLOYMENT.md) | Konfigurace, Nginx, aktualizace a kontrola instalace |
| [Automatické úlohy](docs/CRON.md) | Příkazy CLI a plánování cronem |
| [Provoz](docs/OPERATIONS.md) | Oznámení, monitoring, zálohy a údržba |
| [API](docs/API.md) | Autentizace, konvence a přehled rozhraní |
| [Architektura](docs/ARCHITECTURE.md) | Struktura projektu a datové principy |
| [Databáze](docs/DATABASE.md) | Sloupce a vazby tabulek |
| [Bezpečnost](docs/SECURITY.md) | Oprávnění, tokeny a ochrana dat |
| [Vývoj a testy](docs/TESTING.md) | Lokální vývoj a ověřovací nástroje |
| [Změny](docs/CHANGELOG.md) | Přehled vydání |
