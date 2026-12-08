# Cenové položky a náklady zakázky — 0.7

## Zdrojové položky

billing_items patří vlastníkovi a projektu type=order; volitelný task musí být stejné zakázky. Obsahují název, interní poznámku, quantity_milli, jednotku, unit_price_minor, discount_bp, vat_bp a vypočtené base/tax/total_minor, měnu, version a stav planned/ready/cancelled. Peněžní pole jsou BIGINT v haléřích, podrobná pravidla viz MONEY.md. Změny mají optimistic version. Úkol s navázanou cenovou položkou nelze přesunout do jiného projektu; zakázka s financemi nemění typ/klienta.

planned = plánovaná cena, ready = připraveno k fakturaci, cancelled = vyloučeno z přehledů. Stav ve faktuře se odvozuje z current_invoice_id a invoice.state, ne z druhého nezávislého příznaku. Položku s vazbou na koncept/vystavený doklad nelze editovat. Title a interní description se liší: do faktury se přebírá jen název a cenová data, nikoli interní poznámka/task metadata.

## Převod na fakturu

Owner vybere 1–200 ready položek jedné zakázky a měny. Backend zamkne ID ve stabilním pořadí, ověří owner/project/version/state/current_invoice_id a celou dávku provede v jedné transakci. Využívá InvoiceService, nevystavuje automaticky. Vytvoří jediný koncept a rezervuje zdroje. Opakování či překryv výběru vrátí 409, smíchané měny 422, cizí ID 404. Při chybě nevznikne částečná faktura ani rezervace.

billing_item_allocations uchovává historický snapshot řádku, pořadí a datum uvolnění. Hlavičku konceptu (adresy, data, platební údaje) lze doplnit. Změna položek/měny/projektu zdrojového konceptu je odmítnuta serverem a v UI jsou tato pole zamčená. Pro opravu zdroje se nejprve zruší koncept. Zrušení dokladu při stávajících povolených pravidlech (bez platby, u vydané VAT faktury až budoucí opravný doklad) uvolní zdroje a zachová historii. Zdroj lze znovu fakturovat; starý doklad ani PDF se nepřepíše. Již vystavená číselná řada zůstává zachovaná.

## Přehledy a náklady

Owner přehled po měnách ukazuje zvlášť plánovanou cenu, dosud nevyfakturované ready, rezervované koncepty, skutečně vystavené faktury, přijaté platby a kladné zůstatky po fakturách. První tři kategorie se nepřičítají podruhé k vystaveným dokladům. Platby pocházejí pouze z invoice ledgeru; přeplatek jednoho dokladu neruší dluh jiného.

project_costs jsou interní plánované/vzniklé/zrušené náklady, celá částka včetně daní bez předstírání odpočtu DPH, měna, datum vzniku a version. U incurred je datum povinné. Plánované náklady se zobrazují odděleně od vzniklých. Náklady a neveřejné cenové plány se nikdy nepřenášejí klientovi ani při grantu view_finance; klientské finance nadále obsahují pouze explicitně zpřístupněné skutečné faktury/platby.

Items/costs se stránkují nezávisle po 50. Výběr pro jeden koncept je na aktuální stránce (max. 50 v nynějším UI, API max. 200). Task dropdown je zatím prvních 100 úkolů zakázky; širší vyhledávací lookup zbývá. Agregáty počítá DB nad všemi položkami, nikoli aktuální stránkou.

## Ověření a limity

ProjectFinanceTest: centy, plán/ready/draft/issued/payment, snapshots, duplicate conversion, atomický rollback smíšeného/stale výběru, změna hlavičky vs chráněné zdroje, zrušení/uvolnění/re-fakturace, version/ownership, měny, interní náklady/task vazba, stránkování a klientská neviditelnost. E2E: zadání 0,10 a 123,45 Kč, uložení 10 a 12345 haléřů, náklad 4567, společný koncept 12375, editace hlavičky a zrušení zpět do zdroje. Mobilní přehled vizuálně zkontrolován bez horizontálního přetečení.

Migrace 013 nasazena na určené MariaDB, všechny business scénáře výhradně SQLite. Samostatné MySQL víceprocesové ověření rezervací není hotové. Účetní audit, dobropisy, QR, cizoměnové DPH, kurzové přepočty a plná správa výdajových dokladů nejsou součástí tohoto dílčího celku.
