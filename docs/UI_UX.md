# UI/UX

České prostředí jeX by DjDevs.eu, boční panel, rychlé zachycení myšlenky a příkazové hledání. Střídmá fialová akcentní barva, neutrální povrchy, dostatečný kontrast. Šířka obsahu přizpůsobená datům. Mobilní sbalitelná navigace, žádný horizontální scroll celé stránky.

Light/dark/system s uloženou preferencí. Formulář má labely a chybu vedle pole. Dialog přes native dialog, focus návrat, Escape. Toast aria-live. Prázdné stavy vysvětlují další krok; dashboard žádná falešná data. Asynchronní změna při chybě obnoví původní hodnotu.

Klávesnice: Ctrl/Cmd+K hledání, N nový úkol mimo editovatelná pole, Q rychlá myšlenka. Termíny v Europe/Prague, rozlišit datum a čas. Centralizované texty resources/lang/cs.php.

## Současný stav

Light/dark/system, desktop sidebar, mobilní sbalená navigace a vnitřní scroll na nízké výšce. Native dialog s jednoznačnými labely a Escape, toast aria-live, inline validační chyba. Některé jednodušší úpravy checklist/backlog-taxonomy používají nativní prompt/confirm; jejich převod na vlastní dialogy je otevřený. Ikony jsou nyní textové symboly, knihovna ikon je otevřená. Markdown editor nabízí formátovací tlačítka a serverově bezpečný výstup. Centralizovány schema labely a základní cs texty, ostatní frontendové řetězce je ještě třeba přesunout do katalogu. Zkratky Ctrl/Cmd+K, N, Q, mimo editaci polí.

## Rozhraní 0.4

Přibyly samostatný klientský portál, dialogy správy grantů/sdílení/komunikace, řádkový editor faktury a plateb, opakované služby, čtyři kalendářové pohledy a ICS správa. Mobilní měsíční buňky upřednostňují název události před časovým prefixem, delší seznam je v denním pohledu. Vyřešen konflikt ID titulku dialogu s polem title; názvy polí jsou skutečné labely. PDF šablona prošla vizuální kontrolou všech pěti stran.

## Rozhraní 0.5

Detail úkolu obsahuje připomínky s předvolbami/vlastním časem, čekáním na termín, skutečným dispatch stavem a dostupností kanálů. Dialog vysvětluje 9:00 Praha, předstih v hodinách a opětovné naplánování při uložení. Nastavení má tabulku skutečných událostí a kanálů. Inbox má čitelné mobilní filtry, stránkování, checkbox výběr, bulk akce a související odkazy. Mobilní kontrola a E2E odhalily a opravily úzké nested selecty a jejich přístupná jména.

## Dashboard 0.9

Rychlé akce a kontextové panely, kompaktní prázdné stavy, nové mobilní flex panely stretch a projektové karty na jeden sloupec. Odkaz na komentář posune skutečnou komunikaci do pohledu. V prohlížeči v jiném pásmu se přesný termín i nadále zobrazuje v Praze; osobní timezone preference zbývá.

## Aktuální rozhraní 0.15

Starší odstavce výše zachycují historii verzí. Nyní jsou prompt/confirm odstraněné, knihovna vlastních SVG ikon funkční a jazyk/zóna pevné čeština/Praha podle uživatele. Projekty mají vlastní whitelistovanou ikonu a krátký popis. Reference nad500 se hledají na serveru. Portál i služby/komunikace/pozvánky mají stránky, historie má odkazy na konkrétní entity. Testy opravily kontrasty light/dark a názvy dynamických selectů. Formulářová a kalendářová výchozí data už nepřebírají časové pásmo prohlížeče.
