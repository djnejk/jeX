# Rozhodnutí

- ADR-001: Lehký modulární monolit podle zadání; žádný velký framework ani build SPA. Business služby jsou použitelné API i šablonami.
- ADR-002: Bezpečný lokální vývoj používá samostatnou SQLite databázi, produkce výhradně MySQL/MariaDB. Oba dialekty mají integrační ověření oddělené.
- ADR-003: Nepoužít vzdálené přístupy během vývoje. Žádná tajemství v verzovaných souborech. config.php je privátní; config.example.php má prázdná tajemství.
- ADR-004: Nevytvářet nefunkční tlačítka. Dokud modul není implementován, uvést jej v plánu, nikoli předstírat hotové UI.
- ADR-005: Rychlá myšlenka je poznámka se systémovou kategorií. Backlog a checklist mají odlišné modely.
- ADR-006: Sdílené základní entity neznamenají sdílený přístup: owner-only backoffice, klientské projekce whitelistem a explicitní grant.
- ADR-007: Cílová finanční logika vyžaduje samostatné ověření českých účetních pravidel před produkcí.

## Upřesnění podle implementace 8. 12. 2026

- ADR-003 je překonáno výslovným pokynem uživatele: budovat DB přímo na db.example.com. První read-only inventura zjistila prázdnou databázi jex, nikoli jeX. Byly aplikovány pouze nové migrace a owner seeder. Automatické testy nad finální DB nadále zakázané.
- ADR-008: SQLite zůstává izolovaný testovací dialekt a E2E fixture; vývojový web už používá vzdálenou MariaDB. Shoda souběhu obou dialektů se nesmí předpokládat.
- ADR-009: Markdown přes league/commonmark 2.10 se zapnutým html_input=escape, allow_unsafe_links=false, limity vnoření a delimiterů. HTTP aplikace nikdy nevykonává HTML z poznámky. Ověřeno testy uloženého XSS.
- ADR-010: Fronta implementována dříve kvůli resetu hesla; citlivý payload přes sodium secretbox, klíč v config.php. Skutečné SMTP/push je při vývoji vypnuté; UI testovací akce vypnutý kanál transparentně odmítne.
- ADR-011: Všechny známé projektové/úkolové stavy mohou být explicitně zvoleny a opětovně otevřeny. Přechod do done nastaví completed_at serverem; přechod ven jej smaže. Zrušené úkoly se nezapočítávají do postupu. Archivace projektu nemaže úkoly ani jejich termíny. Změna typu/kontextu projektu s úkoly je odmítnuta.
- ADR-012: Základní entity se zatím nemažou přes API, archivují se. Checklist lze odstranit; u tagů se kaskádově mažou pouze vztahy. Použitá kategorie a systémová rychlá myšlenka jsou chráněny.

## Rozšíření 0.4

- ADR-013: Business transakce se skládají přes PDO savepointy. Konverze požadavku a pravidelná fakturace tedy reuse služby, bez druhé kopie task/invoice logiky.
- ADR-014: Klientské projekce whitelistem, oddělený client_description a explicitní public flags. Průběh ukazuje pouze viditelné úkoly, aby počet skryté práce neunikal.
- ADR-015: Invoice minor units + fixed-point quantity/rates. Neplátce je výchozí. Vydání zamyká roční číselnou řadu a neměnný snapshot/PDF; platba je vlastní ledger se stornem. Cizoměnová DPH a opravné doklady nejsou předstírány.
- ADR-016: Recurrence se počítá z kotvy a indexu, pauzy mají datumové intervaly. Výchozí draft, auto-issue jen s globálním i lokálním povolením. End date omezuje nové starty; bez automatického prorata.
- ADR-017: ICS přes sabre/vobject; default UID/DTSTAMP/CALSCALE se přepisují, nepřidávají podruhé. Validátor i stabilita UID jsou v testech. Token v cestě je redigován v Nginx logu.
- ADR-018: BCrypt hesla mají horní limit 72 bajtů a minimálně 14 znaků pro nová bezpečná hesla; předchází tichému zkrácení. Výjimka test pouze pro owner development seeder. Login i klientská změna zachovávají význam mezer.

## Rozšíření 0.5

- ADR-019: Celodenní termín pro připomínky znamená 09:00 Europe/Prague; předstih jsou skutečné minuty. Absolutní připomínka nezávisí na termínu. Generation ruší staré outbox jobs; znovuotevření obnovuje automaticky potlačené plány, nikoli ručně vypnuté.
- ADR-020: notification_events deduplikuje událost i při vypnutých kanálech. Overdue upozornění vzniká jednou na entitu a termín; změna na jiný termín je nový cyklus, návrat ke stejnému nespamuje. Historický inbox se nepřepisuje.
- ADR-021: Preference vlastníka ovlivňují pouze skutečné události, nikoli vyžádaný reset hesla nebo ruční invoice send. Připomínka vždy zůstává v inboxu; externí kanály vyžadují souhlas na připomínce i globální preferenci. Před transportem se znovu kontroluje relevance/preference/client scope. Již zahájený síťový přenos nelze odvolat.


## Rozšíření 0.6

- ADR-022: Pozvaný účet má oddělený pending onboarding a active=0, náhodné neznámé heslo. Aktivuje se pouze přijetím hash-only 72h tokenu, bez implicitních grantů. Alternativní link režim zachovává použitelný postup při disabled SMTP.
- ADR-023: Nová pozvánka revokuje předchozí, při aktivaci se zvyšuje session_version a ruší sessions/resety. GET nikdy nespotřebuje token; POST má CSRF/heslo/IP limit a následné PRG. Fyzicky zahájenou zprávu nelze odvolat, revokovaný odkaz již nefunguje.
- ADR-024: PHPMailer factory a HttpClient boundary dovolují smysluplné adapter testy bez sítě. Mock MIME/HTTP není důkaz skutečné SMTP/TLS/provider kompatibility. E2E scénáře izolují svá rate-limit okna, produkční pravidla se kvůli počtu testů nezvyšují.

## Rozšíření 0.7

- ADR-025: Výslovný pokyn uživatele: peníze ukládat v celých haléřích. Potvrzeno skutečným schema auditem 15 BIGINT. Základ po množství a slevě zaokrouhlit jednou; quotient/remainder brání overflow. Staré vydané snapshoty se nikdy nepřepočítávají.
- ADR-026: billing_items.current_invoice_id je aktuální rezervace; allocations udržují historii/snapshot. Vznik konceptu a rezervace jsou jedna transakce. Void podle dosavadních pravidel rezervaci uvolní, nedělá kopii výnosu do dalšího ledgeru.
- ADR-027: Plán, nevyfakturováno, koncept, vystaveno a skutečné platby jsou oddělené kategorie; měny se nesčítají. Interní náklady/plány se nesdílí klientovi. Velké *_minor v JSON mohou být celočíselný text kvůli JS 2^53 přesnosti.

## Rozšíření 0.8

- ADR-028: Monitoring je owner opt-in s grace od aktivace a incident generation/dedupe/resolve. UI čte read-only stav; incidenty mění jen CLI. Při úplném zastavení procesorů nelze spoléhat na stejný cron pro fyzické odeslání alarmu; nutný externí dohled.
- ADR-029: Procento je zaokrouhlený technický odhad podle 180 ručně normalizovaných kontrol: implemented=1, partial=0.5, pending/unverified=0. Nejde o časový odhad, individuální uzavření všech 1520 odrážek ani produkční readiness. Výpočet reprodukuje implementation-progress.mjs; stav samotný neposuzuje algoritmicky.

## Rozšíření 0.9

- ADR-030: Dashboard jsou bounded read-only doménové projekce, nikoli kopie práce. Owner scope, UTC/Prague datumové hranice a otevřené stavy; konkrétní faktury jen ze skutečného issued ledgeru. Čísla neodvozovat z cenových plánů.
- ADR-031: RecurringForecast sdílí kotvenou projekci pauz/end mezi dashboardem a kalendářem/ICS. Read nesmí generovat faktury/occurrences ani posouvat cursor. Skok k indexu po pauze zamezuje procházení tisíců dnů.

- ADR-032: Změna přihlašovací identity ownera vyžaduje současné heslo a revokuje všechny sessions/reset tokeny; samotné zobrazované jméno nikoli. Login namespace nesmí kolidovat napříč email/username. Seeder identifikuje existujícího ownera rolí, ne měnitelným username.

- ADR-033: Výslovný pokyn uživatele ruší přepínání jazyka a pásma: pouze čeština/Europe/Prague.
- ADR-034: Výchozí připomínky jsou opt-in snapshot pouze při vytvoření úkolu, nikoli dědičná živá vazba. Změna předvoleb neovlivní existující plány; per-task opt-out a standardní ReminderService lifecycle.

- ADR-035: Upcoming jsou osobní owner události s pevnými kalendářními okny 3 dny projekt / 7 dnů služba, včetně dne termínu. Receipt dedupe není opakovaná denní upomínka. U služeb pouze read-only forecast, bez fakturace. Worker revaliduje aktuální relevanci a kanály; po skončení okna se neodesílá staré oznámení.

- ADR-036: Klientské preference mají dva typy (zpráva/odpověď na požadavek), inbox/email, default true pro kompatibilitu. Push false. Uložení pouze pro vlastní aktivní klientský účet, version, existující tabulka. Preference se revalidují před transportem společně s granty/viditelností. Receipt zabraňuje replay po opětovném zapnutí.

- ADR-037: SQL řazení pouze z whitelistu, stabilní ID tie-break; termíny null-last oběma směry. Page clamp na poslední stránku, per_page cap 100 zachovává předchozí kontrakt. Datumové filtry jsou včetně a přesné časy mají Prague/UTC hranice. Projekt progress se agreguje nad všemi úkoly, nikoli viditelnou stránkou.

- ADR-038: Uživatel odložil serverové nasazení na pozdější domluvu; nyní dokončit localhost. Produkční kontroly se nesmí předstírat.
- ADR-039: Bounded bootstrap je cache, nikoliv limit výběru. Lookups mají explicitní whitelistované routy (Router obecné parametry dovoluje pouze numerické ID), owner scope, page/search/exact IDs a nikdy neposkytují celé entity.
- ADR-040: Fronta a backlog mají bounded stránky a samostatný autorizovaný detail; dialogy bez native prompt/confirm. File logging whitelistuje bezpečný context, konstantní message, oddělené rotace a best-effort zápis.

- ADR-041: Záloha používá jiný klíč než aplikace, ZIP AES256 a hash manifest; obnova nikdy nepřepisuje aktivní databázi ani konfiguraci. MySQL cíl musí být izolovaný a prázdný, DDL při neúspěchu může v izolovaném cíli zanechat částečnou obnovu.
- ADR-042: Víceprocesové integrační testy běží pouze na loopback MariaDB v jex_test_* schématech s privátním sandbox markerem. Skutečné transporty jsou nahrazené mocky.
- ADR-043: Opravný doklad podporuje úplnou negaci původního vystaveného snapshotu, bez nového výpočtu cen. Původní archiv se nemění, refundace musí být vyřešeny před opravou. Částečné daňové opravy nejsou předstírané.
- ADR-044: Owner API token je random256bit secret uložený pouze jako SHA256; omezená životnost a session_version invalidace. Bearer se přijímá jen pro API, v produkci HTTPS; nemíchá se s fallback cookie identitou.
- ADR-045: PUSH_NETWORK_ERROR na tomto localhostu vznikal cURL errno60. Windows native CA zachovává plné ověření TLS. Diagnostika veřejné homepage není důkaz doručení zařízení; historické failed jobs se automaticky neposílají.

- ADR-046: Portálové seznamy a detailové sekce mají samostatné bounded stránky; filtrování/autorizace je v SQL před LIMIT. Průběh je aggregate všech viditelných úkolů, nikoli stránky. Task chooser má samostatný client-scoped endpoint.
- ADR-047: Doplnění podle skutečné finální kontroly: REQ-10-009/015 krátký popis/ikona, REQ-10-057 count po termínu, REQ-14-027/030 klientské služby/finance a REQ-27-015 audit nastavení. Migrace019 je restartovatelná, další020.
- ADR-048: Uživatelský český rozsah nemá přepínání nebo kompletní další překladový katalog. Základní sdílené popisky zůstávají ve Schema/cs slovníku; modulové české texty jsou u rozhraní. Nepřidávat budoucí jazyk jako nefunkční UI.
- ADR-049: Celková historická matice zahrnuje i odloženou produkci a širší ověření; nesmí se zaměnit za lokální funkční akceptaci. Nepovinné QR, Android/offline a budoucí integrace nejsou povinnými chybějícími moduly. Omezení skutečně podporovaných finančních režimů zůstávají výslovná.

- ADR-050: Recurring dávky řadí kandidáty podle updated_at/next_bill_on/id a po neúspěšném pokusu updated_at také posunou. Tím opakovaná chyba první stovky neblokuje jiné splatné služby navždy. Periodické kurzory ani neměnná cena se při chybě neposouvají; regression101 services a souběžná MariaDB ověřené.

- ADR-051 (nahrazuje limit ADR-043): Více záporných částečných/úplných oprav, původní sazba/kurz a kumulativní integer zaokrouhlení; poslední oprava vyrovná původní zbytek. Parent lock + samostatný ledger chrání proti souběžnému přečerpání. Platby neblokují opravný doklad, ale vytvářejí explicitní povinnost vrátit přeplatek.
- ADR-052: Vratka je evidence uskutečněného pohybu, nikoli bankovní integrace. Platby/vratky mají oddělené nezměnitelné částky a storno; všechny přehledy používají efektivní cenu a čisté přijetí, po měnách. Originální snapshot/PDF se nikdy nepřepisuje.
- ADR-053: Česká daň z EUR/USD se ukládá v haléřích CZK, kurz v integer miliontinách. Kurz/datum/zdroj dodá owner; automatická opakovaná fakturace vyžaduje bounded platnost a při expiraci zastaví dané období. Žádné skryté dosazení současného kurzu. Migrace020 je aplikovaná, další021.

- ADR-054: ARES lookup je owner-only serverový POST s CSRF a omezením20/min, pevná HTTPS URL a12s timeout. Pouze doplní editovatelný formulář, klient se ukládá standardní cestou až po kontrole uživatelem. DIČ není důkaz plátcovství; kontakty/plátcovství/typ klienta se nepřepisují. Neaktuální odpověď po změně IČO nebo editoru se zahodí. Bez DB migrace, nových klíčů nebo produkčního deploye.
