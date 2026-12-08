# Notifikace

Cílová událost vytváří inbox a jobs ve stejné DB transakci. Dedupe event+recipient+channel je unikátní. Osobní a klientské kanály oddělené. Bezpečnostní reset má vlastní povinný kanál.

PHPMailer přes Composer, TLS ověřování zapnuté, UTF-8 a textová alternativa. WirePusher přes HTTPS, RFC3986 encoding, timeout, bez URL v logu. Mock transport v testech. Testovací tlačítka pouze enqueue.

Stavy pending/processing/retry/sent/failed/cancelled. Lease token chrání dokončení cizím workerem. Timeout je kratší než lease; heartbeat pro dlouhé operace. Retry 60/300/900/3600/21600 sekund. Trvalé validační chyby bez retry, dočasné síťové s retry. Pád po doručení před potvrzením může způsobit opakované fyzické doručení; exactly-once externě nelze slíbit. Administrace nesmí ukazovat payload ani tokeny.

## Implementace a konfigurace

QueueService, Transport, SmtpTransport, WirePusherTransport v src/Notifications. CLI queue:work jako jediné volá send. Config smtp/wirepusher enabled je nyní false; vyplnit host/port/auth/password/from/reply_to a wirepusher id pouze privátně. SMTP používá PHPMailer přes Composer, UTF-8, textovou i HTML alternativu, timeout a TLS ověřování. Push sestavuje RFC3986 query, neukládá celou URL do logu, omezuje obsah na lokální bezpečný limit; skutečné limity poskytovatele a response kontrakt se ještě musí ověřit.

Testovací tlačítka v nastavení pouze enqueue a respektují enabled. Reset token expirovaný před zpracováním není odeslán. Queue list neobsahuje payload. Retry/cancel respektuje stav. Terminální selhání vytvoří deduplikovaný inbox záznam. Výsledky mock testů: QueueTest. PHPMailer MIME/send boundary a WirePusher HTTP boundary jsou od 0.6 ověřené mock testy TransportTest; skutečný cURL/TLS a doručení ověřené nejsou. Žádné skutečné zprávy nebyly odeslány. Preference skutečných owner událostí a task reminders jsou implementované v 0.5; klientské pozvánky jsou implementované v 0.6, klientské preference zbývají. Invoice přílohy již zpracovává worker podle rozšíření 0.4.

Zdroje návrhu adapterů: [PHPMailer](https://github.com/PHPMailer/PHPMailer), [WirePusher](https://wirepusher.com/). PHP Markdown bezpečnost podle [CommonMark security](https://commonmark.thephpleague.com/2.x/security/).

## Nové transakční zdroje

Klientské komentáře/požadavky vytvářejí inbox a při zapnuté konfiguraci outgoing jobs ve stejné transakci. Interní nebo neviditelné task komentáře klientům neodcházejí. Invoice email job obsahuje ID archivu, nikoliv path ani veřejnou přílohu; worker před předáním PHPMaileru ověří vlastníka/stav/hash a připojí bytes. Mock transport ověřuje PDF attachment bez skutečného doručení. Recurring koncept/reminder vytvoří deduplikovaný inbox záznam. Owner per-event kanály jsou implementované v 0.5; klientské individuální preference zbývají.


## Implementace 0.5

ReminderService, NotificationPreferences, EventNotifications, OverdueService a InboxService doplňují generation, atomický receipt/inbox/outbox, per-event kanály a kontrolu relevance před transportem. Klientský grant a viditelnost se znovu ověřují těsně před doručením. Legacy client_communication bez entity scope se ruší. Podrobný kontrakt a limity viz REMINDERS.md. Již zahájený síťový přenos nelze odvolat. SMTP/Push stále vypnuté; ověřen pouze mock Transport.

## Adaptéry a pozvánky 0.6

SmtpTransport má injectable PHPMailer factory; test sestavuje skutečnou MIME zprávu (preSend), ale nenavazuje SMTP spojení. WirePusherTransport používá HttpClient/CurlHttpClient; test nahrazuje HTTP boundary a ověřuje URL/encoding/timeout/error classification. Skutečné provider-specific 200/error tělo a TLS spojení zůstávají neověřené. client_invitation má vlastní revalidaci tokenu/příjemce/účtu před transportem a není potlačitelná osobní event preferencí. Výchozí privátní transporty zůstávají disabled.

## Provozní alerty 0.8

system_alert vždy do inboxu a podle owner preference do outboxu, po jednom na incident/generation. Worker ověřuje owner/active generation a opt-in, vyřešené nebo vypnuté incidenty se zruší. Dohled není důkaz externího doručení; transporty jsou stále privátně disabled. Detaily OPERATIONS.md.

## Aktuální konfigurace a důkazy 0.15

Dřívější zmínky o vypnutém push a chybějících klientských preferencích jsou historické. Klientské preference jsou implementované a otestované; private WirePusher enabled nyní nastavil uživatel. TLS na Windows je opravené a read-only homepageHTTP200 ověřené; viz WIREPUSHER.md. SMTP/push skutečné doručení na zařízení nástroje neprovedly. Worker se nad finálními daty při automatizovaných testech nesmí spouštět. Mock transporty a místní MariaDB multiprocess scénáře prošly; fyzické exactly-once doručení se neslibuje.
