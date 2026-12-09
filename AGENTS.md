# Pravidla pro vývoj

- PHP 8.3+, strict_types, Composer PSR-4 a PDO prepared statements. HTTP vstupní bod je public/index.php; doménová logika patří do služeb.
- Rozhraní je české, identifikátory v kódu anglické. Aplikační časové pásmo je Europe/Prague, uložené časové okamžiky jsou UTC.
- Ceny ukládat jako celé nejmenší měnové jednotky v BIGINT. Používat Decimal/InvoiceLine a integer half-up, nikdy float nebo DECIMAL pro peněžní částky. Vystavené snapshoty a PDF jsou neměnné; pravidla jsou v docs/BILLING.md.
- Produkční databáze je MySQL/MariaDB. Aplikované migrace neměnit: kontrolní součet vychází z přesných bytů souboru a .gitattributes u nich zakazuje převod řádkování. Nové změny schématu přidávat další migrací.
- Oprávnění a validaci kontrolovat na serveru. Session mutace vyžadují CSRF. U sdílení, portálu a odchozích zpráv zachovat kontrolu aktuálního přístupu.
- config.php, zadání.txt, storage, přístupové údaje a exporty databází nepatří do Gitu ani do logů. Veřejné příklady musí používat syntetická data. Před publikací spustit node tools/check-secrets.mjs --staged.
- Automatické testy používají izolovanou SQLite nebo lokální MariaDB, nikdy produkční konfiguraci či data. Síťové transporty v testech nahrazovat fixture/mockem. Worker nad skutečnou databází může odesílat reálné zprávy.
- Pro změny spouštět relevantní testy a aktualizovat příslušný veřejný návod. Dokumentace popisuje aktuální chování; nepatří do ní pracovní deníky, konverzace, procentní odhady ani generované akceptační matice.

Podklady: docs/ARCHITECTURE.md, docs/SECURITY.md a docs/TESTING.md. V repozitáři nejsou instalační údaje konkrétního serveru.
