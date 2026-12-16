# Architektura vývojové kostry

Větev dev zachovává přihlášení a vizuální rozvržení jeX. Poznámky a přehled čekajících myšlenek jsou první obnovené sekce. Referenční implementace je dostupná ve větvi main.

## Aktivní části

- index.php a Core/Application zpracovávají bezpečné HTTP požadavky, přihlášení, odhlášení a stránky pracovního prostoru.
- Auth/AuthService spravuje přihlášení vlastníka, session a CLI nastavení hesla.
- Core obsahuje databázový adaptér, router, migrátor, validaci, rate limit, logování a základní časové/stránkovací nástroje.
- templates/layout.php vykresluje společné rozvržení. Každá položka navigace má vlastní URL, aktivní stav a u nedokončených sekcí přeškrtnutý název a prázdný obsah.
- assets/app.js obsluhuje pouze mobilní navigaci, vzhled a datum v hlavičce. Skript notes.js otevírá poznámky i rychlé myšlenky v dialogu a po uložení obnoví obsah Přehledu nebo Poznámek bez navigace.

Poznámky používají serverové formuláře s CSRF. Služba Notes omezuje čtení i zápis na vlastníka. Formátování se ukládá do samostatného sloupce body_html přidaného migrací 023. Server zachovává jen podporované HTML značky bez atributů. Starší poznámky dál používají původní prostý text. Složený cizí klíč zajišťuje, že poznámka a její složka patří stejnému účtu. Rychlá myšlenka má druh `thought` a je vždy mimo složku. Zařazením se změní na běžnou poznámku, takže přestane vstupovat do seznamu čekajících myšlenek.

## Data a migrace

Migrace 001–020 zůstávají neměnné. Migrace 021 odstraní explicitní seznam 46 tabulek původních modulů v pořadí od závislých tabulek, bez vypínání cizích klíčů. Je opakovatelná a nevytváří znovu odstraněné moduly.

Po migraci 021 zůstávají users, user_sessions, login_attempts, audit_logs, password_reset_tokens a database_migrations. Tabulka password_reset_tokens zůstává kvůli revokaci tokenů při změně hesla, i když webový reset zatím není dostupný. Existující účty a bezpečnostní data se úklidem nemění. Migrace 022 přidává tabulky `note_folders` a `notes`. Aktuální slovník je v DATABASE.md.

Migrace je destruktivní pro data starých modulů. Přechod zpět na původní aplikaci main nad stejnou databází vyžaduje obnovu příslušné zálohy.

## Verze a styly

VERSION označuje vývojovou verzi. CSS a JavaScript dostávají tuto hodnotu v URL; po další změně statických souborů je potřeba aktualizovat verzi nebo při lokálním vývoji vynutit obnovení cache. Základní styly a brandové podklady zůstávají dostupné pro nové rozhraní.


Editor poznámek používá Summernote Lite s českou lištou a lokálně načítaným jQuery. Zdroj integrace je ve frontend/note-editor.js. Po změně zdroje nebo závislostí spusťte `npm ci` a `npm run build:note-editor`. Výsledné skripty, styly a ikony v assets a licenční oznámení ve frontend/NOTE-EDITOR-LICENSES.txt verzujeme společně se zdrojem, takže spuštěný web editor načítá přímo z aplikace.

Při vložení ze schránky editor čistí HTML pomocí DOMPurify a převádí podporované styly na značky pro tučné písmo, kurzívu a podtržení. Server po uložení znovu kontroluje povolené značky.

Potvrzení zavření a oznámení v pracovním prostoru používají lokální soubory SweetAlert2. Po aktualizaci závislosti spusťte `npm ci` a `npm run build:alerts`. Výsledné soubory v `assets/` a licenci ve `frontend/` verzujeme společně se zdrojem.

Registrační značky ukládají jen ID souboru z MyCDN. Služba `CdnFiles` zajišťuje upload, získání metadat podle ID nebo UID a přenos náhledu po HTTPS. Metadata cachuje na pět minut v soukromém `storage/cdn-files/`. Stránka vozidel před zobrazením náhledu ověřuje přihlášení i vlastnictví záznamu. Token ani URL v CDN se neodesílají do prohlížeče.
