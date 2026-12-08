# Profil vlastníka

Nastavení dovoluje upravit celé jméno, uživatelské jméno a email. Změna přihlašovacích údajů vyžaduje současné heslo a odhlásí všechna zařízení. Nové username má 3–80 ASCII znaků, začíná písmenem/číslicí a dále dovoluje tečku, podtržítko a pomlčku. Normalizuje se na malá písmena. Email se také normalizuje. Nejde o ověřování přístupu do schránky.

Server ověřuje owner/CSRF, zamyká aktuální účet v transakci, kontroluje kolize obou login identifikátorů i na neaktivních účtech. UNIQUE konflikt se překládá na 409. Změna identity zvýší session_version, smaže sessions a password_reset_tokens, zapíše obecný audit bez citlivého payloadu. Samotné jméno zachová přihlášení. Při chybě se vše vrátí zpět. Seeder používá existující první owner účet, takže změna username nezaloží duplicitního vlastníka.

ProfileTest ověřuje validaci/role/kolize/heslo/odvolání sessions a resetů/seed. profile.spec.js mění username, ověřuje chybné heslo, odhlášení a přihlášení novým jménem a poté fixture obnoví. Vše pouze SQLite. Jazyk a časová zóna jsou zřetelně pevné čeština/Europe/Prague; osobní přepínání se podle pokynu uživatele nepožaduje. Nevyžaduje DB migraci.

Rozhodnutí uživatele 8. 12. 2026 nahrazuje starší plán: aplikace zůstává pouze česky v Europe/Prague; osobní přepínání se nepožaduje.
