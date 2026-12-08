# Šifrovaná záloha a izolovaná obnova

Vyžaduje 64bit PHP, ext-zip/libzip s ZIP AES256. bin/backup.php načítá privátní config.php; nikdy jej nevypisuje. Záloha zahrnuje konzistentní DB dump, konfiguraci a ploché privátní PDF archivy. Všechny položky ZIP jsou šifrované samostatným 32bajtovým hex klíčem. Klíč aplikace se nesmí použít jako zálohovací klíč. Udržujte oddělené offline kopie klíče a archivů.

CLI (cesty musejí být soukromé, mimo public, nadřazený adresář musí existovat):

```text
php bin/backup.php key:create C:/private/backup-key.txt
php bin/backup.php create C:/private/backup-key.txt C:/private/jex-backup.zip
php bin/backup.php restore C:/private/backup-key.txt C:/private/jex-backup.zip C:/private/jex-restore jex_restore_manual
```

Obnova vyžaduje nové prázdné MySQL/MariaDB schema jex_restore_* a nový adresář. Nevytváří je v aktivním jex a nikdy nepřepisuje aktivní config. Obnovený config zůstává souborem, automaticky se nespouští. Driver archivu a cíle musí souhlasit. Před obnovou se kontrolují jména položek, SHA256 manifest a počty řádků; po importu FK integrita. MySQL DDL může při chybě zanechat částečný obsah v izolovaném cíli; takový cíl nepřepínat do provozu.

BackupTest ověřuje SQLite obnovu, špatný klíč, šifrování, zákaz overwrite/public a PDF/config hash. tools/mysql-integration.php ověřil skutečnou šifrovanou obnovu MariaDB včetně počtů řádků a haléřů. Tento runner nepoužívá finální config.php. Testy nevytvářely zálohu skutečných finálních dat. Retence/offsite scheduler a plánované pravidelné restore zkoušky patří k pozdějšímu nasazení.
