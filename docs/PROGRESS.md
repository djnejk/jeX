# Stav vývoje — jeX by DjDevs.eu — 1.0.0

Aktualizováno 9. 12. 2026. Lokální předání0.16 prošlo funkčními/regresními kontrolami; web běží na http://localhost:3000 proti uživatelem určené MariaDB jex na db.example.com. Automatizované scénáře vždy jen izolovaná DB. **Produkční nasazení a živé doručení nejsou ověřené a uživatel je odložil.** Aktuální výsledky/omezení: [LOCAL_ACCEPTANCE](LOCAL_ACCEPTANCE.md), per-REQ [FINAL_REVIEW](FINAL_REVIEW.md).

Úplná PHP sada160/1101 assertions; Chromium29/29; lokální MariaDB19 kontrol včetně legacy upgrade, multiprocess credit/refund a šifrované obnovy. Čistý no-dev install do nového adresáře prošel. Peníze24 BIGINT. Migrace001–020, další021. Širší matice172,5/180=95,8 %, orientačně95 %, včetně odložených provozních/rozšířených kontrol. Nejde o časový odhad nebo produkční akceptaci.

Starší verze níže jsou historie vývoje; nynější pokračování je nasazení/provozní ověření po další domluvě. Budoucí/nepovinné funkce a podporované daňové režimy jsou výslovné v LOCAL_ACCEPTANCE a FUTURE_EXTENSIONS.

## Nově dokončený celek 0.9

- DashboardService místo HTTP business kódu, omezené owner-only projekce dneška/nadcházejících/overdue/high/in-progress úkolů a oddělených personal/school/order projektů bez N+1 progress dotazů.
- Školní termíny v aktivním studijním kontextu, unread inbox, poslední klientské zprávy s funkční kotvou, konkrétní neuhrazené/overdue faktury a nejbližší nezpracovaná recurring období. Částky zůstávají celé haléře, neuhrazená faktura v testu má přesně 9981 haléřů.
- Rychlé akce úkol/poznámka/myšlenka/projekt/zakázka/faktura; skutečné balance filtry faktur a high/critical filtr úkolů. Datum/čas výpisů v Europe/Prague i při jiném pásmu prohlížeče.
- Společný RecurringForecast respektuje kotvu/pauzy/end; používá jej dashboard i kalendář/ICS, kde se zároveň opravilo dřívější promítání období uvnitř pauzy. Pouhé zobrazení nevytváří invoice/occurrence ani neposouvá cursor.
- Migrace 015 přidala jen podpůrné indexy. Všechny business testy nadále SQLite. Vizuální mobilní kontrola odhalila a opravila zúžené flex panely a dvousloupcové projektové karty na telefonu. Detaily DASHBOARD.md.

## Nově dokončený celek 0.8

- Owner-only provozní přehled v Nastavení a souhrn na dashboardu: poslední běhy/úspěchy cronů, tolerance, failed/stuck/late/never, počáteční grace po opt-in.
- Soukromé metriky vlastní fronty a klientských účtů: stavy, splatný backlog, expirované leases, bez payloadů/tokenů/příjemců.
- CLI system:monitor s flock/execution log, operational_alerts unique owner/key, jeden event/inbox/outbox na incident/generation, uzavření po nápravě a nové oznámení až při opětovném výskytu. Vypnutí zneplatní queued alerty před transportem.
- Bez zapnutí preference se incidenty negenerují; zapnutí neinstaluje scheduler. Úplný výpadek všech cronů/serveru vyžaduje externí dohled. Cílový scheduler zůstává neinstalovaný/neověřený.
- Migrace 014 nasazena na určené MariaDB; nad finálními daty se nevytvářely testovací incidenty a dohled nebyl nástroji zapnutý. Podrobnosti OPERATIONS.md.

## Kontrola peněžních částek podle výslovného požadavku

Read-only audit finální MariaDB přes tools/audit-money.php: původních 10 a nyní všech 15 peněžních sloupců jsou BIGINT; schéma nemá DECIMAL/FLOAT/DOUBLE. CZK částky se ukládají jako celé haléře (123,45 Kč → 12345). Vstupy, výpočty i zobrazení nepoužívají float pro peníze. Našla se hrana dvojího zaokrouhlení množství/slevy; opravena na jediný half-up základ po slevě s přesným podílem/zbytkem bez přetečení. Již vystavené doklady ani PDF se nemění. Velké JSON částky nad 2^53 se přenášejí přesným celočíselným textem. Důkazy a pravidla: MONEY.md; MoneyTest; finální schema audit.

## Nově dokončený celek 0.7

- Cenové položky zakázky s planned/ready/cancelled, volitelným taskem, množstvím/cenou/slevou/DPH, měnou, version a sdíleným InvoiceLine výpočtem.
- Výběr více ready položek do jednoho konceptu, atomické rezervace a historické snapshots, ochrana proti duplicitnímu či překrývajícímu převodu. Měny se nemíchají. Při chybě se nevytvoří částečná faktura.
- Hlavičku zdrojového konceptu lze upravit; řádky/měna/projekt jsou chráněné. Povolené zrušení dokladu uvolní položky a zachová historii. Vydaný PDF archiv zůstává původní.
- Interní plánované/vzniklé náklady v haléřích, oddělené měny a finanční kategorie plán/ready/koncept/vystaveno/platby/zůstatek bez dvojího započítání. Interní ceny/náklady nepronikají do klientského finančního grantu.
- Stránkování položek/nákladů po 50 a mobilní správa; lookup tasků zatím prvních 100. Migrace 013 na určené MariaDB; všechny business testy výhradně SQLite. Podrobnosti PROJECT_FINANCE.md.

## Nově dokončený celek 0.6

- Pozvánky klientům z detailu klienta: inactive/pending účet bez předávání hesla, 72h hash-only token, jednorázově zobrazený link nebo šifrovaná email fronta. Vypnutý email je odmítnut bez částečného účtu.
- Anonymní CSRF formulář nastaví vlastní silné heslo a atomicky aktivuje účet, spotřebuje token, zneplatní staré sessions/resety. GET od poštovního scanneru odkaz nespotřebuje; úspěch používá PRG bez tokenu v aktuální URL. Žádné automatické přidělení zakázek.
- Revokace a nové pozvání s cooldownem, zrušení starých jobs, worker revaliduje aktivitu firmy/vlastníka, pending účet, e-mail, token, ID a expiraci. Přijatý účet nelze znovu převzít pozvánkou.
- Klientský dialog pro úpravu vlastního komentáře, serverové can_edit/author/capability/task scope, version konflikt, zachování kontextu a bez dalšího notifikačního spamu. Časy vytvoření/úpravy v Praze, bezpečný HTML výstup a mobilní kontrola.
- Testy adapterů s reálným PHPMailer MIME a náhradním send, PDF attachment/HTML escaping/UTF-8/SMTPS/STARTTLS/safe failure; push HTTP boundary mock kontroluje RFC3986, Unicode bounds, timeout, retry/permanent HTTP chyby, disabled/endpoint guard. Žádný síťový transport nebyl skutečně spuštěn.
- Migrace 012 nasazena na finální DB; žádné testovací klienty/pozvánky ani zprávy do finální DB nástroje nevytvářely. E2E rate-limit okna jsou izolovaná mezi scénáři ve vlastní SQLite, limiter aplikace zůstává zapnutý. Detaily: INVITATIONS.md.

## Nově dokončený celek 0.5

- Připomínky v detailu úkolu: několik relativních/absolutních plánů, předvolby i vlastní předstih, vlastní čas v Praze, volba email/push, editace a ruční vypnutí. Celodenní termín explicitně 9:00 Praha; předstih ve skutečných minutách. Bez termínu relativní plán čeká.
- Transakční přepočet při změně termínu, zneplatnění neodeslaných jobs při dokončení/zrušení, generation proti stale retry, zachování historie. Znovuotevření obnovuje automaticky potlačené plány, ručně vypnuté zůstávají vypnuté. reminders:process má dávku, časový limit, flock a execution log.
- Nastavení kanálů podle skutečné události (připomínka, overdue úkol/faktura, klientský komentář/požadavek, pravidelná fakturace). Bezpečnostní reset a ruční invoice send mají vlastní pravidla. Preference a technická dostupnost se znovu kontrolují před transportem.
- tasks:check-overdue a invoices:check-overdue s relevantním termínem, částečnými/úplnými platbami, jedním oznámením na termín, atomickým receipt/inbox/outbox a catch-up bez opakovaného spamu. Jsou osobní vlastníkovi, neposílají automaticky upomínku klientovi.
- Worker nově ověřuje klientský grant a viditelnost komentáře/úkolu znovu před odesláním. Staré unscoped client_communication jobs se bezpečně ruší.
- Inbox: serverové hledání, filtry přečtení/stavu, stránkování, hromadné akce s atomickou autorizací, přímé whitelistované odkazy a aktualizace badge. Mobilní ovládání vizuálně zkontrolováno.
- Migrace 009–011 nasazeny na určenou MariaDB. Na finální DB se nadále nevytvářela testovací data a skutečné SMTP/push se neodesílaly. Cron příkazy jsou připravené; jejich instalace na cílovém serveru nebyla provedena. Podrobné chování a limity: REMINDERS.md.

## Nově implementované funkční celky

### Klienti a komunikace

- Přímé vytvoření klientského účtu s bezpečným heslem, aktivace/deaktivace a revokace sessions. Obchodní klient a přihlašovací účet jsou oddělené entity; jeden klient může mít více účtů.
- Explicitní granty k jednotlivým zakázkám: veřejné úkoly, komentáře, požadavky, finanční souhrn, faktury. Volitelný samostatný přístup ke všem fakturám vlastního klienta.
- Samostatné whitelistované DTO. Interní popis zakázky/úkolu je oddělen od textu pro klienta. Úkoly a poznámky jsou standardně interní. Průběh v portálu se počítá pouze ze zveřejněných úkolů.
- Bezpečné anonymní read-only odkazy: hash tokenu, expirace, revokace a rotace, bez financí/poznámek/komentářů.
- Komentáře k zakázce nebo konkrétnímu veřejnému úkolu, interní/klientská viditelnost, editace s version. Interní ani skryté task zprávy se neoznamují klientům.
- Klientské požadavky s approve/reject/convert. Konverze používá transakci a řádkový zámek; nový úkol je bezpečně interní. Inbox a notifikační jobs vznikají transakčně. Klient má i vlastní změnu hesla.

### Faktury a platby

- Samostatná faktura, výběr klienta nebo zakázky, více položek, množství, slevy, DPH, měna a platební údaje. Uživatelské fakturační nastavení je v DB, technická konfigurace a přístupy zůstávají privátní.
- Výpočty pouze přes celá čísla: minor units, množství v tisícinách, sazby v basis points. Vstupy mají limity proti overflow. Podporované měny CZK/EUR/USD (dvě desetinná místa); DPH nyní pouze CZK, sazby 0/12/21. Neplátce nemůže účtovat DPH.
- Editovatelné koncepty, uzamčené vystavení, roční řada owner+year s unikátním číslem a historický snapshot dodavatele/odběratele/položek/banky. Koncept číslo nespotřebuje.
- PDF přes Dompdf, česká diakritika, více stran, rozpad DPH podle sazeb, privátní archiv a kontrola hashů. Platby ani změna klienta již vydané PDF nepřepisují.
- Částečné platby, přeplatky, idempotency key, storno platby s důvodem. Zůstatek je odvozený. Přeplatek jedné faktury nesnižuje dluh jiné. Přehledy oddělují měny.
- Frontové odeslání PDF: worker načte autorizovaný archiv a připojí bytes, žádná veřejná cesta ani synchronní SMTP. Ověřeno mock transportem; skutečný SMTP zůstává vypnutý a neověřený.
- Klientské čtení/PDF vyžaduje konkrétní oprávnění a vlastní obchodní identitu. Do portálu se nepřenášejí interní platební poznámky, storno důvody ani audit.

### Opakované služby

- Den/týden/měsíc/rok a násobky intervalu včetně čtvrtletí/pololetí. Kotva odstraňuje drift 29./30./31. dne a přestupných roků.
- Režimy reminder do inboxu, koncept (výchozí), automatické vystavení. Poslední vyžaduje explicitní povolení u služby i privátní billing.auto_issue_enabled a kompletní údaje.
- UNIQUE occurrence období, snapshot ceny/intervalu, catch-up po výpadku, omezený čas a dávka. Pauzy mají vlastní datumové intervaly; vynechaná období nejsou zpětně účtována. Starší nevyřízená období před pauzou se neztratí.
- CLI billing:process-recurring, zámek, cron execution log a bezpečný last_error ve správě služby. Neexistuje HTTP endpoint pro spouštění cronu.

### Kalendář a ICS

- Odvození existujících úkolů/projektů/školních a zakázkových termínů, splatností faktur a budoucích opakovaných plateb. Samostatné celodenní i časové události.
- Měsíční/týdenní/denní/seznamový pohled, navigace data a filtry zdrojů, editace a zrušení události.
- Více scoped ICS feedů, hash tokenu, rotace a revokace, stabilní UID, SEQUENCE, UTC a správné celodenní výlučné DTEND. Sabre/vobject zajišťuje escapování a folding; výstup ověřen jeho validátorem.
- Události nejsou kopie úkolů. Feed neposílá interní popisy, ceny nebo kontakty. Nginx log rediguje token i v cestě /calendar/feed/TOKEN.ics.

## Ověření této verze

| Kontrola | Skutečný výsledek | Omezení |
|---|---|---|
| PHPUnit | 133 testů, 844 assertions OK | PHP 8.5.7, izolovaná SQLite |
| Chromium E2E | 19 scénářů OK | Izolovaná storage/e2e.sqlite a server 3001 |
| Migrace MariaDB | 001 až 015 nasazeny; opakovaný běh beze změny | Finální DB nebyla použita pro testovací CRUD |
| Composer audit / validate | Bez známých advisories / validní | Stav v okamžiku kontroly |
| Syntaxe a tajemství | PHP/JS kontroly OK, dodané/private secrets nenalezeny ve verzovatelných souborech | Nejde o kompletní penetrační audit |
| PDF | Prohlédnuto všech 5 renderovaných stran včetně DPH/diakritiky/hlaviček | Izolovaná testovací faktura, žádná skutečná faktura vystavena nástroji nad finální DB |
| Reálné doručení / Linux / MySQL souběh | Neprovedeno | Neoznačovat za ověřené |

Testy pokrývají původní auth/CRUD/škola/tagy/konverze a nové A/B izolace, skryté texty/notifikace, grant revocation, deaktivaci sessions, share expiry/rotation, transakční požadavky, přesné výpočty a bounds, snapshoty, řady, platby/idempotenci/storna, PDF a worker attachment, kotvené recurrence/catch-up/pauzy/rollback, agregaci a validaci ICS/DST/UID/folding, a formuláře přes skutečný prohlížeč.

## Navazující práce po lokálním předání

- Nasazení, scheduler, HTTPS/DB TLS, skutečné doručení/ICS odběr a odborná předprodukční účetní akceptace zůstávají podle dohody neprovedené.
- Podporované limity faktur a budoucí/nepovinná rozšíření jsou v LOCAL_ACCEPTANCE/FUTURE_EXTENSIONS. Starý seznam implementačních mezer už neplatí pro0.15.
- Přidávat teprve migraci020, nikdy nepřepisovat001–019. Finální DB neplnit testy. Private WirePusher je zapnutý uživatelem; při testování nad finální DB nespouštět queue:work.

## Navazující celek: bezpečná správa přihlašovací identity

- Profil dovoluje změnit username (3–80 ASCII znaků, lowercase), jméno a e-mail. Změna identity vyžaduje současné heslo, ruší všechny sessions i reset tokeny a vrací na login. Samotné jméno heslo nevyžaduje; UI se po uložení obnoví.
- Kolize se kontrolují přes username i email, včetně historického username podobného e-mailu a neaktivních účtů. Audit obsahuje pouze typ akce, nikoli hesla/adresy. Současný účet se zamyká v transakci; UNIQUE chrání souběžné duplicity.
- Seeder hledá existujícího ownera podle role, takže jeho přejmenování nevytvoří nového vlastníka. Jazyk/zóna jsou transparentně pevné cs/Europe/Prague; osobní přepínání bylo následně výslovně zrušeno uživatelem. Bez nové migrace nebo změny finálních uživatelských dat.
- ProfileTest a profile E2E ověřují validaci, oprávnění, odmítnutí špatného hesla, kolize, revokaci sessions/resetů, opakovaný seed a nové přihlášení. Viz PROFILE.md.

## Nově dokončený celek 0.10

- Uživatelský pokyn 8. 12.: pouze čeština a Europe/Prague. Přepínání není zbývající funkce; původní REQ v tomto bodě nahrazen rozhodnutím uživatele.
- Nastavení výchozích připomínek: opt-in, 1–5 unikátních předstihů 0–525600 minut, inbox + volitelný email/push, optimistic version a owner scope. Uložení v application_settings, bez nové migrace.
- Připomínky vznikají přes ReminderService v téže transakci jako nový úkol; převody poznámek a backlogu i další vytvoření přes WorkspaceService je dědí. Nový editor dovoluje opt-out. Bez termínu waiting, completed/cancelled suppressed, změna termínu využívá generation synchronizaci. Změny předvoleb nepřepisují existující úkoly. Globální preference a technická dostupnost se nadále kontrolují až při doručení.
- Žádné zapnutí předvoleb nebo testovací CRUD na finální DB, žádný skutečný transport. Automatické předvolby zůstávají standardně vypnuté. Scheduler zůstává neinstalovaný.

## Nově dokončený celek 0.11

- UpcomingService: owner upozornění na projekt (idea/planned/active) od 3 dnů před termínem včetně dne termínu; paused/done/cancelled/archived a minulá data se vynechají. Vše podle Prague kalendářního dne.
- Služby: nejbližší budoucí nezpracované období active služby do 7 dnů včetně, sdílený RecurringForecast respektuje anchor/index/pauzy/end. Bez změny cursoru, occurrence nebo faktury; staré dluhy období nejsou touto předběžnou událostí nahrazeny.
- Dva nové typy v nastavení kanálů (default inbox on, email/push off); receipt dedupe na projekt+termín či službu+období/interval, atomický inbox/outbox, keyset batch 100/50 s. Worker před transportem kontroluje aktuální relevanci a preference.
- CLI projects:check-upcoming a billing:check-upcoming mají flock/execution log a jsou zahrnuté do opt-in provozního dohledu s tolerancí 3 h. Nové scheduler řádky v CRON.md nejsou na cílovém serveru instalované. Nové příkazy nad finální DB nebyly spuštěny pro testování.
- Žádná nová migrace, reálné doručení ani testovací doménová data na finální DB. Viz UPCOMING.md.

## Nově dokončený celek 0.12

- Klientské preference v portálu: vlastní inbox/email odděleně pro zprávu k zakázce a odpověď na požadavek; default obě zapnuté zachovává dosavadní chování. Klientský WirePusher není podporován. UI ukazuje skutečnou dostupnost emailu.
- ClientNotificationPreferences: striktní klientský aktivní účet/firma/vlastník, whitelist událostí, version/row lock, izolace podle přihlášeného ID. Stejná notification_preferences tabulka, bez nové migrace. Owner preference jsou oddělené API.
- EventNotifications používá preference při vzniku i bezprostředně před transportem. Vypnuté události mají receipt, bez zpětného replay; starší inbox zůstává. Změna preference nezruší grant/task-visibility guard ani pravidla resetů/pozvánek/ručního invoice send.
- Testy izolovaná SQLite/mock, žádné testovací preference na finální DB ani skutečné zprávy. Podrobnosti CLIENT_NOTIFICATIONS.md.

## Nově dokončený celek 0.13

- Hlavní pracovní seznamy: whitelistované sort title/created_at/updated_at, tasks/projects také due/priority, asc/desc. Stabilní ID tie-break, prázdné termíny poslední oběma směry; bez sort zůstává původní doménové řazení. UI a URL zachovávají filtry při přechodu mezi stránkami, volba 15/30/50/100.
- Validace page/per_page a clamp stránky po změně dat. Kvůli kompatibilitě zůstává horní cap per_page=100 i při požadavku 999. Poznámky pinned/processed včetně hodnoty 0; termíny tasks/projects due_from/due_to včetně, časové tasks překládají Prague hranice do UTC (DST).
- Přehled projektů ukazuje skutečný postup všech nezrušených úkolů, jedním aggregate dotazem pro stránku. Projekt detail nově vrací tasks_meta/notes_meta a odkazy na celé stránkované seznamy, první stovka není vydávána za úplný výsledek.
- CollectionTest (včetně 105 tasků a DST) a collections E2E. Velké lookupy nad 500, plná historie a některé další detaily zůstávají otevřené. Bez nové migrace, reálných zpráv nebo testovacích doménových dat na finální DB. Viz COLLECTIONS.md.

## Rozsah dokončení podle posledního pokynu uživatele

Uživatel 8. 12. 2026 upřesnil: zatím dokončit na localhostu, nasazení domluvit později. Produkční deployment/scheduler/reálný SMTP/WirePusher/externí kalendář a externí serverový dohled se nyní nedělají; neoznačovat je za ověřené. Čeština/Praha zůstávají pevné. Nadále skutečná vzdálená MariaDB pro dev web, automatizované testy jen izolovaná DB.

## Rozpracovaný celek 0.14 — lokální dokončování pokračuje

- LookupService a lookups.js: serverové owner-only hledání/stránkování po 50 a exact IDs do 100, bezpečný DTO id/title; všechny pracovní reference a filtry, faktury, kalendář, komentáře a cenové položky. Zachování vybrané vazby mimo bootstrap 500, průběžné doplnění názvů do aktuální stránky/detailu. Bootstrap zůstává bounded cache, není limitem výběru.
- Dialogy dialogs.js nahrazují všechny prompt/confirm v assets; úprava taxonomy/checklist přes existující paForm, explicitní cancel/escape bezpečné potvrzení odstranění a návrat focus.
- Backlog má bounded 50 detail, page metadata/nav, GET list/item s owner autorizací a filtry; edit/convert samostatně autorizovaný item, i na dalších stránkách. Task/note metadata a odkazy z 0.13 zachovány.
- QueueAdmin: owner safe filtry/status/channel/type, stránky po 25 a history pokusů po 50, bez recipient/payload/token/lease. Retry/cancel zachovává worker guard. UI v Nastavení.
- Logger: application/error/security/cron/delivery denní JSON logy s 14 rotacemi, 0600 na podporovaném FS, context whitelist. Auth/HTTP denial/error a queue/CLI lifecycle napojené, výpadek logu nesmí shodit doručení/HTTP. Log messages jsou technické konstanty, žádné exception message/URL/payload.
- Nové Collection/Lookup/QueueAdmin/Logger a browser lookup/dialog testy; první úplná sada před file logging: 137 PHP / 879 assertions a 21 E2E OK. Další ověření po navazujících změnách nutné. Bez nové migrace. Zbývající lokální audit/údržba a další povinné části se dál doplňují; neoznačovat celý projekt hotový.

## Vyžádaná diagnostika WirePusheru

Uživatel nahlásil PUSH_NETWORK_ERROR. Skutečné PHP/cURL HTTPS na veřejnou úvodní stránku (bez device ID a bez odeslání) reprodukovalo errno60: OpenSSL nedokázalo nalézt důvěryhodného vydavatele. Native Windows CA store přes CURLSSLOPT_NATIVE_CA při zachovaném VERIFY_PEER=true/VERIFY_HOST=2 opravil spojení na HTTP200/errno0. CurlHttpClient zapojuje native CA pouze na Windows a dovoluje technický ca_file override. Transport vrací bezpečné specifické TLS/DNS/timeout/connect kódy, nikdy query URL nebo raw error. system:push-check je read-only diagnostika bez odesílání. Historické failed úlohy se samy nepřepisují/neodesílají. Privátní config nyní má push enabled podle nastavení uživatele; nástroje jej nezapnuly ani nepřepnuly. Živý test zařízení zatím nebyl nástroji odeslán.

## Ověřený stav lokálního rozšíření 0.14 — 8. 12. 2026

- Migrace 016 přidává bezpečný kontext auditu, 017 neměnné úplné opravné doklady a 018 hashované API tokeny. Finální databáze má aplikováno 001–018; testovací doménová data se do ní nevkládala. Další migrace musí začínat 019.
- Audit/history: stránkovaná historie činnosti a bezpečné before/after hodnoty, pouze whitelist stavů/vazeb. Hesla, adresáti, tokeny ani texty zpráv do kontextu nepatří. Portálový inbox znovu kontroluje aktuální granty, viditelnost úkolu/komentáře a stránkuje kurzorem.
- RateLimiter: oddělená pevná okna zápisů, identity, klientských komentářů/požadavků a anonymních API požadavků; 429 s Retry-After. Identifikátory jsou HMAC, testy izolované.
- BackupService a bin/backup.php: AES256 ZIP se samostatným klíčem, konzistentní dump DB + privátní konfigurace + PDF, SHA256 manifest. Obnova pouze do nové prázdné izolované DB a nového adresáře. Praktický test obnovy proběhl na SQLite i lokální MariaDB. Žádná záloha finálních dat se v rámci testů nevytvářela.
- FileMaintenance: dry-run a explicitní --apply, staré orphan PDF/temp soubory, ochrana odkazů z faktur i opravných dokladů, bez rekurze a symlinků.
- Opravné doklady: úplné zrušení vystavené faktury s důvodem/datem, přesná negace původních částek, vlastní neměnný PDF/snapshot, idempotency, původní PDF zůstává stejné. Nezrušené platby blokují operaci. Owner UI, klientský autorizovaný download a šifrovaná fronta pro ruční email. Částečné opravy a refund účetnictví nejsou implementované. Poslední PDF proof znovu vyrenderován a vizuálně zkontrolován na jedné stránce po úpravě českých dat.
- API tokeny: owner + ověření současného hesla, jednorázově zobrazená hodnota, v DB jen SHA256, expirace 1–90 dnů/max20 aktivních, okamžité revoke a invalidace při rotaci session_version. Bearer pouze /api/v1/, v produkci HTTPS; cookie požadavky nadále vyžadují CSRF. API token není klientský portálový účet.
- Prague LocalTime explicitně vybírá první/druhý výskyt podzimní hodiny; jarní neexistující čas odmítá. Úkoly, události a absolutní připomínky používají společný převod.
- Vlastní SVG knihovna ikon; axe automatizované kontroly hlavních stránek a task editoru v light/dark režimu, opravené kontrasty a názvy tlačítek. Automatizovaný průchod neznamená úplný audit přístupnosti.
- Izolovaná MariaDB 11.4.14 běží pouze na 127.0.0.1:33079. tools/mysql-integration.php nikdy nenačítá finální config.php, používá nové jex_test_* schema a mock transporty. Ověřeno souběžné vystavení/číselná řada, dvojí issue, přesně jednou zpracovaných 20 queue jobs, recurrence/cursor, rezervace zdrojové položky a šifrovaná obnova do jex_restore_*.
- Kompletní PHP sada nyní prošla: **149 testů / 997 assertions**. Nový MariaDB běh po migraci 018: všech 13 kontrol OK. Read-only skutečné schema money audit: **16 peněžních BIGINT, žádný DECIMAL/FLOAT**. Composer/npm audit: žádná známá zranitelnost. Celá browser sada se ověřuje samostatně.

Celý původní rozsah není tímto prohlášen za dokončený. Historická procentní matice z 0.13 není aktualizovaným odhadem po těchto přírůstcích. Zbývá individuální akceptace a některé velké portálové seznamy (faktury mají dosud cap200), další režimy oprav/DPH dle upřesnění. Serverové nasazení, scheduler, Linux/FPM/PHP8.3, produkční DB TLS a skutečné doručení jsou odloženy na pozdější dohodu.

Celá Chromium sada dokončena úspěšně: **25/25 E2E** (včetně axe light/dark, opravných dokladů, API tokenů a portálových preferencí).

## Dokončení lokálního celku0.15

Stránky klientského portálu/detailů/pozvánek, řazení faktur, úplná historie služeb, client finance/service overview, entity history, audit důležitých nastavení. Migrace019 doplnila summary/icon projektu a vat_payer klienta. Calendar/form defaults používají pražské datum nezávisle na browser zóně; kalendářová aritmetika je UTC date-only. Task totals/open/overdue agregují všechny úkoly. Backup uzavírá i rozpracovaný unbuffered cursor při IO chybě. Fair ordering recurring podle updated_at zamezuje permanentnímu blokování stovkou selhání; při chybě se aktualizuje čas pokusu. RecurringTest101 services, kompletní PHP154/1051 a MariaDB13 prošly. Kompletní browser28 a finance2 po posledním backend fixu prošly. Žádné skutečné odesílání/deploy, žádné testovací domain rows do finální DB.

Závěrečná kontrola předání9.12.: PHP lint142 souborů a JS syntax18 souborů bez chyb; žádný rozbitý místní Markdown odkaz. Pokrytí tabulky1520 jedinečných ID a existence referenčních cest zkontrolované check-final-review.mjs (to samo nehodnotí správnost funkce). Secret scan254 verzovatelných souborů bez dodaných privátních hodnot, Composer validate/audit a npm audit bez nálezu, system:health-check DB OK/migrace19. Žádné následné změny funkčního kódu po úspěšných regresích.

## Rozpracované finální dokončení0.16 —9.12.2026

Uživatel výslovně požaduje dodělat finální implementaci před nasazením. Probíhá doplnění cizoměnové české DPH, více částečných opravných dokladů a ručního ledgeru skutečných vratek. Nasazení, scheduler a skutečné doručování nadále odložené. Migrace020 přidává24 BIGINT money sloupců v celém schématu (původně16), odstraní jen původní unique invoice_id u correction se zachováním indexu/FK a beze změny původních snapshot/PDF; backfill starých plných oprav do řádkového ledgeru. Před nasazením migrace ověřena izolovaná SQLite i MariaDB s reálným legacy fixture/PDF. Další migrace021.

ExchangeRate: přesný šestimístný kurz CZK za1 jednotku EUR/USD, datum/metoda/volitelná platnost; koncept může čekat na kurz, vystavení jej vyžaduje. DPH v CZK po řádcích v BIGINT/snapshotu. Autoissue s pevně nastaveným kurzem musí mít konec platnosti; mimo platnost se zastaví bez posunu cursoru. Partial credit snižuje konkrétní základ a používá kumulativní daň/kurz originálu; poslední oprava vyrovná zbývající haléř. Více neměnných dokladů a konkrétní correction_id v email queue/PDF routě. Refund ledger je pouze evidence skutečného vrácení, nejde o bankovní převod; zůstatky používají platby minus nestornované vratky a původní částku minus opravy.

Zatím prošlo158 PHP/1089 assertions před přidáním legacy upgrade testu; FinanceAdjustmentsTest5/41; staré billing/corrections/project-finance E2E3/3. MariaDB runner doplněn o upgrade a souběh partial credit/refunds, všechny kontroly prošly (aktuálně19). GUI pro nové větve a jeho nové E2E/PDF vizuální proof se dále ověřují. Staré údaje o nepodporované cizoměnové DPH/partial v předání0.15 jsou historické; finální docs ještě nepřepisovat na hotovo před dokončením nových scénářů.

## Finální lokální dokončení0.16 — 9. 12. 2026

Dokončeny FX/částečné opravy/vratky v owner UI, portálu, API, periodických službách a finančních přehledech. Úplná PHP sada **159 testů/1097 assertions**, Chromium **29/29**, lokální MariaDB **19 kontrol**. Nový test mimo jiné prokázal, že email čekající ve frontě přiloží konkrétní starší opravu i po vystavení novější; transport pouze mock. E2E ověřilo konkrétní klientská PDF a následné odvolání oprávnění, formuláře axe a mobilní šířku.

Vizuálně zkontrolovány všechny 3 nové FX/credit PDF stránky a všech 5 stran rozsáhlého dokladu. Odhalené dělení čísla OD opraveno samostatným řádkem hlavičky, vše znovu vyrenderováno. Archivní PDF se nikdy nepřegenerovávají. Čistý no-dev install do storage/install-proof-74376505fb81: prázdná izolovaná SQLite,20 migrací dvakrát, health a HTTP login200/API401, server zastaven.

Composer validate/audit a npm audit bez nálezu; secret scan262 verzovatelných souborů bez dodaných privátních hodnot,1520 REQ cest/ID konzistentních, žádné rozbité místní Markdown odkazy. Finální DB pouze migrace020 a read-only money audit:24 BIGINT, žádný DECIMAL/FLOAT. Nové scénáře vždy izolované, žádné skutečné SMTP/push, žádný deploy ani scheduler. Aktuální podporovaný rozsah/limity a výsledky jsou LOCAL_ACCEPTANCE a BILLING; staré WIP zápisy výše jsou historie. Další fáze podle uživatele: domluvené nasazení a provozní akceptace.

Závěrečný syntax scan150 PHP/47 JS (včetně nástrojů a browser testů) bez chyb; finální read-only health hlásí DB OK/migrace20.

Mobilní proof finančního detailu znovu po dokončení CSS přechodu navigace:1/1 E2E prošlo, screenshot owner/client vizuálně zkontrolován bez překrytí. Test čeká na skutečnou polohu sidebaru, nikoli pevný timeout.

## Veřejné vydání 1.0.0 — 9. 12. 2026

Na žádost uživatele připraven commit a tag v1.0.0. Z veřejného kódu, testů a dokumentace odstraněna osobní identita, reálné DB/SMTP adresy a lokální uživatelské cesty. Sekce owner v privátní konfiguraci určuje nový seed; existující účet a heslo zůstanou beze změny. CLI změna hesla dohledává owner roli, není vázaná na osobní username. Ukázková konfigurace má neutrální údaje a vypnuté transporty. Obrazové soubory nemají osobní EXIF/text metadata.

Rozšířený secret scan kontroluje skutečné hodnoty z privátní konfigurace bez jejich vypisování, běžné credential patterny i zakázané artefakty; --staged navíc kontroluje přesný Git index. config.php, zadání.txt, storage, databáze, logy, vendor a node_modules nejsou součástí commitu. .gitattributes zachovává přesné byty aplikovaných migrací, protože jejich checksumy nesmí změnit konverze CRLF/LF. Žádné skutečné odesílání/deploy ani změna finálních dat.

Release kontroly po anonymizaci:160 PHP/1101 assertions, MariaDB19 a čistá instalace s20 migracemi prošly. Uvedené logy a skutečné lokální cesty zůstávají pouze v ignorovaném storage. Identita Git autora pro zveřejnění používá noreply adresu.

## Načtení klienta z ARES — po vydání1.0.0

Na výslovnou žádost uživatele přidáno tlačítko Načíst z ARES v editoru nového i existujícího klienta. Název/sídlo/DIČ se předvyplní podle normalizovaného a checksumem ověřeného IČO. Uložení zůstává standardní operace klienta s version; kontakty, typ a vat_payer se nepřepisují. Neaktuální odpověď po změně IČO nebo editoru se nepoužije, během načítání nelze uložit neúplný stav.

Owner-only POST /api/v1/clients/ares se session CSRF/bearer,20/min rate limit, pevnou URL oficiálního ARES a12s timeout. TLS a hostname se ověřují, redirecty vypnuté.404/422/502/503 jsou bezpečné české chyby, upstream těla/exception se uživateli nevypisují. Žádný nový klíč, balíček ani migrace. Při deployi je potřeba aktualizovat Composer autoload kvůli classmap-authoritative. Nasazení provede uživatel; server se touto změnou neupravuje.

AresTest13/32 assertions (vstup/network/owner/chyby/adresy/nesouhlasná identita), cílené ares E2E2/2 včetně uložení a následné editace, kontaktů/DPH, stale guard, CSRF/role a axe/mobile prošly. Kompletní PHP173/1133 assertions prošlo. Samostatný skutečný read-only dotaz do ARES na veřejný státní subjekt potvrdil normalizaci/adresní mapování; automatické testy mají syntetický HttpClient a pouze izolovanou SQLite. Skutečné údaje subjektu se nikam neukládaly.

Závěrečná regrese ARES: celá Chromium sada31/31 (2,2min), včetně stávajících modulů; syntax kontrola změněných PHP/JS a všech1520 REQ cest/ID prošla. Žádné rozbité místní Markdown odkazy. Přesný Git index kontrolován proti privátním hodnotám a credential patternům bez nálezu. Žádné změny konfigurace/serveru/finální DB, žádná skutečná notifikace.
