# Logo jeX

Originální bitmapové logo vytvořené vestavěným nástrojem imagegen (logo-brand), nikoli fallback CLI. Fialový podklad navazuje na stávající aplikaci, bílá geometrická sazba jeX s levandulovým detailem X. Byline „by DjDevs.eu“ se vykresluje jako přístupný text vedle obrázku; alt obrázku je „jeX“.

## Uložené soubory

- public/assets/brand/jex-master.png — původní generovaný master 1254 × 1254.
- public/assets/brand/jex-logo.png — webové logo 256 × 256.
- public/assets/brand/jex-logo-512.png — 2× varianta pro ostré displeje.
- public/assets/brand/favicon.ico — více velikostí 16/32/48/64.
- public/assets/brand/favicon-16.png a favicon-32.png — favicon PNG.
- public/assets/brand/apple-touch-icon.png — 180 × 180.
- public/assets/brand/icon-192.png a icon-512.png — připravené exporty pro případné pozdější použití.

Pillow použito pouze pro deterministické zmenšení a export ikon z originálu. Kreativní obraz nebyl kreslen programově. Generovaný originál zůstává zachovaný i ve výchozím imagegen adresáři; web používá vlastní kopie v repozitáři.

## Zapojení a kontrola

Společná templates/brand.php a branding-head.php: sidebar, přihlášení, klientský portál/sdílení, obnova hesla, přijetí pozvánky a chybové stránky. PNG/ICO se poskytují existující statickou cestou /assets/brand/. Názvy neobsahují @, které statický allowlist nepovoluje. Webový CSP dovoluje obrázky z vlastního originu. Vydané faktury/PDF ani finanční data nebyly měněny.

Ověřeno v izolované SQLite: HTTP 200 u šesti používaných logo/icon souborů, načtení obrázku/retina varianty, skutečné přihlášení a desktop sidebar, mobilní portál bez horizontálního přetečení, favicon a logo na auth/error stránkách. Prohlédnuty screenshoty login/dashboard/mobile portal v ignorovaném storage/brand-*.png. PHP šablony prošly syntax check. Nešlo o testovací přihlášení nad finální DB.

## Finální prompt

```text
Use case: logo-brand. Create a single finished square app icon and logo for an original Czech personal workspace application named exactly 'jeX'. Asset: crisp premium SaaS brand icon, flat vector-like raster suitable for favicon and sidebar. Exact lettering 'jeX': lowercase j, lowercase e, uppercase X, three clearly legible custom geometric bold letters, closely integrated into a distinctive compact mark, optically centered, occupy 75% of canvas width. The X can have a subtle forward-motion cut and a small lavender accent. White lettering on a solid deep violet #7367f0 square background that fills the entire canvas edge to edge. Minimal, confident, modern, clean negative space. Straight-on perfectly flat artwork. Large simple forms that read when scaled down. No mockup, no paper, no scene, no shadows, no 3D, no extra words or tagline, no extra symbols, no watermark, no border, no external margins. 1024 square master.
```
