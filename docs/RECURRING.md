# Opakované služby

Plánované období se počítá z původní kotvy, jednotky a pořadového indexu. Měsíční interval od 31. ledna tedy pokračuje posledním dnem února a opět 31. března; roční 29. únor se po přestupném roce vrátí na 29. únor. Nikdy se nepočítá přičtením měsíce k již zkrácenému minulému datu.

Každý start období má UNIQUE(service_id,period_start). Vznik occurrence, konceptu/vystavené faktury, inboxu a posun cursoru jsou jedna DB transakce se zámkem služby. Worker má časový/dávkový limit a dohání stará nevyřízená období po výpadku. Výchozí režim je koncept; reminder nevytváří finanční závazek. Automatické vystavení vyžaduje globální privátní billing.auto_issue_enabled i explicitní povolení u služby a úplné fakturační údaje. Automatické vystavení samo neodesílá e-mail.

Cena je základ bez DPH (nebo konečná cena neplátce). Jednotlivé occurrences uchovají cenu, měnu, sazbu a intervalový snapshot, takže úprava služby nemění historii. Změnu ceny/intervalu při nevyřízených splatných obdobích je nejprve nutné zpracovat se starou konfigurací. Při změně intervalu se další budoucí účtování stane novou kotvou. Start již účtované služby je neměnný.

Pauzy jsou samostatné intervaly kalendářních dat [pause_start,resume_date). Při obnovení se minulá období před pauzou zpracují a období začínající během pauzy se označí skipped, nikoli dofakturují. Není implementována poměrná cena za část období. End date určuje poslední přípustný start účtování; nezačínají se nová období po něm. Vydané doklady a historické occurrences se zachovávají.

Příkaz billing:process-recurring je pouze CLI, typicky jednou za hodinu. Není vytvořen veřejný HTTP endpoint pro spouštění cronu. Selhání služby uloží pouze bezpečný kód; cursor zůstane na nevyřízeném období a ostatní služby lze zpracovat. Skutečné finanční testy používají izolovanou SQLite, nikoli finální databázi.

## Stránky a férové dávky0.15

Seznam služeb a historie účtování mají data/meta a samostatné stránky po50, historie není omezená na posledních100. Zobrazení/stránkování neposouvá finanční cursor. Klient vidí služby jen s finance grantem a nikdy interní chyby nebo snapshoty.

Procesor zachovává bounded100 kandidátů/limit zpracovaných období/50s deadline. Kandidáty řadí podle updated_at,next_bill_on,id; při selhání aktualizuje last_error i updated_at, cursor/occurrence/fakturu nepřepisuje. Tím opakované chyby první stovky neblokují trvale ostatní splatné služby. Test101 služeb se100 chybami a jednou platnou prokázal zpracování platné v další dávce; MariaDB multiprocess/dedupe/cursor také prošly. Manuální úprava služby chybu smaže a má stále optimistic version.
