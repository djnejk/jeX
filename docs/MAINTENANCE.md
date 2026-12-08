# Údržba souborů

`php bin/console.php maintenance:files` pouze vypíše dry-run souhrn. `--apply` odstraní jen povolené pravidelné soubory starší sedmi dnů: orphan PDF s 48hex názvem bez reference v invoices i invoice_corrections a cache *.tmp. Bez rekurze, bez symlinků, před smazáním znovu kontroluje skutečnou cestu/typ/stáří. Obecné uploady ani font cache se nemažou.

maintenance:cleanup zahrnuje explicitní aplikační úklid. CLI má lock a cron log. FileMaintenanceTest používá vlastní dočasné fixture soubory; nad finálním PDF adresářem se testovací apply neprováděl. Provozní automatizace zůstává odložená na nasazení.
