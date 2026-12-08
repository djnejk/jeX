# Dashboard — 0.9

## Zdroje a přístup

DashboardService sestavuje owner-only GET /api/v1/dashboard přímo z doménových tabulek. Nevytváří události, faktury ani kopie úkolů a nemění recurrence cursor. Původní stats/tasks/upcoming/projects/notes/activity zůstávají v kontraktu; přibývají specializované projekce. Klient dostává 403. Každý dotaz filtruje vlastníka, kontextové joiny úkolů/předmětů kontrolují stejnou identitu.

- Dnešní úkoly: otevřené, celodenní datum dnes nebo přesný UTC čas v dnešním dni Europe/Prague. Done/cancelled nejsou v pracovních přehledech.
- Nadcházející úkoly: po dnešním dni, aby se neopakovaly v dnešním panelu. Samostatně overdue, high/critical a in_progress.
- Projektové skupiny personal/school/order: planned/active/paused, nejvýše tři v každé; postup z agregovaného count/done bez N+1 dotazu pro každý projekt.
- Školní termíny: úkoly i školní projekty v aktivním předmětu a aktivním období, dnešek + dalších 13 kalendářních dní. Přesné časové termíny pouze od aktuálního okamžiku. Nejvýše osm se skutečným předmětem/obdobím a odkazem.
- Poslední komentáře: pouze autoři role=client na vlastních projektech, nejvýše šest, body max. 280 znaků, bez owner interní konverzace. Historický komentář nezmizí deaktivací autora. Odkaz /projects/ID#comment-ID načte a posune skutečnou komunikaci do pohledu.
- Inbox: počet nepřečtených otevřených zpráv a odkaz na odpovídající filtr.
- Neuhrazené faktury: pouze issued a kladný zůstatek po nestornovaných platbách, nejvýše osm podle splatnosti. Z nich samostatný overdue pohled. Draft/void/plně zaplacené/přeplacené se nezobrazují. Jen název odběratele, žádný celý adresní snapshot. Celé haléře a měny zachovány.
- Recurring: nejbližší nevyřízené přípustné období každé aktivní služby do 14denního horizontu, poté prvních osm podle data. Zohledněny pauzy a end_date, dřívější splatný cursor označen jako čekající na zpracování. Částka služby je základ bez DPH / cena neplátce; nevytváří příslib vystavené faktury nebo přijaté platby.

## Navigace a ovládání

Rychlé akce: úkol, poznámka, rychlá myšlenka, soukromý projekt, zakázka a faktura. Zakázka otevře existující editor rovnou s type=order; nadále potřebuje vybraného obchodního klienta. Faktura používá stejnou InvoiceService/editor cestu jako zbytek aplikace.

Linky na faktury používají funkční balance=unpaid/overdue filtr, který lze změnit/zrušit v seznamu. High/critical úkoly používají priority=high (pouze otevřené), s viditelnou volbou v priority selectu. Dashboard task projekce nese jméno kontextu, takže při více než 500 bootstrap lookupech neukazuje omylem „Osobní úkol“.

Zobrazení přesných časů je explicitně Europe/Prague i v prohlížeči v jiném pásmu. Samotné datum se nekonvertuje do předchozího/následujícího dne. Uživatelská volba osobní zóny/jazyka nadále není implementovaná.

## Sdílený recurring forecast

RecurringForecast + Recurrence::indexOnOrAfter počítají z kotvy a nevyřízeného indexu. Přeskakují celé pauzy bez iterace přes tisíce dní, respektují výlučný konec pauzy i poslední dovolené startovací datum. Používají je dashboard a kalendář/ICS; původní kalendářová projekce pauzy nekontrolovala a nyní je opravená. Výhled nikdy nezapisuje occurrence ani neposouvá next_index.

## Ověření a limity

DashboardTest: Prague midnight, uzavřené úkoly, high/critical filtr, školní kontext/archivace, všechny projektové skupiny, owner/client izolace, zkrácení komentářů, přesné částečné platby a filtrování paid/draft/void, recurring pause/end a nulové vedlejší zápisy. CalendarTest doplněn o Jan31/pause/end projekci. Chromium dashboard scénář ověřuje reálný klientský komentář, školu, 9981 haléřů zůstatku, recurring, quick akce a comment anchor; prohlížeč je v America/New_York a přesný školní čas zůstává 09:15 v Praze.

Migrace 015 přidává podpůrné indexy due_at/comments/project deadlines bez doménových změn. Finální DB dostala pouze tuto migraci a read-only kontroly. Business scénáře zůstávají v izolované SQLite. Přehledy mají výše uvedené limity a odkazy do plných modulů; velké legacy detail lookupy a samostatná MySQL performance/concurrency akceptace zůstávají otevřené.
