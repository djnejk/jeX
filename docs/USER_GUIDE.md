# Používání aplikace

## Pracovní prostor

Dashboard shrnuje dnešní a blížící se termíny, rozpracované úkoly, klientské zprávy a neuhrazené faktury. Globální hledání zpřístupňuje záznamy napříč moduly.

Projekty mohou být osobní, školní nebo zakázkové. Úkoly mají prioritu, stav, termín, checklist a připomínky. Lze je prohlížet jako seznam, tabulku nebo kanban. Backlog projektu slouží pro nápady před jejich převodem na úkol.

Poznámky podporují Markdown, kategorie, štítky a propojení s projektem, úkolem, klientem či studijním kontextem. Rychlá myšlenka umožňuje zachytit text bez vyplňování dalších údajů. Poznámku i položku backlogu lze převést na úkol se zachováním vazby na zdroj.

Studijní období a předměty seskupují školní projekty, poznámky a úkoly. Vyhledávání, filtry a stránkování pomáhají pracovat i s většími seznamy.

## Klienti a ARES

V editoru nového nebo existujícího klienta zadejte IČO a zvolte **Načíst z ARES**. Aplikace doplní název, sídlo a DIČ. Kratší IČO doplní úvodními nulami a ověří kontrolní číslici. Údaje zkontrolujte a klienta uložte.

Kontakty, typ klienta a příznak plátce DPH se načtením nepřepisují. Samotné DIČ není potvrzením plátcovství. Při nedostupnosti registru lze všechny údaje vyplnit ručně.

Zakázka propojuje klienta, úkoly, komunikaci a finance. Cenové položky lze převést do konceptu faktury; rezervace brání jejich dvojímu vyúčtování. Interní náklady zůstávají soukromé. Pravidla faktur a opakovaných služeb popisuje [fakturace](BILLING.md).

## Klientský portál a sdílení

Klientské účty se vytvářejí v detailu klienta. Pozvánku lze předat odkazem nebo e-mailem; účet se aktivuje po nastavení vlastního hesla. Pozvánka platí 72 hodin a může být zneplatněna nebo nahrazena novou. Sama nepřiděluje oprávnění k zakázkám.

U zakázky nastavte přístup k úkolům, komentářům, požadavkům, finančnímu přehledu a fakturám. Položky určené klientovi musí být zveřejněné. Interní poznámky a náklady se klientovi nezobrazují. Zvlášť lze povolit přístup ke všem fakturám daného klienta.

Klient může komentovat a zadávat požadavky podle svých oprávnění. Požadavek nejprve posoudí správce; klient tím přímo nemění plán úkolů. Veřejný sdílecí odkaz poskytuje omezený přehled zakázky a lze jej zrušit nebo obměnit.

## Kalendář

Kalendář spojuje termíny úkolů a projektů, splatnosti faktur, budoucí období služeb a samostatné události. Zobrazení termínů nevytváří faktury ani neposouvá účtování služby.

V Nastavení lze vytvořit odběr ICS s vybranými zdroji. Adresu uchovávejte jako soukromou: přístup k ní nahrazuje přihlášení. Odkaz lze zneplatnit. Interval obnovování určuje externí kalendář, takže změny se mohou projevit se zpožděním. Feed obsahuje názvy a termíny, nikoli interní popisy, kontakty nebo částky.

Časy se zadávají a zobrazují v pásmu Europe/Prague. Neexistující čas při jarní změně je odmítnut; u opakovaného podzimního času lze vybrat příslušný výskyt.

## Profil a oznámení

V Nastavení lze změnit profil, přihlašovací údaje, vzhled, kategorie a štítky. Změna uživatelského jména, e-mailu nebo hesla vyžaduje současné heslo a nové přihlášení. Relace ostatních zařízení lze odvolat.

Úkol může mít relativní připomínku vůči termínu nebo samostatný čas upozornění. Výchozí připomínky nových úkolů lze nastavit v profilu a při vytváření konkrétního úkolu vynechat. Zprávy se zobrazují v inboxu; volitelné e-mailové a push kanály vyžadují také serverovou konfiguraci a [automatické úlohy](CRON.md).
