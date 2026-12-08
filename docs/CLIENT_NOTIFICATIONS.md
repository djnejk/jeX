# Klientské preference oznámení (0.12)

Na úvodní stránce portálu je sekce Oznámení účtu. Každý klientský účet má vlastní nastavení, i při společné obchodní firmě. Dva typy: client_comment (nová zpráva k zakázce), client_request (odpověď na vlastní požadavek). Inbox a email lze vypínat samostatně; default oba true zachovává dosavadní chování. Klientský push zůstává nepodporovaný. UI sděluje dostupnost SMTP; preference sama transport nezapíná.

ClientNotificationPreferences ukládá do existující notification_preferences tabulky, ověřuje role a aktivitu účtu/firmy/vlastníka. API pouze pro přihlášený vlastní účet, žádné cílové user_id; row lock a optimistic version chrání souběžnou editaci. Owner má vlastní endpoint. CSRF na PATCH. Neznámé události a push jsou odmítnuté.

EventNotifications revaliduje preference při vzniku i před transportem. Receipt se zaznamená i při všech kanálech off: po zapnutí nevzniknou zpětně zprávy. Historický inbox se nemaže. Grant, task visibility a příslušnost požadavku se nadále kontrolují před odesláním. Preference nejsou náhradou autorizace. Pozvánky, reset hesla a ručně vyžádané odeslání faktury mají vlastní pravidla. Již zahájený síťový transport nelze odvolat.

Bez nové migrace nebo změny finálních uživatelských dat. ClientNotificationPreferencesTest a client-notifications.spec.js používají výhradně SQLite/mock, reálné doručení SMTP neověřeno. Portál nemá nové typy notifikací ani push a touto změnou se nerozšiřuje přístup k interním datům.
