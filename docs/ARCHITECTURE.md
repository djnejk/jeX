# Architektura vývojové kostry

Větev dev zachovává přihlášení a vizuální rozvržení jeX. Jednotlivé moduly jsou odstraněné a budou vznikat znovu. Referenční implementace je dostupná ve větvi main.

## Aktivní části

- public/index.php a Core/Application zpracovávají bezpečné HTTP požadavky, přihlášení, odhlášení a dvanáct prázdných stránek.
- Auth/AuthService spravuje přihlášení vlastníka, session a CLI nastavení hesla.
- Core obsahuje databázový adaptér, router, migrátor, validaci, rate limit, logování a základní časové/stránkovací nástroje.
- templates/layout.php vykresluje společné rozvržení. Každá položka navigace má vlastní URL, aktivní stav a del. Hlavní obsah je skutečně prázdný.
- public/assets/app.js obsluhuje pouze mobilní navigaci, vzhled a datum v hlavičce. Nevolá žádné modulové API.

Modulové PHP služby, route traity a frontendové skripty nejsou v této větvi přítomné. Nejsou registrované staré API endpointy ani CLI pracovní příkazy. Odstraněné části se nevracejí jen kvůli existujícím databázovým tabulkám.

## Data a migrace

Existující migrace se zachovávají beze změny. Umožňují použít stávající účet a ponechat původní data bez zásahu; nové funkce nad nimi zatím nejsou přístupné. Slovník v DATABASE.md dokumentuje toto zachované schéma, nikoli nabídku funkcí větve dev.

## Verze a styly

VERSION označuje vývojovou verzi. CSS a JavaScript dostávají tuto hodnotu v URL; po další změně statických souborů je potřeba aktualizovat verzi nebo při lokálním vývoji vynutit obnovení cache. Základní styly a brandové podklady zůstávají dostupné pro nové rozhraní.
