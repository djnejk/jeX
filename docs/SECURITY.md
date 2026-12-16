# Bezpečnost vývojové kostry

Přístup k pracovnímu prostoru vyžaduje přihlášeného vlastníka. Klientský portál ani staré API nejsou v této větvi dostupné. Chybějící modulové endpointy vracejí 404 a neprovádějí doménové operace.

Přihlášení, odhlášení a zápis poznámek či složek vyžadují CSRF a kontrolují Origin. Poznámky i složky se načítají podle vlastníka. Session používá HttpOnly a SameSite; pro HTTPS také Secure. Hesla jsou hashovaná a pokusy o přihlášení omezené. CLI může změnit heslo vlastníka bez změny jeho identity.

config.php, storage a databáze zůstávají soukromé. Automatické testy používají izolovanou SQLite a nečtou skutečnou konfiguraci. Z původní aplikace se nepřenášejí aktivní notifikační transporty, platební operace ani cron procesory.

Migrace 021 výslovně odstraňuje staré modulové tabulky. Před destruktivní migrací ověřte cíl připojení a úplnou zálohu. Sdílenou či produkční databázi takto měňte pouze na výslovný pokyn vlastníka. Webový server směruje požadavky do index.php a přímo obsluhuje pouze povolené soubory v assets/. Konfigurace serveru musí toto omezení vynucovat, protože document root obsahuje také soukromé soubory. Před commitem kontrolujte citlivé údaje pomocí tools/check-secrets.mjs.
