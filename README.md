# FTWeb Snelheid

Algemene PageSpeed- en toegankelijkheidsplugin voor alle WordPress-sites van FT Webdiensten (Oxygen, Divi 4/5, Breakdance, Elementor, Gutenberg). Alles per site aan of uit onder **Instellingen > FTWeb Snelheid**; geen code per site.

- Google Fonts automatisch lokaal (latin + latin-ext, `font-display: swap`)
- Emoji, oEmbed, dashicons en head-rommel weg
- LCP-afbeelding `fetchpriority="high"`, niet lazy
- Preloads (alle pagina's of alleen homepage), CSS weghalen of niet-blokkerend op handle
- Scripts van derden uitstellen tot de eerste interactie
- Zoombare viewport, main-landmark, aria-labels voor icoon-links
- Meta-description als vangnet, jQuery-wachtlus, ontbrekende width/height aanvullen

Zie `LEESMIJ.txt` voor installatie en per-site-instellingen.

## Release
1. Versie ophogen in `ftweb-snelheid.php` (header `Version` en `FTSN_VERSION`).
2. GitHub-release met tag `v<versie>`.
3. `.github/workflows/release.yml` bouwt `ftweb-snelheid.zip` en hangt die aan de release; de sites updaten via plugin-update-checker.
