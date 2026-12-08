# Pracovní seznamy (0.13)

Tasks, notes, projects, study periods, subjects a clients mají explicitní řazení podle názvu/vytvoření/změny, tasks/projects také termínu a priority. Asc/desc a ID tie-break. U termínu jsou null poslední oběma směry. Default zachovává původní otevřené/priority/due pořadí tasks, pinned/updated notes a updated ostatních; direction se u default neuplatní. Řazení textu odpovídá kolaci databáze.

UI dovoluje 15/30/50/100 výsledků; API default 30 a cap 100 zachovává i dřívější požadavek per_page=999. Page je kladné celé do 1000000 a po spočtení výsledků se omezí na poslední existující stránku. Prázdný dataset má page=1/pages=0. URL ukládá filtry i řazení, změna filtru resetuje stránku; tlačítko Vymazat filtry vede na čistý kontextový přehled.

Notes podporují pinned/processed včetně 0. Tasks/projects podporují inclusive due_from/due_to; časové termíny tasků se porovnávají přes UTC hranice Prague dnů, včetně DST. Úkoly bez termínu rozsahu nevyhoví. Filtry se kombinují AND, existující owner scope zůstává. Neplatné datum, obrácený rozsah, sort/direction nebo číslo vracejí 422. SQL identifikátory a směr jsou z whitelistu.

Project list přidává progress všech nezrušených tasků vlastníka, jeden grouped dotaz pro celou stránku. Projekt bez tasků 0/0/0. Detail zůstává bounded prvními 100 tasky/poznámkami, přidává však total metadata a odkazy na jejich kompletní stránkované seznamy. Backlog, další velké detaily a lookupy nad bootstrap 500 zůstávají otevřené. Přehledový souhrn není individuální historický audit.

CollectionTest testuje 105 tasků a UTC hrany jarního 23hodinového Prague dne; collections.spec.js skutečné UI. SQLite izolace, žádná změna finálních dat/migrací, bez skutečných notifikací.

## Dokončení0.15

Lookupy nad500, backlog, queue/history a portálové kolekce jsou implementované. Projekty mají summary/icon a otevřené/overdue počty ze všech úkolů; školní/klientské detaily odkazují na celé výsledky. Portálové faktury filtrují scope před LIMIT, samostatné *_page/meta pro sekce; služby/occurrences a pozvánky mají vlastní stránky. Důkazy PortalPaginationTest a portal-collections E2E s211 fakturami,55 projekty/úkoly/poznámkami/komentáři/požadavky/službami a105 occurrences; InvitationTest105 pozvánek. Privátní config/final DB fixture nikdy nenačítají.
