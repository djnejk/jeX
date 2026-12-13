# Pravidla pro vývoj větve dev

Tato větev záměrně obsahuje prázdnou kostru. Původní aplikace je ve větvi main. Nevracet staré funkce automaticky; jednotlivé sekce implementovat až podle konkrétního pokynu uživatele. Neimplementované sekce mají prázdný main a přeškrtnuté menu přes del.

- Změny commitovat a pushovat do větve dev. Větev main, vydání a nasazení měnit pouze na nový výslovný pokyn.
- PHP 8.3+, strict_types, Composer PSR-4 a PDO prepared statements. HTTP vstup je public/index.php, CLI bin/console.php.
- Rozhraní je české, identifikátory anglické. Časové pásmo Europe/Prague, uložené časové okamžiky UTC.
- Zachovat autorizaci, CSRF, bezpečné relace a logování bez tajemství. Nové moduly nesmějí obcházet přihlášení vlastníka.
- Při budoucí implementaci financí používat pouze celé minor units v BIGINT, přesné vstupy a integer half-up. Vystavené archivní dokumenty nikdy nepřepisovat.
- Aplikované migrace neměnit; jejich checksum vychází z přesných bytů. Migrace 021 výslovně odstraňuje tabulky původních modulů; zachovává šest tabulek přihlašovacího základu. Databáze nastavená v privátním config.php pro localhost je testovací MariaDB. Produkční prostředí aktuálně není v provozu. Ověřené nedestruktivní migrace na testovací databázi aplikuj průběžně bez dalšího potvrzení. Destruktivní zásahy vyžadují nový výslovný pokyn, ověřený cíl a zálohu. Soukromý config.php a storage zachovat.
- Automatické testy mají vlastní SQLite nebo lokální sandbox. Nikdy nesmějí číst skutečný config.php, používat produkční data nebo odesílat reálné zprávy.
- config.php, zadání.txt, storage, přístupové údaje a exporty nepatří do Gitu ani logů. Před commitem použít node tools/check-secrets.mjs --staged.
- Aktualizovat příslušný veřejný návod podle skutečného aktuálního chování. Neudržovat procentní matice a pracovní deníky.

Podklady: docs/ARCHITECTURE.md, docs/SECURITY.md a docs/TESTING.md.
