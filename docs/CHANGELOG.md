# Změny

## 1.0.1

- Oprava načítání CSS a JavaScriptu po aktualizaci instalace se starou autoritativní Composer classmap. Verzování souborů používá již načtenou aplikační třídu.
- Při chybě vykreslení se zahodí rozepsané HTML a vrátí samostatná chybová stránka. Její stylesheet nezávisí na načtení verze aplikace.
- Instalační kontrola ověřuje autoritativní autoload, URL a MIME stylesheetu i čistou chybovou odpověď.

## 1.0.0

První veřejné vydání zahrnuje načtení klienta z ARES podle IČO, verzované CSS a JavaScript a sjednocenou dokumentaci.

- Osobní, školní a zakázkové projekty, úkoly, checklisty, backlog a poznámky s Markdownem.
- Adresář klientů, portál s oprávněními, pozvánky, komunikace a požadavky.
- Faktury a PDF archivy, platby, částečné i úplné opravné doklady, vratky a opakované služby.
- Ceny v celých nejmenších měnových jednotkách; CZK/EUR/USD a české DPH s přesným kurzem.
- Kalendář a ICS, inbox, připomínky, e-mail a WirePusher přes frontu.
- Správa profilů a relací, API tokeny, audit, provozní přehled a šifrované zálohy.
- České responzivní rozhraní, světlý a tmavý vzhled, časové pásmo Europe/Prague.
