# Bezpečnost a oprávnění

## Provozní nastavení

- Zveřejňujte pouze public/, používejte HTTPS a secure session cookies.
- config.php, storage, databázové exporty a klíče uchovávejte mimo document root a Git. Webový proces potřebuje zápis pouze do pracovních adresářů a session úložiště.
- Produkční hesla mají alespoň 14 znaků a nejvýše 72 bajtů. Vývojový účet s dočasným heslem nepoužívejte v produkci.
- Zálohujte konfiguraci i aplikační klíč. Jeho neplánovaná změna může znepřístupnit šifrované zprávy a změnit identifikátory kalendářového exportu.

## Role a sdílení

Vlastník spravuje svá interní data a klientské přístupy. Klient používá samostatný portál, který vyžaduje aktivní účet, odpovídajícího obchodního klienta a oprávnění k zakázce. Samostatně lze povolit faktury celého klienta.

Přístup k úkolům, komunikaci, požadavkům, finančnímu přehledu a fakturám se řídí granty. Interní texty a náklady se do klientských projekcí nezahrnují. Veřejné sdílení poskytuje omezený read-only pohled bez financí, poznámek a komunikace. Oprávnění se ověřují i u PDF, historie, vyhledávání a čekajících oznámení.

Cizí nebo nepřístupný záznam vrací 404. Přesun úkolu či poznámky do jiného kontextu ruší původní klientskou viditelnost. Historické vazby zakázky s komunikací nebo fakturací chrání backend před změnou obchodní identity.

## Přihlášení a tokeny

Hesla používají password_hash/password_verify. Relace se obnovuje po přihlášení; změna hesla revokuje přihlášení a reset tokeny. Změna přihlašovací identity vyžaduje současné heslo. Rate limiting chrání přihlašování i další citlivé operace.

Resetovací odkazy, pozvánky, sdílení a ICS používají náhodné tokeny uložené v databázi jako hash. Mají odpovídající expiraci nebo možnost revokace. Tokenové URL nezveřejňujte ani nezapisujte do běžných access logů.

API token vlastníka se ukazuje jen při vytvoření, v databázi zůstává hash. Má omezenou platnost a lze jej zrušit. Bearer autentizace je určena pro API přes HTTPS a nemíchá se s fallback session identitou.

## Vstupy a výstupy

Session mutace vyžadují CSRF token a ověřují Origin. SQL používá parametrizované dotazy a whitelisty pro dynamické řazení. HTML výstupy se escapují; Markdown blokuje nebezpečné HTML a URI. CSP, nosniff a zákaz rámování omezují práci s aktivním obsahem.

PDF generátor nemá povolené vzdálené zdroje, PHP ani JavaScript. Archivní PDF a snapshoty se ověřují kontrolními součty. Fronta šifruje citlivé payloady a nevrací je v administrativních přehledech. Chybové odpovědi a logy používají bezpečný kontext bez hesel, přístupových hlaviček nebo tokenů.

ARES je dostupný jen vlastníkovi, přes pevnou HTTPS adresu s timeoutem a limitem požadavků. Nepřijímá libovolnou URL a z odpovědi vybírá pouze adresářová pole.

## Údržba zabezpečení

Při změně závislostí používejte composer audit a npm audit. Před publikací kontrolujte obsah Gitu pomocí tools/check-secrets.mjs; konfigurace, logy, exporty i osobní údaje musí zůstat soukromé. Testy provozujte s oddělenými daty a nahrazenými síťovými transporty, viz [TESTING](TESTING.md).
