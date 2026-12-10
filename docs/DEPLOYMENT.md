# Lokální nastavení větve dev

Větev dev není náhradou produkčního vydání. Je určená pro postupnou tvorbu prázdných sekcí a změny se z ní automaticky nepublikují.

```bash
composer install
php bin/console.php config:init
```

V config.php nastavte vlastní vývojové připojení. Pro izolovaný vývoj lze použít database.driver=sqlite a sqlite_path na soubor v storage. Identitu nového hlavního účtu určuje owner. config:init existující konfiguraci nepřepisuje.

```bash
php bin/console.php migrate
php bin/console.php user:seed
composer serve
```

Pokud již konfigurace a účet existují, používejte je beze změny. migrate spouštějte pouze nad databází určenou pro tuto kostru. Migrace 021 odstraní staré modulové tabulky včetně jejich dat; před aktualizací existující databáze vytvořte úplnou zálohu a ověřte cíl připojení. Přihlašovací základ zachová.

Dostupné CLI příkazy: config:init, migrate, user:seed, user:password a system:health-check. Staré crony a workery nejsou součástí vývojové kostry. Pro samostatný vývojový web je document root vždy public/; soukromou konfiguraci a storage nikdy nezveřejňujte.
