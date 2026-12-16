# jeX by DjDevs.eu — dev

Vývojová větev s prázdnou kostrou aplikace. Zachovává vzhled, přihlášení a navigaci; jednotlivé sekce se budou implementovat znovu podle nového zadání. Původní aplikace zůstává ve větvi main a ve vydání 1.0.1.

## Aktuální stav

V Poznámkách můžete vytvářet složky a ukládat poznámky do nich nebo mezi **Nezařazené**. Poznámky se zobrazují jako karty. Novou i existující poznámku otevřete v dialogu a uložíte bez obnovení stránky. Editor nabízí tučné písmo, kurzívu, podtržení, nadpisy a odrážky.

**Rychlá myšlenka** v menu nebo klávesa Q otevře formulář pro rychlý zápis. Myšlenka se zobrazí s barevným okrajem mezi nezařazenými poznámkami a zároveň na Přehledu. Po otevření zvolte **Zařadit**, upravte text podle potřeby a vyberte složku nebo **Nezařazené**. Po uložení se z ní stane běžná poznámka a zmizí ze seznamu čekajících myšlenek.

Při zavření editoru s neuloženými změnami se jeX zeptá, zda chcete pokračovat v úpravách, nebo změny zahodit. Při obnovení nebo opuštění stránky zobrazí varování prohlížeč.

V sekci **Registrační značky** otevřete formulář tlačítkem **Přidat registrační značku**. Zadejte název vozidla a značku. Volitelnou fotku přiložíte přes systémový výběr souboru, který na podporovaných telefonech nabízí i fotoaparát. Značka se zobrazí výrazným písmem vedle náhledu. Fotky ukládá MyCDN a náhledy v jeX jsou dostupné po přihlášení.

U vozidla můžete doplnit VIN, značku, model, ročník, palivo, objem motoru a výkon. Výkon v kW se přepočítá na metrické koně. Ikona tužky na kartě otevře uložené vozidlo k úpravě. Zahození neuložených změn vyžaduje potvrzení.

Ostatní sekce jsou zatím prázdné a v menu přeškrtnuté. Poznámky používají migrace 022 a 023, registrační značky migrace 024 a 025. Formátování vyžaduje rozšíření PHP DOM.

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

Vstupní soubor `index.php` a složka `assets/` jsou v kořeni projektu. Aplikace běží na [localhost:3000](http://localhost:3000). Bez Composeru lze už připravenou aplikaci spustit příkazem `php -S localhost:3000 index.php`. Pokud už config.php a účet existují, nevytvářejte je znovu. Tuto větev nenasazujte přes produkční main.

## Dokumentace

- [Architektura](docs/ARCHITECTURE.md)
- [Databázové schéma](docs/DATABASE.md)
- [Lokální nastavení](docs/DEPLOYMENT.md)
- [Bezpečnost](docs/SECURITY.md)
- [Testy](docs/TESTING.md)
- [Změny](docs/CHANGELOG.md)

Průběžné změny se commitují a pushují do větve dev. Vydání, změny main a nasazení se provádějí samostatně na výslovný pokyn.
