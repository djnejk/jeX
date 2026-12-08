# Kalendář a ICS

CalendarService agreguje existující termíny úkolů, projektů, školních/zakázkových kontextů, splatností faktur, budoucích opakovaných služeb a samostatných událostí. Úkoly se nekopírují do calendar_events. Čisté datum je DATE a výlučný DTEND následujícího dne; časové události jsou v UTC a vstup se převádí z Europe/Prague. Neexistující místní čas při jarní změně je odmítnut. Při podzimní nejednoznačnosti se použije deterministická volba PHP timezone databáze; explicitní výběr offsetu je navazující UX práce.

ICS generuje prověřená knihovna sabre/vobject. UID je stabilní HMAC z vlastníka/zdroje/ID a app klíče, SEQUENCE odpovídá verzi a DTSTAMP poslední změně. Odchozí text neobsahuje interní popisy, ceny ani kontaktní údaje; názvy a termíny jsou záměrný obsah feedu. Zrušené události se exportují jako CANCELLED; neuhrazené faktury se po úhradě ruší v kalendáři, nikoliv v účetnictví. Samostatná událost se nemaže, ale ruší, aby mohla být exportována její aktualizace.

Feed patří pouze ownerovi a má whitelist zdrojů tasks/projects/school/orders/billing/events. Bezpečný 32bytový token je v DB pouze jako SHA-256, lze jej rotovat/revokovat; raw URL se ukáže jednou. /calendar/feed/TOKEN.ics nemá session požadavek. Nginx log musí cestu feedu redigovat podle deploy/nginx-http.conf. Feed nelze získat klientským účtem. Revokace zastaví další načítání, neodstraní kopie již uložené externím kalendářem.

UI žádá nejvýše roční rozsah, export zahrnuje jeden rok zpět a jeden dopředu. Limit 5000 událostí brání neomezené odpovědi. Budoucí opakované termíny se počítají z kotvy bez driftu, nikoliv generováním dalších finančních záznamů. Externí kalendář si určuje interval obnovy; změny se nemusí projevit okamžitě. Přímá integrace Google Calendar API není implementována.
