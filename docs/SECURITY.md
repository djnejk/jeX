# Bezpečnost

Hrozby: SQLi, uložené XSS, CSRF, IDOR, session fixation, brute force, únik tokenů do feedu/logu, souběžná dvojí fakturace a krádež queue payloadu.

PDO prepared statements, native prepares MySQL. Výstup vždy HTML escape; poznámky zpočátku bezpečný plain text, budoucí rich text přes ověřený sanitizer. CSRF token random_bytes a hash_equals. Session strict mode, HttpOnly, SameSite=Lax, Secure pod HTTPS; regenerace po loginu. Hesla password_hash/password_verify.

Každá služba ověřuje owner_id nebo explicitní grant. Klient nemá backoffice přístup. CSP self, frame-ancestors none, nosniff, Referrer-Policy. Žádné debug výpisy v produkci. Request size omezen v Nginx i PHP. Chyby mají korelační ID; žádné výpisy SQL a credentials.

Tokeny 32 náhodných bytů, pouze hash v DB, expirace a revokace. Citlivý queue payload přes sodium secretbox a privátní klíč. Reset spotřebovat atomicky, změna hesla revokuje ostatní sessions. Rate limiting podle HMAC identifikátoru/IP a globální limit.

Composer audit při změně závislostí. Logy mimo public, povolené kontextové klíče, retence a rotace. Žádné skutečné odesílání v testech.

## Ověřený současný rozsah a mezery

Backoffice je pouze owner; client je odmítnut před vyhledáním interních dat. Testy pokrývají cizí owner_id, cross-owner FK, CSRF, Origin, stale update, injection a uložené XSS. Notes Markdown má escape HTML, zakázané nebezpečné URI a parser limity. Queue payload se nevrací API a je šifrovaný; DB ukládá jen hash reset tokenu. Referrer-Policy je strict-origin: zachová Origin pro formuláře a neodesílá cestu ani query reset tokenu v Referer. Nginx log_format jex_safe vynechává query stringy (tokeny), referer i auth hlavičky.

Dosud neověřené: cílový Linux/FPM/Nginx, PHP 8.3 runtime, TLS spojení s hostovanou DB, skutečný SMTP a WirePusher, multi-process queue a úplný penetrační/a11y audit. Mobilní bearer tokeny neexistují; klientské projekce byly doplněny v 0.4 a jsou pod samostatnou politikou portálu. Neoznačovat systém jako produkčně auditovaný. Aplikační souborový log používá Monolog rotaci 14 dní; security audit je samostatná DB tabulka. Oddělené souborové cron/error/security/delivery kanály zbývají.

## Doplňující ověření 0.4

Nově testovány client A/B izolace všech projektových DTO, skryté texty a veřejné task notifikace, read-only share, neuhodnutelné/revokovatelné tokeny, klientské PDF a interní payment notes. PDF engine nemá PHP/JavaScript ani remote loading; HTML položky se escapují, archiv musí odpovídat snapshot/PDF SHA-256. ICS tokeny v URL cestě se redigují v Nginx map. Feed nepřenáší popisy/ceny/kontakty. Hasher limit 72 bajtů brání BCrypt truncation.

Zůstávají limity: nebyl proveden MySQL multi-process test, skutečný SMTP/WirePusher, Linux/FPM audit ani kompletní role/endpoint penetrační průchod. Klientské mutace zatím nemají zvláštní per-action rate limiter a anonymní feeds nemají zátěžový cache mechanismus; řešit při stabilizaci. Cizoměnová DPH, opravné doklady a QR nejsou implementovány.


## Ověření 0.5

Připomínky a preference jsou owner-only s CSRF a version. Zrušení invaliduje generation a neodeslané jobs včetně leases; worker odmítne stale retry. Event jobs znovu čtou aktivitu/preference a klientský grant/task visibility. Legacy jobs bez scope se bezpečně ruší. Bulk inbox nejprve autorizuje všechna ID a při chybném ID vrací celou transakci. Href inboxu používá whitelist interních cest. Zůstává neodvolatelný přenos již zahájený před souběžnou změnou a neověřený MariaDB souběh.

## Ověření 0.6

Pozvánky jsou one-use SHA-256 token, 72h, encrypted outbox; náhodné počáteční heslo se nikomu neukazuje. Pending účet nelze aktivovat běžným přepínačem. Worker a POST znovu ověřují současnou obchodní identitu/vlastnictví/e-mail/aktivitu/stav/token. Přijetí ruší staré sessions/resety, IP limit 20/15min, heslo 14 znaků až 72 bajtů a CSRF. GET scanner token nespotřebuje. Raw link není v owner listu/auditu/API queue. Token v query je chráněný současným no-store/referrer/log postupem, PRG ho odstraní z aktuální URL po přijetí. Zůstává neověřený víceprocesový MySQL souběh, skutečný provider/TLS a obecný proxy rate-limit. INVITATIONS.md má přesné limity.

## Finance 0.7

Billing item/cost endpoints jsou owner-only + CSRF; reference tasku musí patřit stejné zakázce. Zdrojový výběr kontroluje každé ID/version a transakčně se rezervuje. Částečně cizí/stale výběr nesmí vytvořit částečný koncept. Náklady a neveřejné cenové plány nejsou součástí žádného client DTO ani finance grantu. Vydané snapshoty/PDF zůstávají neměnné i po opravě výpočetní hrany. Souběžné MySQL ověření vztahů, rezervací a pohybů kontextu zbývá; neoznačovat za produkční audit.

## Dohled 0.8

Operations API je owner-only; queue metriky zahrnují pouze vlastní a vlastní klientské účty. Nikdy payload, lease token, příjemce ani transport credentials. Konfigurace CSRF + version + owner lock. Incident/outbox vznikají transakčně a worker opakuje kontrolu opt-in/active/generation. Nástroje nezapnuly dohled ani negenerovaly incidenty nad finálními daty. Úplný vnější dohled a souběžná MariaDB akceptace zbývají.

## Dashboard 0.9

Owner-only service i route, owner-filtered joiny, klient 403. Dashboard nevrací kompletní customer snapshoty a zkracuje comment preview; owner vidí pouze komentáře vlastních zakázek. Recurring výhled je read-only. Všechny nové odkazy a hodnoty jsou serverově sestavené a v UI escapované. Data pro testy vznikají výhradně v oddělené SQLite.

Změna owner email/username vyžaduje současné heslo. Transakce zamyká účet, revokuje sessions a reset tokeny, loguje pouze profile.updated; odpověď vrací na login. Nejde o ověření vlastnictví nové e-mailové schránky. Jazyk/zóna jsou stále pevné.

Rozhodnutí uživatele 8. 12. 2026 nahrazuje starší plán: aplikace zůstává pouze česky v Europe/Prague; osobní přepínání se nepožaduje.

Klientské preference 0.12 se vždy vztahují k přihlášenému klientovi, ignorují cizí user_id, ověřují aktivní účet/firma/vlastník a mají vlastní event whitelist. Owner endpointy zůstávají owner-only. Před transportem se vedle preference nadále revalidují granty a viditelnost tasku. Vypnutí neodvolá již zahájený transport ani nemaže historický inbox.

## Lokální bezpečnostní kontrola0.15

Owner API tokeny jsou random256bit s hash-only úložištěm, challenge heslem, expiry1–90d, max20, revoke a session_version invalidací. Bearer jen/api/v1 a v produkci HTTPS; neplatná Bearer hlavička se nepřepne na cookie účet. Cookie mutace nadále CSRF/origin. HTTP security E2E ověřuje i velikost requestu, bezpečné chyby/hlavičky a nepřístupnost config/storage/vendor. Akční RateLimiter používá HMAC identifikátory a Retry-After. Audit důležitých nastavení je whitelist bez adres/hesel/bankovních údajů; historie se filtruje i entity_id.

Nový client overview má owner guard, finanční součty po měnách z issued/nevrácených plateb a scoped paged služby. Portálový inbox znovu ověřuje granty/viditelnost. Všechny stránky/focus komentáře/client task lookup znovu autorizují data před SQL LIMIT; count metadata jsou stejně scoped. FileMaintenance neprochází rekurzivně ani symlinky a chrání originální i opravná PDF. Šifrovaná obnova se zkouší pouze v izolovaném cíli, nikdy nepřepisuje aktivní config.

Skutečná lokální MariaDB concurrency/restore a čistý no-dev install prošly. WirePusher TLS je opravené bez vypnutí verifikace, homepage200 není potvrzením zprávy na telefonu. Žádné skutečné SMTP/push testy, externí pentest ani cílový Linux provoz nebyly provedené; nasazení odložené uživatelem.
