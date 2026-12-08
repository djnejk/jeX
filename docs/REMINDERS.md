# Připomínky a upozornění — 0.5

## Připomínky úkolu

Owner může v detailu úkolu vytvořit nejvýše 50 připomínek. Typ relative má offset_minutes 0–525600; předvolby 0, 60, 1440 a 4320. Typ absolute má vlastní absolute_local v Europe/Prague. Server odmítá neexistující čas při jarní změně času. Podzimní dvojznačnost má stejnou deterministickou volbu PHP jako úkoly/kalendář; výběr offsetu v UI zbývá.

Přesný termín je due_at v UTC. Celodenní due_date má pro připomínku explicitně zvolených 09:00 Europe/Prague. Předstih jsou skutečné minuty (24 hodin, nikoli kalendářní den); přes změnu DST se tedy místní hodina může lišit. Bez termínu je relativní připomínka waiting. Absolutní čas na termínu úkolu nezávisí. Lze zadat minulost; cron ji doručí při nejbližším běhu, aby fungovalo zotavení po výpadku.

WorkspaceService ve stejné transakci po změně úkolu synchronizuje plán. Posun termínu přepočte relativní připomínky, smazání termínu je pozastaví. Done/cancelled zruší neodeslané připomínky včetně rezervovaných jobs. Znovuotevření úkolu je znovu naplánuje; ručně vypnutá připomínka zůstává vypnutá. Uložení formuláře připomínky je explicitní nové naplánování, i když původní zpráva již odešla. Dřívější inbox a sent jobs se nemažou.

Generation odděluje jednotlivé plány, version chrání formulář proti přepsání souběžnou změnou. Při zneplatnění plánu se pending/retry/processing jobs označí cancelled a odebere lease. Worker před transportem ověří vlastníka, aktivitu, stav úkolu, termín, generation i aktuální kanály; používá aktuální název a adresu vlastníka. Ruční retry staré generation se bezpečně zruší. Fyzicky již zahájený SMTP/HTTPS přenos nelze odvolat; souběh změny během samotného přenosu a exactly-once doručení nelze garantovat.

reminders:process vytváří inbox a případné email/push jobs atomicky s dispatched stavem. Inbox je povinný; email/push vyžadují souhlas na připomínce, povolení události v nastavení a technicky zapnutý kanál v config.php. Vypnutý technický kanál se nezapíná formulářem ani později zpětně neodesílá. Stav dispatched znamená předání inboxu/frontě, nikoli potvrzení skutečného externího doručení. Maximálně 100 připomínek / přibližně 50 sekund na CLI běh; další běh pokračuje. Zámky se berou v pořadí task → reminder/jobs.

## Úkoly a faktury po termínu

tasks:check-overdue: přesný termín je překročen až po due_at; celodenní úkol po skončení dne v Praze. Done/cancelled se ignorují. invoices:check-overdue: pouze issued, splatnost před dneškem v Praze a kladný zůstatek po nestornovaných platbách. Koncept, storno, plně uhrazený nebo přeplacený doklad upozornění nevytvoří.

notification_events má UNIQUE(user_id,event_key). Událost zahrnuje ID a hash termínu; opakovaný cron a návrat ke stejnému starému termínu nespamují. Posun na jiný překročený termín je nová událost. Záznam události vzniká i při všech vypnutých kanálech, takže pozdější zapnutí nevyvolá záplavu historických upozornění. Storno platby obnoví relevanci existujícího upozornění, ale neposílá ho podruhé pro stejnou splatnost. Historické inbox zprávy nejsou automaticky přepisovány stavem úkolu/platby.

Oba příkazy zpracují nejvýše 100 nových událostí / přibližně 50 sekund a přes keyset scan přeskočí již oznámené záznamy. Worker před externím doručením znovu ověří termín a relevanci. Upozornění jsou osobní vlastníkovi, nikdy automatická upomínka klientovi.

## Nastavení kanálů

NotificationPreferences nabízí pouze skutečně implementované zdroje: připomínka, overdue úkol/faktura, komentář/požadavek klienta a vytvoření/připomenutí pravidelné fakturace. Každý má vlastní inbox/email/push. U připomínky je inbox povinný. Preference jsou owner-only s verzí; klientské zprávy nemohou odesílat na osobní WirePusher vlastníka. Reset hesla, testovací zpráva a ručně vyžádané odeslání faktury mají samostatná pravidla a preference je nemohou potlačit.

EventNotifications zajišťuje atomický receipt/inbox/outbox a dedupe. Před odesláním znovu čte preference a aktivitu příjemce. U klienta ověřuje aktuální grant, obchodní identitu, viditelnost komentáře a úkolu; deaktivace nebo odebrání přístupu ruší neodeslanou zprávu. Technické SMTP/WirePusher jsou stále vypnuté. Doručení ověřeno mock Transport, nikoli skutečnou sítí.

## Inbox

InboxService má serverové hledání, filtr open/resolved/archived a read/unread, stránkování 25 (max. 100), hromadné read/unread/resolve/reopen/archive do 100 ID. Autorizuje celou dávku před změnou; cizí či neexistující ID vrátí chybu a nemění žádnou zprávu. UI má výběr celé stránky, přímé whitelistované odkazy na související záznam a aktualizuje badge nepřečtených otevřených zpráv. Jednotlivé akce zůstávají dostupné.

## Ověření a limity

ReminderTest, NotificationPreferencesTest, OverdueTest, InboxTest a rozšířený PortalTest používají výhradně SQLite. Chromium ověřuje formuláře a skutečný průchod izolovaným cronem do inboxu přes tools/test-run-cron.php. Tento testovací nástroj nenačítá config.php, neumí odesílat ani přijmout libovolnou DB cestu. Produkční CLI příkazy nebyly nad finální DB spuštěny pro testování.

Neověřeno: multiprocesová MariaDB, SMTP/HTTPS transport na síti, instalace crontabu na cílovém Linuxu. Výchozí připomínky, blížící se termín projektu, upcoming fakturace před obdobím, cron liveness alerty a klientské preference zatím chybí.

## Výchozí připomínky (0.10)

V Nastavení lze opt-in nastavit až pět různých relativních předstihů 0–525600 minut a email/push. Inbox zůstává vždy. Bez termínu čekají. Celodenní termín znamená 09:00 Praha, předstih jsou skutečné minuty i přes DST. Na novém úkolu lze odškrtnout Použít výchozí připomínky. Nastavení se ukládá s version v application_settings; API a owner izolace viz API.md. Vytvoření úkolu a připomínek je atomické, včetně konverzí přes WorkspaceService. Změna nebo vypnutí předvoleb nemění již vytvořené plány; ty se upravují v detailu úkolu. Kanály nadále respektují globální preference i konfiguraci před transportem. Standardně je automatické přidávání vypnuté. Bez nové migrace.
