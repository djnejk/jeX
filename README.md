# jeX by DjDevs.eu — dev

Vývojová větev s prázdnou kostrou aplikace. Zachovává vzhled, přihlášení a navigaci; jednotlivé sekce se budou implementovat znovu podle nového zadání. Původní aplikace zůstává ve větvi main a ve vydání 1.0.1.

## Aktuální stav

Menu obsahuje Přehled, Inbox, Úkoly, Poznámky, Kalendář, Školu, Projekty, Zakázky, Klienty, Faktury, Historii a Nastavení. Názvy jsou přeškrtnuté pomocí del, odkazy otevírají vlastní prázdné stránky. Nejsou přítomné formuláře modulů, doménová API, procesory oznámení ani fakturace.

Funguje přihlášení vlastníka, odhlášení, přepínání vzhledu a mobilní navigace. Původní migrační soubory zůstávají beze změny. Migrace 021 odstraní 46 tabulek starých modulů; zachová účet, relace, bezpečnostní záznamy a historii migrací. Před jejím použitím na existující databázi vytvořte úplnou zálohu.

## Lokální spuštění

Požadavky: PHP 8.3+ (64bit), Composer, mbstring a PDO. Použijte vlastní vývojovou databázi, například SQLite v storage.

```bash
composer install
php bin/console.php config:init
# Vyplňte soukromý config.php a vlastní vývojovou databázi.
php bin/console.php migrate
php bin/console.php user:seed
composer serve
```

Aplikace běží na [localhost:3000](http://localhost:3000). Pokud už config.php a účet existují, nevytvářejte je znovu. Tuto větev nenasazujte přes produkční main.

## Dokumentace

- [Architektura](docs/ARCHITECTURE.md)
- [Databázové schéma](docs/DATABASE.md)
- [Lokální nastavení](docs/DEPLOYMENT.md)
- [Bezpečnost](docs/SECURITY.md)
- [Testy](docs/TESTING.md)
- [Změny](docs/CHANGELOG.md)

Průběžné změny se commitují a pushují do větve dev. Vydání, změny main a nasazení se provádějí samostatně na výslovný pokyn.
