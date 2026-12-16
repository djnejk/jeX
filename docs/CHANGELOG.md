# Změny

## dev

- Evidence registračních značek s volitelnou fotkou a náhledy z MyCDN po přihlášení.

- Editor poznámek má širší dialog, větší plochu pro psaní a akce u spodního okraje.

- Vložení ze schránky zachovává podporované formátování, nadpisy a seznamy.

- Editor poznámek používá Summernote Lite s českou lištou, číslovanými seznamy a historií úprav. Složky se zobrazují vedle sebe a podle šířky se zalamují.

- Editor poznámek v dialogu bez obnovení stránky. Podporuje tučné písmo, kurzívu, podtržení, nadpisy a odrážky.

- Složky a karty poznámek, nezařazené poznámky a rychlé myšlenky s frontou na Přehledu.

## Nový základ

- Profil v horní části levého menu, odhlášení jako tlačítko v horní liště.

- Jednoduché přihlášení se značkou a formulářem, bez dekorativních hvězdiček a reklamních sloganů.

- Zachované rozvržení, přihlášení vlastníka a všech 12 položek navigace.
- Názvy neimplementovaných sekcí označené del, každá stránka má prázdný hlavní obsah.
- Odstraněné původní moduly, jejich API, frontendové skripty, workery, závislosti a související testy.
- Migrace 021 odstraní 46 tabulek původních modulů. Účty, relace, bezpečnostní záznamy a migrační historie zůstávají zachované. Staré migrační soubory se nemění. Původní aplikace je ve větvi main.
- Průběžné změny se commitují a pushují do dev; vydání a nasazení se řeší samostatně.
