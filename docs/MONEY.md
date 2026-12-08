# Kontrola peněžních částek — 0.7

## Uložení na finální databázi

Read-only tools/audit-money.php kontroluje information_schema aktuální privátně nakonfigurované MariaDB; nevypisuje hodnoty ani credentials a žádná doménová data nemění. Před rozšířením bylo 10 peněžních sloupců, po migraci 013 jich bylo 15; po migraci 017 jich bylo 16, po migraci 020 je jich 24. Všechny jsou BIGINT; schéma nemá DECIMAL, FLOAT, DOUBLE ani REAL. Výstup příkazu je skutečná kontrola finální databáze jex na db.example.com, nikoli odhad podle migračních souborů.

Pro CZK jsou to celé haléře: 123,45 Kč → 12345, 0,29 Kč → 29. EUR/USD mají stejnou dvoucifernou škálu (centy). Měna je samostatný kód; nevytváří se součet různých měn. Množství není cena: quantity_milli jsou celé tisíciny; sleva/DPH jsou celé bazické body. Faktury, řádky, platby, opakované služby, výskyty, cenové položky i náklady používají tento systém.

## Vstup, výpočty a zaokrouhlení

Decimal::parse přijímá text s tečkou/čárkou, nikdy neprovádí převod přes float nebo násobení binárního desetinného čísla stem. Formulář posílá např. unit_price="123.45", backend uloží unit_price_minor=12345. Desetinná čísla JSON (float), více než dvě desetinná místa u peněz, exponenty a záporné vstupy nejsou přijímány. Storno chybné platby a evidence skutečné vratky jsou oddělené operace; žádná nepřepisuje původní ledger.

InvoiceLine je společný výpočet pro fakturu a cenovou položku. Základ = quantity_milli × unit_price_minor × (10000 − discount_bp) / 10000000; zaokrouhlení half-up až po slevě, jednou na celý haléř. Daň se samostatně zaokrouhlí ze zaokrouhleného základu, celkem = základ + daň. Celkový doklad je součet celých řádků. Podíl/zbytek obchází přetečení trojitého součinu; limity vstupů udržují jednotlivé operace a 200řádkový doklad v 64bit integer rozsahu.

Audit našel a opravil dřívější dvojí zaokrouhlení před a po slevě. Konkrétní hrana: 2,5 × 0,01 Kč se slevou 50 % = 0,0125 Kč → 1 haléř; dřívější mezikrok mohl vytvořit 2 haléře. 3 × 0,01 Kč se slevou 50 % = 1,5 haléře → 2 haléře. 0,10 + 0,20 Kč = přesně 30 haléřů.

Oprava nepřepočítává staré vystavené doklady ani archivní PDF. Koncept přepočítá vlastní uložení. Pokud by starší zdrojová cenová položka měla jinak vypočtený součet, její převod do faktury selže atomicky a požádá o nové uložení/ověření zdroje, místo tiché změny rezervované ceny.

## API a zobrazení

Interní peníze jsou PHP integer a DB BIGINT. SUM z MariaDB může PDO vrátit jako celočíselný text; nejde o zlomek koruny. Decimal::minor odmítne necelý či přetékající agregát namísto tichého float/castu. API názvy *_minor mají jednotku nejmenší měny. Běžné hodnoty jsou JSON integer; peníze nad JavaScript safe integer (2^53−1) se serializují jako přesné celé číslice v textu, nikdy jako desetinný float. PDO celočíselné texty mohou zůstat textem i pod tímto limitem.

Frontend používá BigInt k zobrazení a převodu haléřů do formuláře. Desetinná čárka a dvě místa jsou pouze prezentace. Backend žádným klientským součtům nevěří. Soukromé snapshoty/PDF nemění JSON prezentační převod.

## Důkazy a omezení

MoneyTest: přesné centy, textové vstupy, odmítnutí float, zlomek množství/sleva, půlhaléř, daň, maximální řádek/200 řádků, JSON nad 2^53 a integer overflow, schema check v izolované SQLite. ProjectFinanceTest/InvoiceTest a Chromium project-finance ověřují skutečné uložení a návazné operace. tools/audit-money.php ověřil finální MariaDB pouze read-only. Automatizované scénáře nikdy nepoužívají její data.

Jde o technickou kontrolu přesnosti, nikoli úplný daňový/účetní audit. Úplná oprava dokladu nyní neguje původní integer snapshot (včetně DPH) bez přepočtu. Například 12112 haléřů vytvoří rozdíl -12112. Částečné opravy používají kumulativní zaokrouhlení a poslední oprava vyrovná původní zbytek přesně. Kurz má integer škálu 10^6; výsledná česká daň je opět BIGINT v haléřích. Vratky jsou pozitivní BIGINT ve vlastní tabulce. Zvláštní účetní režimy nejsou automatizované. Viz BILLING.md. Požadováno 64bit PHP. Víceprocesová lokální MariaDB i šifrovaná obnova jsou ověřené; cílový Linux zůstává neověřený.
