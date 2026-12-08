# Upozornění před termínem (0.11)

Projekt: otevřený idea/planned/active, termín od dneška do 3 kalendářních dnů včetně, Europe/Prague. Pozastavené a uzavřené projekty se vynechají. CLI projects:check-upcoming.

Služba: nejbližší budoucí nezpracované období active služby od dneška do 7 dnů včetně. RecurringForecast respektuje anchor, next_index, pauzy a end_date. Neupozorňuje na staré nespracované období před dneškem; pravidelná fakturace/catch-up mají vlastní processor. Neprovádí fakturaci, nevytváří occurrence a neposouvá cursor. CLI billing:check-upcoming. Odkaz vede na zakázku, kde se služba spravuje.

Obě události patří pouze vlastníkovi, neposílají upomínku klientovi. Nastavení kanálů dovoluje vypnout inbox i externí kanály; default inbox on, email/push off. Receipt se zaznamená i při všech kanálech off, pozdější zapnutí nedohání již posouzenou událost. Projekt je deduplikován podle ID/termínu, služba podle ID/období/anchor/intervalu. Návrat ke stejnému termínu nespamuje. Nový termín či období je nová událost. Historický inbox se nepřepisuje.

Řádkový zámek doménové entity + notification_events UNIQUE + atomický inbox/outbox. Keyset scan přechází přes dříve zaznamenané události; nejvýše 100 nových v běhu, 50 s, další běh pokračuje. MySQL souběh dosud neověřen. Před transportem se znovu kontroluje vlastník, preference a aktuální relevance: dokončení/změna termínu/pozastavení/zpracování období/konec okna zneplatní starý job. Již zahájený síťový přenos nelze odvolat.

Příkazy mají flock a cron_execution_logs, opt-in provozní monitor toleranci 3 h. Scheduler podle CRON.md zatím neinstalován. Žádný nový HTTP trigger nebo migrace. Testy pouze SQLite/mock; finální DB nedostala testovací události ani skutečné zprávy. UpcomingTest a upcoming.spec.js.
