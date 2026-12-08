# WirePusher a TLS diagnostika

Při vyžádané diagnostice 8. 12. 2026: PHP8.5/OpenSSL na Windows nemělo curl.cainfo ani openssl.cafile a skutečný HTTPS request na úvodní stránku selhal errno60. Se systémovým CA store je ověřené spojení HTTP200/errno0. Ověření peer i hostname zůstává zapnuté. CurlHttpClient používá na Windows CURLSSLOPT_NATIVE_CA, pokud je dostupné; na ostatních platformách standardní systémové cURL CA. Volitelné wirepusher.ca_file je cesta k vlastnímu důvěryhodnému PEM bundle, nikoli vypnutí TLS.

Read-only kontrola: `php bin/console.php system:push-check`. Volá jen https://wirepusher.com/ bez ID/title/message, žádná push zpráva. Historický failed PUSH_NETWORK_ERROR záznam zůstává; uživatel může po opravě zopakovat test nebo retry v Nastavení. Nástroje nespouštějí hromadně frontu skutečných čekajících zpráv.

Bezpečné kódy: PUSH_TLS_CERTIFICATE_ERROR (60/77, permanent until fixed), PUSH_DNS_ERROR, PUSH_TIMEOUT, PUSH_CONNECT_ERROR, PUSH_TLS_HANDSHAKE_ERROR (retry), případně fallback PUSH_NETWORK_ERROR. Raw cURL error a query URL se nikdy nevracejí do fronty/logu. Formát požadavku zůstává RFC3986 id/title/message/type, HTTPS endpoint whitelist, no redirects. Automatické testy mají HttpClient mock a nesmějí posílat skutečné zprávy.

Reference: [WirePusher parametry](https://wirepusher.com/), [libcurl native CA store](https://curl.se/libcurl/c/CURLOPT_SSL_OPTIONS.html). HTTP200 úvodní stránky dokazuje TLS/DNS konektivitu, nikoli skutečné doručení na zařízení. SMTP má vlastní certifikační konfiguraci.
