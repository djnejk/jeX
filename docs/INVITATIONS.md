# Klientské pozvánky — 0.6

## Životní cyklus

V detailu obchodního klienta lze vedle přímých přihlašovacích údajů vytvořit pozvánku: celé jméno, unikátní username a e-mail, způsob link/email. Pozvaný uživatel má role=client, active=0, client_users.onboarding_status=pending a neznámé náhodné heslo. Běžný přepínač ho neaktivuje. Pozvánka nikdy sama nepřidělí projektový ani fakturační grant. Owner může oprávnění připravit předem, ale dokud účet není aktivní, klient data nezíská.

Token má 32 náhodných bytů (64 hex), DB ukládá pouze SHA-256. Platí 72 hodin. Link režim ukáže raw URL jednou, v seznamu ani auditu ji nelze obnovit. Email režim vrátí pouze ID/stav; raw token je jen v šifrovaném queue payloadu a pracovní paměti. Při vypnutém SMTP je email požadavek odmítnut před vytvořením účtu. Link režim zůstává funkční bez SMTP. Credentials se nikdy nepřepisují v administraci nastavení kanálů.

GET /accept-invitation?token=... pouze zobrazí jméno/username a formulář; ani opakovaný GET od poštovního scanneru odkaz nespotřebuje. POST vyžaduje CSRF, shodná hesla a validní token; heslo má alespoň 14 znaků a nejvýše 72 bajtů, mezery zůstávají významné, NUL je zakázán. Přijetí pod zámky aktivuje účet, nastaví heslo, zvýší session_version, vymaže staré sessions/reset tokeny a označí pozvánku used_at. Další přijetí je odmítnuté. Žádné automatické přihlášení. PRG přesměrování /invitation-accepted odstraní token z aktuální URL a brání opakovanému odeslání formuláře.

Platnost kontroluje současnou obchodní identitu/vlastnictví, aktivního klienta i vlastníka, pending stav, neaktivní účet a shodu cílového e-mailu. Archivace firmy, deaktivace účtu, použití, revokace a expiry link zneplatní. Deaktivace revokuje dosud pending pozvánky a jejich neodeslané jobs.

Owner může pozvánku zneplatnit nebo vytvořit novou (nejdříve minutu po poslední). Nová pozvánka pro stejný pending účet revokuje všechny staré nepoužité odkazy a ruší pending/retry/processing jobs. U aktivovaného účtu se používá běžná obnova hesla. Historie se nemaže. Revokace je dostupná i u archivovaného klienta; nové pozvání archivované firmy není povolené.

## Fronta, oprávnění a limity

Vytvoření účtu, vazby, pozvánky, auditu a email jobu je jedna transakce. Worker typ client_invitation těsně před transportem znovu kontroluje token hash, ID, příjemce, stav firmy/účtu/vlastníka a expiraci. Ručně opakovaný zneplatněný job se zruší. Technicky vypnutý SMTP se neobchází. Pozvánka má samostatná bezpečnostní pravidla mimo osobní per-event preference. Již zahájený síťový přenos nelze odvolat; odkaz je však po revokaci nepoužitelný.

Přijetí má IP rate limit 20 pokusů za 15 minut, HMAC klíč v login_attempts. Neplatný token nevypisuje cílový účet. Token se neloguje, payload nevrací API a query chybí v deployment access logu. Preview endpoint nemá vlastní IP limiter (neuhodnutelný token); obecný reverse-proxy rate limit/zátěžový audit zbývá. Pozvánky drží historii; finální dlouhodobá retence není uzavřena.

## Komentáře v portálu

Server vrací can_edit podle aktuálního can_comment a autorství. Klient vidí tlačítko pouze u vlastních viditelných komentářů. Dialog posílá body/version; zachovává autora, původní úkol a viditelnost. Backend znovu kontroluje grant, task visibility a autorství, i když by klient ručně odeslal cizí ID. Konflikt version nezahodí rozepsaný text. Úprava nevytváří další inbox/outbox; verze >1 zobrazuje čas úpravy v Praze. HTML je escapované.

## Ověření

InvitationTest ověřuje hash-only token, inactive/pending účet, one-use, expiraci, revokaci/rotaci/cooldown, rate limit, ownership, disabled SMTP bez částečného účtu, rollback, worker mock, stale retry a zneplatnění archivací/deaktivací. PortalTest ověřuje editaci mezi dvěma účty stejného klienta, capability revocation a nezmnožení inboxu. Chromium invitations scénář projde správou, disabled email, přijetím hesla, přihlášením, vlastním komentářem, bezpečným HTML výstupem a opakovaným použitím odkazu. Mobilní portál vizuálně zkontrolován.

Všechny testy jsou izolované SQLite; na finální DB pouze migrace 012 a read-only health-check. Skutečné doručení, víceprocesová MariaDB a cílový Linux/TLS nadále neověřené. SMTP/WirePusher zůstávají vypnuté.

## Historie0.15

Owner seznam pozvánek má data/meta po50 s page/per_page a zachovává email_enabled. UI stránkuje samostatným invitations_page. Test105 historických pozvánek ověřil třetí stránku, dostupnost nejstaršího záznamu a absenci raw/hash tokenů v DTO. Owner/client scope, jednorázovost a revokace zůstávají stejné. Skutečné doručení emailu odložené.
