<?php
/**
 * Algemene toegankelijkheidsfixes (uit ftweb-pagespeed-egg en ftweb-a11y-fixes).
 * Kleurcorrecties zijn per site; die horen in "Extra CSS" of in de builder.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ftsn_a11y_process( $html ) {
	// Zoombare viewport. Divi zet maximum-scale=1 en user-scalable=0, wat
	// Lighthouse afkeurt (inzoomen geblokkeerd).
	if ( ftsn_opt( 'viewport' ) ) {
		$html = preg_replace_callback(
			'#<meta\s+name=(["\'])viewport\1[^>]*>#i',
			function ( $m ) {
				if ( preg_match( '#user-scalable\s*=\s*(0|no)|maximum-scale\s*=\s*1(\.0)?\b#i', $m[0] ) ) {
					return '<meta name="viewport" content="width=device-width, initial-scale=1">';
				}
				return $m[0];
			},
			$html,
			1
		);
	}

	// Main-landmark als de builder geen <main> heeft.
	if ( ftsn_opt( 'main_landmark' ) && ! preg_match( '#<main\b|role=(["\'])main\1#i', $html ) ) {
		$done = 0;
		// Divi: <div id="main-content">.
		$html = preg_replace( '#<div\s+id=(["\'])main-content\1#i', '<div id=$1main-content$1 role="main"', $html, 1, $done );
		// Oxygen: de content-wrapper heeft class ct-inner-content.
		if ( ! $done ) {
			$html = preg_replace( '#<(div|section)\b([^>]*\bclass=(["\'])[^"\']*\bct-inner-content\b[^"\']*\3)#i', '<$1 role="main"$2', $html, 1, $done );
		}
		// Breakdance / Bricks / Elementor (blokthema's hebben al <main>).
		if ( ! $done ) {
			$html = preg_replace( '#<(div)\b([^>]*\bclass=(["\'])[^"\']*\b(?:bde-main|brxe-main|elementor-location-single|site-main)\b[^"\']*\3)#i', '<$1 role="main"$2', $html, 1, $done );
		}
	}

	return $html;
}

/**
 * Tekstloze links (alleen een icoon) een aria-label geven:
 * tel:, mailto:, WhatsApp en menuknoppen met alleen een SVG.
 */
add_action( 'wp_footer', function () {
	if ( ! ftsn_is_frontend_request() || ! ftsn_opt( 'aria_labels' ) ) {
		return;
	}
	?>
<script data-ftweb-nodelay id="ftsn-a11y">
(function(){function run(){
var L=[["a[href^='tel:']","Bellen"],["a[href^='mailto:']","E-mailen"],["a[href*='wa.me'],a[href*='whatsapp.com']","WhatsApp"],["a[href*='facebook.com']","Facebook"],["a[href*='instagram.com']","Instagram"],["a[href*='linkedin.com']","LinkedIn"],["a[href*='youtube.com']","YouTube"],["a[href='#'],button[class*='menu'],button[class*='toggle'],button[class*='hamburger']","Menu"]];
L.unshift(["a[class*='arrow-prev'],a[class*='prev']:not([rel])","Vorige"],["a[class*='arrow-next'],a[class*='next']:not([rel])","Volgende"]);
L.forEach(function(r){document.querySelectorAll(r[0]).forEach(function(a){
if(a.textContent.trim()||a.getAttribute("aria-label")||a.getAttribute("title")||a.querySelector("img[alt]:not([alt=''])"))return;
if(r[1]==="Menu"&&!a.querySelector("svg,i,span"))return;
if(a.hasAttribute("aria-label"))return;
a.setAttribute("aria-label",r[1]);});});}
if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",run);}else{run();}
window.addEventListener("load",function(){run();setTimeout(run,1500);});})();
</script>
	<?php
}, 99 );

/**
 * Extra CSS per site (contrastcorrecties e.d.). Alleen op de voorkant.
 */
add_action( 'wp_head', function () {
	if ( ! ftsn_is_frontend_request() ) {
		return;
	}
	$css = trim( (string) ftsn_opt( 'extra_css' ) );
	if ( $css !== '' ) {
		echo '<style id="ftsn-extra-css">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}, 99 );
