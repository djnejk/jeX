# Fakturace

Peníze jsou celé nejmenší měnové jednotky v BIGINT (CZK haléře, EUR/USD centy), množství tisíciny, sazby a slevy bazické body. Žádné float výpočty. Decimal kontroluje rozsah před násobením. Základ se zaokrouhlí half-up po slevě, daň ze zaokrouhleného základu, doklad je součet řádků. Pro neplátce je DPH nulová. Částka 123,45 Kč se ukládá jako 12345. API hodnoty nad bezpečným rozsahem JavaScript integer přenáší jako celočíselný text; frontend je zobrazuje pomocí BigInt. Součty různých měn se neslučují.

Koncept lze editovat s version, vystavenou fakturu nelze libovolně přepsat. Dodavatel/odběratel/platební údaje/řádky a kurz se při vystavení uzavřou do neměnného snapshotu. Číselná řada owner+year se zamyká v téže transakci, UNIQUE chrání číslo. PDF přes Dompdf nemá vzdálené zdroje, PHP ani JavaScript; je privátní s ověřovaným hashem. Platby, opravy a vratky původní PDF nemění. Neodkazované soubory uklízí dry-run/explicit apply údržba, viz [provoz](OPERATIONS.md#údržba).

## Měny a české DPH

Podporované jsou CZK/EUR/USD s českým DPH i bez DPH. U plátce s cizí měnou se zadává billing.exchange_rate jako přesný text CZK za 1 jednotku měny (nejvýše 6 desetinných míst), exchange_rate_date, volitelný exchange_rate_valid_until a povinný exchange_rate_source (zdroj/metoda). Interní exchange_rate_micros je integer se škálou 10^6; klient jím nesmí obejít textovou validaci. Řádkové i celkové tax_czk_minor jsou celé haléře.

Koncept může kurz postrádat, vystavení vyžaduje jeho platnost k DUZP. Aplikace sama neodhaduje aktuální kurz. Owner volí odpovídající platný kurz a uvede zdroj/metodu. Automatické vystavování opakované služby vyžaduje také konec platnosti pevného kurzu; při vypršení selže bez posunu období. Oprava používá původní uzavřený kurz, nikoli novější nastavení. Na PDF jsou cizoměnové částky, daň v CZK, kurz, jeho platnost a zdroj.

## Opravné doklady

POST /api/v1/invoices/{id}/correction přijímá reason, reason_date, volitelně issue_date, idempotency_key a kind=full nebo partial. Full sníží celou dosud neopravovanou část, partial navíc přijímá items=[{item_id,base:"50.05"}], tedy kladné snížení základu jednotlivých původních řádků. Podporované jsou záporné opravné doklady (snížení ceny), nikoli automatická dodatečná kladná plnění nebo zvláštní daňové režimy.

Každá oprava má vlastní číslo, neměnný snapshot/PDF/hash a záporné částky. Parent invoice lock a řádkový ledger zabraňují přečerpání i při souběhu. Opakování stejného klíče vrátí stejný doklad; jiný payload se stejným klíčem odmítne. Daň vychází z kumulativně opraveného základu a původní sazby; poslední dočerpání vezme přesný původní zbytek včetně české daně. Nedochází k postupnému úniku zaokrouhlovacích haléřů.

Částečná oprava ponechá invoice issued, úplné dočerpání přejde na void. corrected_minor je kladný součet snížení, effective_total_minor = původní total_minor − corrected_minor (u void nula). Původní snapshot a total_minor se nepřepočítávají. Zdrojové rezervace se uvolní až při úplné opravě. Historické úplné opravy zůstávají platné a jejich archivní soubory se nemění.

Detail obsahuje stránkované corrections/corrections_meta a correction_available. Konkrétní PDF: GET /api/v1/invoices/{id}/corrections/{item}/pdf; starší /correction/pdf vrací poslední OD. Klient má odpovídající portálový endpoint s kontrolou aktuálního oprávnění k originálu. Email enqueue ukládá konkrétní correction_id, takže pozdější oprava nezmění přílohu čekajícího emailu.

## Platby a skutečné vratky

Platby i vratky mají pozitivní částku, datum, metodu, poznámku a idempotency key. Chybný zápis se stornuje s důvodem, nemaže se. POST /api/v1/invoices/{id}/refunds eviduje již uskutečněné vrácení peněz a vyžaduje skutečný přeplatek; neprovádí bankovní převod. POST /api/v1/invoices/{id}/refunds/{item}/reverse stornuje chybný zápis. Vratka nesmí být v budoucnosti ani před vystavením faktury. Nelze stornovat platbu tak, aby po aktivních vratkách zůstalo záporné přijetí.

paid_minor = aktivní platby − aktivní vratky. remaining_minor a overpaid_minor se odvozují z efektivní ceny a čistého přijetí. Přehledy owner/klient/zakázka mají refund_due_minor po měnách; i úplně opravená faktura zůstává v souhrnu, pokud drží nevrácené peníze klienta. Kalendář, dashboard a overdue procesory používají stejný efektivní zůstatek. Archiv faktury stále zobrazuje původní doklad, detail odděleně původní a aktuální částky.

## Opakované služby

Služba může vytvářet koncept, vystavenou fakturu nebo připomínku období. Automatické vystavení vyžaduje billing.auto_issue_enabled v privátní konfiguraci, povolení u služby a úplné fakturační údaje. Vystavení samo neposílá e-mail.

Období se počítají z původní kotvy, takže měsíční služba od 31. ledna pokračuje koncem února a znovu 31. března. Každé období má unikátní záznam a snapshot ceny, měny, sazby a intervalu. Úprava služby nemění historii. Před změnou ceny či intervalu je potřeba zpracovat splatná období s původním nastavením.

Pauzy používají interval [pause_start,resume_date). Období začínající během pauzy se přeskočí, poměrné ceny části období se nepočítají. Koncové datum omezuje začátek posledního období. Po chybě zůstává cursor na nevyřízeném období a další běh může pokračovat; ostatní služby nejsou chybou jedné služby trvale blokované.

## Podporovaný rozsah

Aplikace počítá české DPH v podporovaných měnách. Reverse-charge, zahraniční jurisdikce, další zvláštní daňové režimy ani kladné dodatečné opravné doklady nejsou automatizované. QR platba není součástí aktuálního rozhraní. Před použitím fakturace pro konkrétní podnikání ověřte její nastavení a režim se svým účetním.

Podklady k dani v CZK a použití původního kurzu při opravě: [zákon235/2004, zejména §29 a §42](https://www.zakonyprolidi.cz/cs/2004-235), [e-Sbírka](https://e-sbirka.gov.cz/sb/2004/235?odkazId=214758685).
