# Klientský portál — návrh a implementační kontrakt

Nový celek navazuje na existujícího klienta a projekt type=order. Client user má právě jednu obchodní identitu klienta; jeden klient může mít více účtů. Přístup k jednotlivým zakázkám je vždy explicitní grant. Ověření role, aktivního účtu, aktivního klienta, vlastnictví a shody project.client_id se provádí na serveru při každém požadavku. Deaktivace revokuje sessions. Owner může spravovat pouze své klienty/zakázky.

Portál používá samostatné whitelistované DTO. Nikdy nevrací SELECT * z interních entit. Project.description a task.description zůstávají interní; client_description je oddělený zveřejnitelný text. Úkol je vidět pouze při client_visible=1 a grant view_tasks. Poznámka vyžaduje explicitní client_visible. Žádné backoffice lookupy, škola, historie ani neveřejné finance nesmí do portálu proniknout.

Schopnosti nyní: view_project (existence grantu), view_tasks, comment, request_task. Finanční view_finance/view_invoices a vlastní invoice_access jsou implementované samostatnými whitelistovanými DTO. Klientský požadavek je samostatný návrh, nikdy přímo úkol. Owner rozhodne approve/reject/convert; konverze má zámek řádku, transakci a unikátní vazbu. Vnořené business transakce používají savepointy.

Anonymní odkaz /share?token=... je pouze read-only projekt a veřejné úkoly. Token 32 náhodných bytů; v DB pouze SHA-256, expirace, revokace a rotace. Žádné finance, poznámky, komentáře ani jména uživatelů. Token v query je vynechán bezpečným Nginx log formátem. Raw URL se ukáže pouze při vytvoření/rotaci.

Komentář klienta a inbox/event/outgoing queue vznikají v jedné transakci. Interní komentář se nikdy nerozesílá klientům. Odesílání probíhá pouze workerem; testy používají vypnuté kanály/mock. Klientské účty se vytvářejí přímým bezpečným heslem nebo pozvánkou podle INVITATIONS.md (0.6).

Ověření: testy klient A/B, role owner/client, grant revocation, deaktivace účtu, skryté úkoly/texty, odhadnutá ID, share expiry/rotation, transakční konverze a rollback. Dokončení jednotlivých kroků evidovat až po běhu testů v PROGRESS a CHECKLIST.

## Rozšíření 0.6

InvitationService spravuje pending účty, jednorázové 72h tokeny, revoke/resend, aktivaci a worker guard. Pozvánka nikdy nepřiděluje grant. Komentáře vracejí can_edit; klientský dialog posílá body/version a backend znovu ověřuje capability, autorství i task scope. Úprava nevytváří další oznámení. Pravidla/limity a testy viz INVITATIONS.md.
