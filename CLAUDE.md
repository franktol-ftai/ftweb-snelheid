# FTWeb Snelheid, notities voor Claude

WordPress-plugin van Frank (FT Webdiensten, ftweb.nl) voor PageSpeed 4x 100 op al zijn sites (~30-40, SiteGround Cloud/GoGeek, WNed, Kinsta). Eén algemene plugin; wat per site verschilt staat in de instellingen (optie `ftsn_settings`), nooit in de code.

## Structuur
- `ftweb-snelheid.php`: bootstrap, één output buffer (`ftsn_process_html`): fonts, a11y, meta-description, jQuery-wachtlus, width/height, LCP, scripts uitstellen (in die volgorde). Updater: PUC v6 in `lib/`.
- `includes/settings.php`: standaardwaarden (`ftsn_defaults`), sanitize, herkenning oude Local Fonts-plugins.
- `includes/fonts.php`: Google Fonts lokaal in `uploads/ftweb-local-fonts/`.
- `includes/cleanup.php`: emoji, oEmbed, dashicons, head, jQuery Migrate, blok-CSS.
- `includes/frontend.php`: preloads, CSS op handle, width/height, LCP, scripts uitstellen (`type="ftweb/delay"`).
- `includes/autoscan.php`: Automatisch instellen. Haalt de homepage op met `?ftsn_scan=1` (dan geen eigen bewerkingen, en buiten de paginacache) en schrijft `ftsn_settings` + rapport in optie `ftsn_scan`.
- `includes/images.php`: alt aanvullen en WebP (`bestand.jpg.webp` naast het origineel; vervanging in de HTML).
- `includes/divi.php`: meting in onzichtbare iframes op de instellingenpagina (na elke scan één keer): Divi-header (transparant vast menu) in `auto_css` (homepage) en contrast in `auto_contrast` (homepage) / `auto_global` (sitebreed). Niet de queryvar `w` gebruiken (WordPress: week, 404). Niet op het iframe-load-event wachten (reCAPTCHA houdt dat tegen): pollen.
- `includes/a11y.php`, `includes/seo.php`, `includes/admin.php`.
- Cookiebanners nooit uitstellen: `ftsn_consent_regex()` in frontend.php.

## Afspraken
- Voorvoegsel FTSN_/ftsn_ (FTWS_ is van FTWeb Site Status).
- Alles wat iets kan breken staat standaard uit.
- Site-specifieke dingen (kleuren, mobiele hero De Ganzerik) horen in losse site-plugins of "Extra CSS", niet in deze code.
- Geen em-dashes in teksten.
- Frank wil geen tussentijdse releases: ideeën bundelen, pas releasen als hij dat zegt.
- Bij elke nieuwe release altijd meegeven: de directe link (`/releases/new?tag=vX.Y.Z&title=...`), de titel en de omschrijving in markdown met #-koppen, klaar om te plakken.
