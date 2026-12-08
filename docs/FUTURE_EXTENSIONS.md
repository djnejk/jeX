# Připravená rozšíření mimo aktuální funkce

REQ-05-021: AuthService odděluje ověření hesla (attempt) a vydání session (startSession). Budoucí MFA vloží mezi ně challenge službu: krátkodobý hashovaný nonce v samostatné challenge tabulce, omezené pokusy, jednorázová spotřeba a teprve poté plná session. TOTP secret musí být šifrovaný odděleným klíčem, recovery kódy jen hashované. Současný session_version dovolí odvolat sessions při změně MFA. MFA samotné není součástí tohoto vydání; nepřidáváme nefunkční přepínač.

REQ-18-049: CalendarService už poskytuje jednu autorizovanou projekci událostí se stabilními identifikátory. Budoucí Google adapter využije tuto službu, samostatné OAuth consent/token úložiště se šifrováním a worker pro synchronizaci; nebude vytvářet druhé úkoly ani vlastní kopii fakturační logiky. ICS je současná funkční integrace. Přímý Google API adapter nyní není implementovaný.

REQ-29-029: PWA může přidat web manifest s existujícími PNG ikonami a start_url=/dashboard. Service worker smí cachovat jen verzované veřejné assets, nikoli API, HTML přihlášeného uživatele, PDF nebo tokenové URL; současné odpovědi jsou no-store. Obnovení session se bude řešit online, včetně odvolání. Plné offline změny by potřebovaly conflict/version protokol a nejsou součástí zadání. Android může používat existující /api/v1 a krátkodobé odvolatelné API tokeny, bez duplicitní business logiky.

Jediný jazyk tohoto vydání je čeština a jediná prezentační zóna Europe/Prague podle uživatele. Nepřidává se výběr jiného jazyka/zóny. Základní slovník a Schema drží sdílené popisky; české modulové texty zůstávají u svých rozhraní. Kompletní překladový katalog pro další jazyky se v tomto rozsahu nezavádí.

Volitelná QR platba (REQ-17-062), další měnové/daňové režimy, částečné opravné doklady a bankovní importy nejsou skryté nefunkční volby. Podporovaný rozsah faktur: CZK s/bez DPH a EUR/USD bez DPH; úplné opravné doklady a storna chybných plateb. Před produkčním účetním používáním zůstává požadovaná odborná kontrola.
