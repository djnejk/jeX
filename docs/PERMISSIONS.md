# Oprávnění

Owner: plná vlastní data, konfigurace uživatelských hodnot, klientské granty a audit. Client: pouze explicitně přiřazené zakázky, nikdy škola, soukromé projekty ani interní texty. Výchozí deny.

Granulární cílové granty: view_project, view_tasks, comment, request_task, view_finance, view_invoices. Anonymní share výchozí read-only bez financí. API, hledání, feed, historie i PDF musí používat stejnou politiku. Chybějící/cizí ID vrací 404. Poznámky klientovi pouze po explicitním označení viditelnosti a při platném grant.

## Implementováno nyní

WorkspaceService::requireOwner a Application::owner povolují backoffice pouze roli owner. Owner FK je kontrolován ve všech repository čteních, změnách i kontextových referencích. Checklist/backlog kontrolují i správného rodiče. Tags/kategorie i queue jsou omezeny user_id/owner_id. Role client získá pro interní backoffice 403 a používá samostatný portál s explicitními granty popsanými v politice 0.4.

## Platná politika 0.4

Backoffice nadále owner-only. Client má samostatné portal endpointy: aktivní účet + aktivní obchodní klient + explicitní projektový grant + shoda client_id/owner_id. Capabilities view_tasks, can_comment, request_task, view_finance a view_invoices. Všechny faktury obchodního klienta může zpřístupnit zvláštní účetní invoice_access; ve výchozím stavu je 0. Anonymní share nikdy nezíská finance/notes/comments. Soukromý kalendář/feed management je owner-only.

Zakázku s komunikací, přístupy, fakturou či opakovanou službou nelze převést na jiný typ/klienta, aby se historická komunikace a odkazy nepřesunuly k jiné identitě. Přesunutý úkol/poznámka se vrací do interní viditelnosti. Vynucuje backend, nikoli skrytí tlačítek.


Připomínky, owner preference a rozšířený inbox (0.5) jsou pouze owner. Worker event_notification opakuje klientskou politiku před odesláním, nikoli jen při enqueue. Osobní overdue nejsou automatické klientské upomínky. Bulk inbox nepřipustí částečnou změnu dávky s cizím ID.

Pozvánky (0.6) spravuje pouze vlastník obchodního klienta. Anonymní přijetí vyžaduje validní bearer token, CSRF a vlastní nové heslo; nepřiděluje grant. Pending active=0 blokuje login i portal. Client can_edit je současná capability plus autorství; server nepřebírá can_edit od klienta. Vlastní komentář bez capability nebo po skrytí tasku není editovatelný.
