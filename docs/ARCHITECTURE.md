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

Migrace 001–020 zůstávají neměnné. Migrace 021 odstraní explicitní seznam 46 tabulek původních modulů v pořadí od závislých tabulek, bez vypínání cizích klíčů. Je opakovatelná a nevytváří znovu odstraněné moduly.

Výsledné schéma tvoří users, user_sessions, login_attempts, audit_logs, password_reset_tokens a database_migrations. Tabulka password_reset_tokens zůstává kvůli revokaci tokenů při změně hesla, i když webový reset zatím není dostupný. Existující účty a bezpečnostní data se úklidem nemění. Aktuální slovník je v DATABASE.md.

Migrace je destruktivní pro data starých modulů. Přechod zpět na původní aplikaci main nad stejnou databází vyžaduje obnovu příslušné zálohy.

## Verze a styly

VERSION označuje vývojovou verzi. CSS a JavaScript dostávají tuto hodnotu v URL; po další změně statických souborů je potřeba aktualizovat verzi nebo při lokálním vývoji vynutit obnovení cache. Základní styly a brandové podklady zůstávají dostupné pro nové rozhraní.
