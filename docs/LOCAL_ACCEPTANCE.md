# Veřejné vydání 1.0.0 — jeX by DjDevs.eu

Předání 9. 12. 2026; kontrolní běhy 8.–9. 12. Aplikace běží na http://localhost:3000. Český rozsah a Europe/Prague podle uživatele; nasazení na server se domluví později. Web používá uživatelem určenou MariaDB jex na db.example.com, automatizované scénáře vždy vlastní izolovanou SQLite nebo lokální MariaDB. Finální DB dostala pouze schválené migrace001–020, nikoli testovací doménové záznamy. Další migrace021.

## Co je v lokálním předání ověřené

Autentizace/profil/sessions/reset a role, společné úkoly/checklisty/projekty/backlog, poznámky/Markdown/tagy/konverze, škola, klienti/zakázky a jejich finance, granty/pozvánky/portál/sdílení/komunikace, inbox, faktury/PDF/platby/částečné i úplné opravy/vratky/cizoměnové české DPH, opakované služby, kalendář/ICS, preference a připomínky, fronta/retry/lease, CLI procesory/provozní přehled, audit/historie, rate limity, backup/restore a úklid archivů. Konkrétní rozsah testů je dohledatelný v testovacích souborech a FINAL_REVIEW, nikoli jen v tomto výčtu.

Starší záznamy jsou dosažitelné stránkami nebo odkazem na celý seznam. Faktury v portálu se filtrují podle oprávnění/zakázky před LIMIT, historie účtování a pozvánek nemá skrytý cap100/200. Postup projektů se počítá ze všech relevantních úkolů. Hledání referencí funguje i mimo500 položek bootstrapu. Termíny a výchozí data formulářů zůstávají pražské při jiném pásmu prohlížeče. Selhávající stovka opakovaných služeb nezablokuje další služby: pokus aktualizuje pořadí dalších zpracování; samostatný regresní test101 služeb prošel.

## Skutečné výsledky

| Kontrola | Výsledek | Reprodukce/důkaz |
|---|---|---|
| Úplná PHP sada | **160 testů /1101 assertions**, OK | php vendor/bin/phpunit; storage/phpunit-release.log |
| Úplná Chromium sada | **29/29**, OK | npm run test:e2e; storage/e2e-release.log |
| FX/opravy/vratky po ustálení mobilní navigace | **1/1 E2E**, OK | storage/e2e-adjustments-mobile-final.log |
| MariaDB11.4.14 na127.0.0.1:33079 | **19 kontrol**, OK | php tools/mysql-integration.php; storage/mysql-release.log |
| Souběh MariaDB | čísla unikátní, stejná issue jednou,20 mock jobs bez dvojího zpracování, recurrence/cursor a rezervace jednou | mysql-integration.php |
| Záloha/obnova | AES256 ZIP + manifest/config/PDF a SQLite i MariaDB restore | BackupTest; mysql-integration.php |
| Čistá lokální instalace | no-dev Composer, prázdnáSQLite,20 migrací dvakrát, seed/health/login200/API401 | pwsh -NoProfile -File tools/test-clean-install.ps1; clean-install-release.log |
| Peníze ve finální DB | **24 BIGINT money sloupců**, žádný DECIMAL/FLOAT | php tools/audit-money.php (read-only) |
| Přístupnost | axe hlavní stránky/editor light/dark a nové FX/credit dialogy bez nalezených WCAG2A/AA/2.1A/AA porušení, klávesnicové E2E | accessibility.spec.js; accessibility-report.json |
| HTTP bezpečnost | CSRF/origin/role/bearer,401/403/404/413/419, hlavičky/cookies, SQL payload | security.spec.js + doménové testy |
| Dependency/secret/lint | bez audit nálezů a dodaných privátních hodnot ve262 verzovatelných souborech; 150 PHP/47 JS včetně testů bez syntax chyb;0 rozbitých místních Markdown odkazů | závěrečný běh v PROGRESS |
| WirePusher síť | veřejná homepage HTTP200/errno0 s ověřeným TLS, bez device ID/zprávy | php bin/console.php system:push-check |

PHP běží na Windows8.5.7; databázové testy navíc skutečná lokální MariaDB11.4.14. Výsledky nejsou přenášené z produkce. Logy/proof adresáře jsou ignorované a soukromé. Čistý install proof obsahuje pouze novou vývojovou konfiguraci, nikdy skutečný config.php. Testovací server3002 po sobě skončil.

## Co není produkčně ověřené nebo je záměrný limit

- Cílový Linux/PHP8.3/Nginx/FPM, HTTPS/DB TLS, instalace scheduleru a vnějšího dohledu: podle uživatele později.
- Skutečné SMTP doručení, push na zařízení a odběr veřejného ICS externím kalendářem: zatím neprovedeno. Nespouštět hromadně finální queue jako test; příprava a worker jsou lokálně ověřené mockem.
- Faktury podporují CZK/EUR/USD s českou DPH i bez DPH. U cizí měny plátce zadává platný kurz, datum a zdroj; doklad zachová daň v CZK. Částečné i úplné snížení ceny a skutečné vratky mají oddělené neměnné záznamy. Vratka neprovádí bankovní převod. Zvláštní režimy/reverse-charge nejsou automatizované. Před produkčním účetním používáním zůstává odborná kontrola dle REQ-17-045; technické testy ji nenahrazují.
- QR platba je výslovně volitelná a není implementovaná. Android/plný offline, MFA, přímá Google API integrace a další jazyky nejsou funkce tohoto vydání; návrhy viz FUTURE_EXTENSIONS.md. Žádné nefunkční přepínače nebo uploady.
- Automatické a interní kontroly nejsou nezávislá penetrační nebo WCAG certifikace ani záruka absence všech chyb.

Širší normalizovaná matice včetně provozních a rozšířených kontrol nyní dává172,5/180=95,8 %, orientačně95 %. Není to zbývající procento programování ani tvrzení o produkční připravenosti. Každé původní ID má stav/důkaz/omezení ve FINAL_REVIEW.md. Další domluvená fáze je nasazení a provozní akceptace, nikoli opětovné implementování už ověřených místních modulů.

## Doplnění finální kontroly0.16

Výše uvedené výsledky jsou znovu spuštěné úplné sady po dokončení. MariaDB důkaz: storage/mysql-release.log (19 kontrol včetně souběžných oprav/vratek a legacy upgrade). Nové finance E2E je součástí úplných29. Čistý install proof: storage/install-proof-74376505fb81. PDF: všechny3 stránky finance-proof a5 stran pdf-review/multipage prohlédnuté po renderu; opravené dělení čísla OD. Automatizované testy zůstaly izolované od finálních dat a skutečných transportů.

Matice CAP-12-10 nyní přesně pojmenovává podporované měny a české DPH; starší neurčitý název všechny režimy neslibuje světové daňové režimy. Bodový přírůstek je půl bodu; zbytek otevřených kontrol tvoří nasazení/živé služby a širší audit. Lokální implementace tohoto vydání je uzavřená, navazuje domluvená provozní fáze.

## Veřejné vydání1.0.0

Znovu ověřeny celé sady po anonymizaci a zavedení privátně konfigurovatelné identity ownera:160 PHP/1101 assertions a29 Chromium; MariaDB19, čistá no-dev instalace s20 migracemi. Nový test prokazuje přihlášení konfigurovaným ownerem a zachování existujícího účtu/hesla při opakovaném seedu. Veřejné příklady jsou syntetické, bez reálných DB/SMTP adres a osobních identit. Aktuální release logy v tabulce jsou privátní/ignorované, do veřejného Gitu nejdou. Rozsah a odložené provozní kroky se číslem verze nemění.
