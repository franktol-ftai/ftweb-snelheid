# Changelog

## 1.4.4
- **Automatisch instellen werkt ook als de server zichzelf niet kan bereiken.** Sommige servers breken het verzoek naar de eigen homepage af (bijvoorbeeld cURL 56 "unexpected eof" op bodyenhairshop.nl), of een beveiliging houdt het tegen. De plugin probeert het nu eerst twee keer; lukt het dan nog niet, dan haalt je browser de homepage op via de instellingenpagina en loopt de scan daarmee gewoon door.
- Na een mislukte scan verschijnt niet meer de groene melding "Automatisch ingesteld".
- Het label van **Divi-fixes** vermeldt nu ook dat Divi-afbeeldingen met een eigen tablet- of telefoonversie een `<picture>` worden.

## 1.4.3
- **Divi-afbeeldingen met aparte tablet-/mobielfoto** ("multi view") worden een `<picture>`: de browser kiest meteen de juiste foto. Voorheen kwam op mobiel eerst de desktopfoto en wisselde Divi pas via JavaScript, wat de LCP vertraagde en de pagina liet verspringen (garageroest-deborst.nl: LCP 4,7 s, CLS 0,268). Afbeeldingen met een aparte hoverfoto blijven ongemoeid.
- **Divi-headermeting** onthoudt per schermbreedte welk element Divi verschuift; op mobiel is dat soms de sectie in plaats van de header. Voorheen werd de mobiele meting dan weggegooid.

## 1.4.2
- **Contrast automatisch**: de meting op de instellingenpagina zoekt tekst onder 4,5:1 (groot: 3:1) en maakt die kleur net genoeg donkerder of lichter; bij witte/zwarte tekst de achtergrond. Divi-modules alleen op de homepage, theme builder header/footer en Oxygen-id's sitebreed. Meet nu op elke site, niet alleen Divi.
- **Alt-teksten bleven weg** bij WP Rocket / AccelerateWP lazy load: alt staat nu achteraan in de tag.
- **Sliderpijlen** krijgen altijd een label (Divi verbergt de tekst met CSS).
- **Tikdoelen**: sliderbolletjes van Divi krijgen een onzichtbaar tikvlak van 25 px.
- **Kopvolgorde**: koppen in cookiebalken (CookieYes, Complianz e.d.) worden een vetgedrukte regel.

## 1.4.1
- Rapport waarschuwt als WP Rocket / AccelerateWP de hero-achtergrond lazy laadt, met "Delay JavaScript" ook cookiebanner en Divi uitstelt, of "Remove Unused CSS" gebruikt. Op debranderij.nl zakte de score daardoor van 85 naar 69.
- Divi-meting liep in 1.4.0 vast: een commentaar had de regel met de time-out uitgeschakeld (ReferenceError). Hersteld.
- Divi-meting wacht tot het logo geladen is; anders werd de ruimte naast het logo te klein gemeten (115 i.p.v. 230 px).
- Divi-meting wacht niet meer op het load-signaal van de pagina (reCAPTCHA hield dat tegen, de meting bleef hangen), maar kijkt zelf wanneer Divi klaar is.
- Divi-meting meldt het als Delay JavaScript van WP Rocket / AccelerateWP de meting tegenhoudt.

## 1.4.0
- **Divi-header verspringt niet meer**: bij een transparant, vast menu geeft Divi de eerste sectie pas via JavaScript extra ruimte, waardoor de hele pagina zakt (op debranderij.nl CLS 0,21). De instellingenpagina meet dat nu zelf op desktop- en mobiele breedte en zet het vast in CSS (alleen homepage).
- **WebP**: Automatisch instellen zet alle jpg/png van de homepage om naar WebP (bestand.jpg.webp, origineel blijft staan) en bezoekers krijgen die, ook voor achtergronden in inline CSS.
- **Alt-teksten**: afbeeldingen zonder alt krijgen de alt of titel uit de mediabibliotheek, anders een leesbare bestandsnaam.

## 1.3.1
- Automatisch instellen: "Delay JavaScript" van WP Rocket / AccelerateWP telt alleen als die ook echt scripts uitstelt in de pagina. Op debranderij.nl stond de optie aan zonder effect, waardoor reCAPTCHA niet werd uitgesteld.
- Aria-labels worden ook na het laden van de pagina gezet: sliderpijlen van Divi ontstaan pas via JavaScript en kregen daardoor geen label.

## 1.3.0
- **Automatisch instellen**: de plugin bekijkt de homepage en stelt zelf in: hero/LCP (afbeelding of CSS-achtergrond, met homepage-preload), scripts van derden om uit te stellen, icoon-CSS niet-blokkerend, ongebruikte genericons weg, dashicons, Gutenberg-blok-CSS. Draait vanzelf de eerste keer dat de instellingen geopend worden; daarna via de knop. Rapport bovenaan de instellingenpagina.
- Houdt rekening met "Delay JavaScript" van WP Rocket / AccelerateWP (dan niet dubbel uitstellen).
- Cookiebanners en toestemmingsscripts worden nooit uitgesteld, ook niet als een patroon toevallig matcht (CookieYes noemt `_GRECAPTCHA`).
- Waarschuwing bij een grote of PNG hero-afbeelding.
- Voorbeelden in de tekstvakken beginnen met "bijv.", zodat ze niet voor ingevulde waarden worden aangezien.

## 1.2.2
- Haalt `fetchpriority="high"` weg van alle afbeeldingen behalve de gekozen LCP-afbeelding. WordPress zet dat zelf op de eerste grote afbeelding, ook als die in een galerij onder de vouw staat (debranderij.nl: dia van 918 KB).
- Bij Herkennen aan = `geen` krijgt geen enkele afbeelding nog voorrang.

## 1.2.1
- LCP automatisch: slaat afbeeldingen in galerijen, carrousels en lightboxen over en zoekt alleen in het eerste deel van de pagina (op debranderij.nl kreeg een galerijdia onder de vouw voorrang).
- LCP "Herkennen aan" = `geen` zet het automatisch kiezen uit (voor een hero als CSS-achtergrond).
- Aria-labels "Vorige"/"Volgende" voor lege pijlknoppen van sliders (Divi et-pb-arrow-prev/next).

## 1.2.0
- Voorvoegsel FTWS_ -> FTSN_ (botste met FTWeb Site Status). Instellingen van 1.0/1.1 worden overgenomen.
- Updates via GitHub-releases met plugin-update-checker (zelfde opzet als Site Status).

## 1.1.0
- Algemene delen van ftweb-pagespeed-egg, ftweb-a11y-fixes en ftweb-site-fixes: hero-preload alleen homepage, CSS weghalen/niet-blokkerend, zoombare viewport, main-landmark, aria-labels, extra CSS, meta-description, jQuery-wachtlus, width/height aanvullen.
- Herkent alle oude versies van FT Webdiensten - Local Fonts.

## 1.0.0
- Eerste versie: lokale fonts (uit Local Fonts 3.0.1), WordPress-extra's uit, LCP-afbeelding, preloads, scripts uitstellen.
