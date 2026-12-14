<?php
/**
 * Google Fonts lokaal serveren (voortgekomen uit FTWeb Local Fonts 3.0.1).
 *
 * Werkt met elke builder: de plugin kijkt welke Google Fonts de pagina
 * aanvraagt, haalt die één keer op naar /wp-content/uploads/ftweb-local-fonts/
 * en serveert ze daarna van daar. Geen lijst per site nodig.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ftsn_fonts_subsets() {
	$list = array_filter( array_map( 'trim', explode( ',', strtolower( (string) ftsn_opt( 'fonts_subsets' ) ) ) ) );
	return $list ? $list : array( 'latin', 'latin-ext' );
}

function ftsn_fonts_dir() {
	$up = wp_upload_dir( null, false );
	return array(
		'path' => trailingslashit( $up['basedir'] ) . 'ftweb-local-fonts',
		'url'  => set_url_scheme( trailingslashit( $up['baseurl'] ) . 'ftweb-local-fonts' ),
	);
}

function ftsn_fonts_abs_url( $url ) {
	$url = html_entity_decode( $url );
	return strpos( $url, '//' ) === 0 ? 'https:' . $url : $url;
}

/**
 * Eén lettertypebestand van gstatic lokaal opslaan.
 * Geeft de lokale URL terug, of false.
 */
function ftsn_fonts_local_file( $url ) {
	$url = ftsn_fonts_abs_url( $url );
	$ext = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
	if ( ! in_array( $ext, array( 'woff2', 'woff', 'ttf', 'otf' ), true ) ) {
		$ext = 'woff2';
	}
	$dir  = ftsn_fonts_dir();
	$name = md5( $url ) . '.' . $ext;
	$file = $dir['path'] . '/files/' . $name;

	if ( ! file_exists( $file ) ) {
		wp_mkdir_p( $dir['path'] . '/files' );
		$res = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) !== 200 ) {
			return false;
		}
		$body = wp_remote_retrieve_body( $res );
		if ( $body === '' || file_put_contents( $file, $body ) === false ) {
			return false;
		}
	}
	return $dir['url'] . '/files/' . $name;
}

/**
 * Alle gstatic-URL's in een stuk CSS vervangen door lokale kopieën.
 * False als er één mislukt (dan blijft het origineel staan).
 */
function ftsn_fonts_localize_css( $css ) {
	$ok  = true;
	$css = preg_replace_callback(
		'#(?:https?:)?//fonts\.gstatic\.com/[^\s\'")]+#i',
		function ( $m ) use ( &$ok ) {
			$local = ftsn_fonts_local_file( $m[0] );
			if ( ! $local ) {
				$ok = false;
				return $m[0];
			}
			return $local;
		},
		$css
	);
	return $ok ? $css : false;
}

/**
 * Elk @font-face-blok krijgt font-display:swap (PageSpeed: lettertypeweergave).
 */
function ftsn_fonts_swap( $css ) {
	if ( $css === false ) {
		return false;
	}
	return preg_replace_callback(
		'#@font-face\s*\{([^}]*)\}#i',
		function ( $m ) {
			$body = preg_replace( '#font-display\s*:\s*[a-z]+\s*;?#i', '', $m[1] );
			return '@font-face{font-display:swap;' . trim( $body ) . '}';
		},
		$css
	);
}

/**
 * Een Google Fonts-stylesheet (css of css2) lokaal maken.
 * Resultaat: URL van het lokale CSS-bestand, of false.
 */
function ftsn_fonts_local_stylesheet( $google_url ) {
	$google_url = ftsn_fonts_abs_url( $google_url );
	$dir        = ftsn_fonts_dir();
	$key        = md5( $google_url . '|' . implode( ',', ftsn_fonts_subsets() ) );
	$name       = $key . '.css';
	$file       = $dir['path'] . '/' . $name;

	if ( file_exists( $file ) ) {
		return $dir['url'] . '/' . $name;
	}
	if ( get_transient( 'ftsn_fonts_fail_' . $key ) ) {
		return false; // Kortgeleden mislukt: een uur wachten.
	}

	// Moderne browser-UA, anders levert Google geen woff2.
	$res = wp_remote_get( $google_url, array(
		'timeout'    => 15,
		'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
	) );
	if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) !== 200 ) {
		set_transient( 'ftsn_fonts_fail_' . $key, 1, HOUR_IN_SECONDS );
		return false;
	}
	$css = wp_remote_retrieve_body( $res );

	// Alleen de gewenste subsets bewaren (Google zet /* latin */ boven elk blok).
	if ( preg_match( '#/\*\s*[a-z]#i', $css ) ) {
		$keep = ftsn_fonts_subsets();
		$css  = preg_replace_callback(
			'#/\*\s*([a-z\-\[\]0-9]+)\s*\*/\s*(@font-face\s*\{[^}]*\})#i',
			function ( $m ) use ( $keep ) {
				return in_array( strtolower( $m[1] ), $keep, true ) ? "/* {$m[1]} */\n{$m[2]}" : '';
			},
			$css
		);
	}

	$css = ftsn_fonts_swap( ftsn_fonts_localize_css( $css ) );
	if ( $css === false || trim( $css ) === '' ) {
		set_transient( 'ftsn_fonts_fail_' . $key, 1, HOUR_IN_SECONDS );
		return false;
	}

	wp_mkdir_p( $dir['path'] );
	if ( file_put_contents( $file, $css ) === false ) {
		return false;
	}
	return $dir['url'] . '/' . $name;
}

/**
 * HTML bewerken:
 * 1. <link rel="stylesheet"> naar fonts.googleapis.com -> lokale kopie.
 * 2. preconnect / dns-prefetch / preload naar Google -> weg.
 * 3. Inline @font-face met gstatic -> lokale bestanden.
 * 4. @import van Google Fonts in inline CSS -> lokale kopie (of weg).
 */
function ftsn_fonts_process( $html ) {
	if ( stripos( $html, 'fonts.googleapis.com' ) === false && stripos( $html, 'fonts.gstatic.com' ) === false ) {
		return $html;
	}

	// 1 + 2.
	$html = preg_replace_callback(
		'#<link\b[^>]*fonts\.(?:googleapis|gstatic)\.com[^>]*>\s*#i',
		function ( $m ) {
			$tag = $m[0];
			if ( preg_match( '#rel=(["\']?)stylesheet\1#i', $tag )
				&& preg_match( '#href=(["\'])((?:https?:)?//fonts\.googleapis\.com/[^"\']+)\1#i', $tag, $h ) ) {
				$local = ftsn_fonts_local_stylesheet( $h[2] );
				return $local ? str_replace( $h[2], esc_url( $local ), $tag ) : $tag;
			}
			// Een preload as=style naar Google Fonts (bijv. via Speed Optimizer) mag ook weg.
			return '';
		},
		$html
	);

	// 3.
	$html = preg_replace_callback(
		'#@font-face\s*\{[^}]*fonts\.gstatic\.com[^}]*\}#i',
		function ( $m ) {
			$css = ftsn_fonts_swap( ftsn_fonts_localize_css( $m[0] ) );
			return $css === false ? $m[0] : $css;
		},
		$html
	);

	// 4.
	$html = preg_replace_callback(
		'#@import\s+(?:url\(\s*)?[\'"]?((?:https?:)?//fonts\.googleapis\.com[^\'")\s;]*)[\'"]?\s*\)?\s*;?#i',
		function ( $m ) {
			$local = ftsn_fonts_local_stylesheet( $m[1] );
			return $local ? '@import url("' . esc_url( $local ) . '");' : $m[0];
		},
		$html
	);

	return $html;
}

/**
 * Lokale kopieën wissen. Bij het volgende bezoek worden ze opnieuw opgehaald
 * (handig na een ander lettertype in de builder).
 */
function ftsn_fonts_clear() {
	$dir = ftsn_fonts_dir();
	foreach ( array_merge( (array) glob( $dir['path'] . '/files/*' ), (array) glob( $dir['path'] . '/*.css' ) ) as $f ) {
		if ( is_file( $f ) ) {
			@unlink( $f ); // phpcs:ignore
		}
	}
	@rmdir( $dir['path'] . '/files' ); // phpcs:ignore
	@rmdir( $dir['path'] ); // phpcs:ignore
}

/**
 * Aantal lokaal opgeslagen fontbestanden (voor de instellingenpagina).
 */
function ftsn_fonts_count() {
	$dir = ftsn_fonts_dir();
	return array(
		'css'   => count( (array) glob( $dir['path'] . '/*.css' ) ),
		'files' => count( (array) glob( $dir['path'] . '/files/*' ) ),
	);
}
