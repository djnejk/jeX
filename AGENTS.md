# Instrukce pro práci na jeX by DjDevs.eu

Čti docs/PROGRESS.md, docs/CHECKLIST.md a docs/DECISIONS.md před změnami. Řiď se zadání.txt, pokud je lokálně dostupné, a docs/REQUIREMENTS.md.

PHP >=8.3, strict_types, Composer PSR-4, PDO prepared statements, oddělené služby a HTTP. Produkce MySQL/MariaDB. Veškeré webové routy přes public/index.php. Čeština v UI, angličtina v kódu.

Peníze ukládej výhradně jako celé nejmenší měnové jednotky (CZK haléře) v BIGINT, nikdy FLOAT/DOUBLE/DECIMAL koruny. Používej Decimal/InvoiceLine, přesné textové vstupy a integer half-up; žádné výpočty peněz přes float. Vydané snapshoty/PDF se zpětně nepřepočítávají. Pravidla a skutečný audit: docs/MONEY.md.

Neukládej tajemství do Gitu ani logů. config.php a zadání.txt nejsou verzovány. Žádné produkční DB operace nebo skutečné notifikace v testech. Žádné uživatelské uploady. Autorizace a CSRF na serveru.

Dokončení vyžaduje funkční UI, validaci, oprávnění a úspěšné relevantní testy. Nikdy nepředstírej data nebo hotové moduly. Aktualizuj dokumentaci a checklist; neověřenou položku ponech otevřenou. Při limitu relace udrž konzistentní celek a přesně popiš pokračování.

Výslovné rozhodnutí uživatele 8. 12. 2026: aplikace bude pouze česky a s časovou zónou Europe/Prague. Přepínání jazyka ani osobního pásma neimplementovat a neuvádět jako zbývající požadavek.

Poslední upřesnění uživatele: dokončit nyní na localhostu; nasazení na server a skutečný provoz domluvit později. Produkční nasazení/scheduler/živé transporty nepovažovat za hotové ani je nyní nezapínat.

Aktuální lokální předání0.16: docs/LOCAL_ACCEPTANCE.md a FINAL_REVIEW.md. PHP159/1097, Chromium29/29, MariaDB19, čistý no-dev install prošly. Migrace001–020, další021; staré checksumy neměnit. Technický odhad širší matice95 % zahrnuje odložené provozní/rozšířené kontroly, není produkční readiness. Nově nalezené chyby opravovat s relevantní regresí.

WirePusher je v privátní konfiguraci zapnutý uživatelem. Při testování nad finální DB nespouštěj hromadně queue:work. system:push-check je read-only bez device ID a bez odesílání. Skutečné doručení zůstává neověřené. Produkční nasazení a scheduler až podle další domluvy; lokální MariaDB sandbox je dostupný. Automatizované testy nikdy nesmějí číst skutečný config.php nebo plnit finální DB.

Aktuální předání0.16: viz LOCAL_ACCEPTANCE a závěr PROGRESS. Migrace020 je aplikovaná, další021. FX/částečné opravy/vratky jsou hotové v UI/API a prošly izolovanými PHP/MariaDB/E2E i vizuální kontrolou PDF. Finální DB nemá testovací doménové záznamy. Staré zápisy0.15 jsou historické; platí aktuální BILLING.md. Nasazení a živé doručení zůstávají další fází podle uživatele.

Veřejné vydání1.0.0: skutečná identita/servery jsou pouze v privátním config.php a existující DB. Ve veřejném seederu konfigurace owner s neutrálními příklady. Před publikací spouštěj node tools/check-secrets.mjs --staged; neposílej ignorované artefakty. Migrace mají v .gitattributes -text kvůli byte checksumům. Vydání nezapíná deployment/živé transporty.

Finální release PHP kontrola1.0:160 testů/1101 assertions; MariaDB19 a nový no-dev install prošly. Staré počty u0.16 jsou historické.
