<?php
/**
 * Afbeeldingen: ontbrekende alt-teksten aanvullen en WebP-versies gebruiken.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * Alt-teksten
 * ---------------------------------------------------------------------- */

/**
 * Leesbare tekst van een bestandsnaam of titel: "slide2-debranderij" wordt
 * "Slide2 debranderij". Afmetingen en extensies gaan eraf.
 */
function ftsn_alt_from_name( $name ) {
	$name = preg_replace( '#\.[a-z0-9]{2,4}$#i', '', basename( strtok( (string) $name, '?' ) ) );
	$name = preg_replace( '#-(\d+x\d+|scaled|e\d{10,})$#i', '', $name );
	$name = trim( preg_replace( '#[\s_\-]+#', ' ', $name ) );
	if ( $name === '' || preg_match( '#^(img|image|dsc|dscn|photo|foto|screenshot)?\s?\d*$#i', $name ) ) {
		return '';
	}
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) . mb_substr( $name, 1 ) : ucfirst( $name );
}

/**
 * Afbeeldingen zonder alt-attribuut (of met een lege alt in een link) krijgen
 * de alt uit de mediabibliotheek, anders de titel, anders de bestandsnaam.
 * Een bewust lege alt="" buiten een link (decoratief) blijft staan.
 */
function ftsn_alt_process( $html ) {
	$body_pos = stripos( $html, '<body' );
	if ( $body_pos === false ) {
		return $html;
	}
	$head = substr( $html, 0, $body_pos );
	$body = substr( $html, $body_pos );

	$body = preg_replace_callback(
		'#(<a\b[^>]*>\s*(?:<[^a/][^>]*>\s*)*)?<img\b[^>]*>#i',
		function ( $m ) {
			$full    = $m[0];
			$in_link = ! empty( $m[1] );
			$img     = $in_link ? substr( $full, strlen( $m[1] ) ) : $full;
			$has_alt = preg_match( '#\salt=(["\'])(.*?)\1#is', $img, $a );
			if ( $has_alt && ( trim( $a[2] ) !== '' || ! $in_link ) ) {
				return $full;
			}
			$alt = '';
			if ( preg_match( '#\bwp-image-(\d+)\b#', $img, $id ) ) {
				$alt = trim( (string) get_post_meta( (int) $id[1], '_wp_attachment_image_alt', true ) );
				if ( $alt === '' ) {
					$alt = ftsn_alt_from_name( get_the_title( (int) $id[1] ) );
				}
			}
			if ( $alt === '' ) {
				foreach ( array( 'data-lazy-src', 'data-src', 'src' ) as $attr ) {
					if ( preg_match( '#\s' . $attr . '=(["\'])([^"\']+)\1#i', $img, $s ) && strpos( $s[2], 'data:' ) !== 0 ) {
						$alt = ftsn_alt_from_name( $s[2] );
						break;
					}
				}
			}
			if ( $alt === '' ) {
				return $full;
			}
			// Achteraan in de tag: WP Rocket / AccelerateWP lazy load gooit een alt
			// direct na <img weg bij het herschrijven (in de noscript-kopie bleef hij staan).
			$new = $has_alt
				? preg_replace( '#\salt=(["\'])(.*?)\1#is', ' alt="' . esc_attr( $alt ) . '"', $img, 1 )
				: preg_replace( '#\s*/?>$#', ' alt="' . esc_attr( $alt ) . '"$0', $img, 1 );
			return ( $in_link ? $m[1] : '' ) . $new;
		},
		$body
	);
	return $head . $body;
}

/* -------------------------------------------------------------------------
 * WebP
 * ---------------------------------------------------------------------- */

/**
 * Pad op schijf van een afbeelding in uploads, of false.
 */
function ftsn_upload_path( $url ) {
	static $up = null;
	if ( $up === null ) {
		$u  = wp_upload_dir( null, false );
		$up = array( untrailingslashit( set_url_scheme( $u['baseurl'], 'https' ) ), untrailingslashit( set_url_scheme( $u['baseurl'], 'http' ) ), untrailingslashit( wp_make_link_relative( $u['baseurl'] ) ), untrailingslashit( $u['basedir'] ) );
	}
	$url = html_entity_decode( strtok( $url, '?#' ) );
	if ( strpos( $url, '//' ) === 0 ) {
		$url = 'https:' . $url;
	}
	foreach ( array( $up[0], $up[1], $up[2] ) as $base ) {
		if ( $base !== '' && strpos( $url, $base . '/' ) === 0 ) {
			$path = $up[3] . substr( $url, strlen( $base ) );
			return strpos( $path, '..' ) === false ? $path : false;
		}
	}
	return false;
}

/**
 * Zet in de HTML elke jpg/png uit uploads om naar de .webp-versie ernaast
 * (bestand.jpg.webp), als die bestaat. Geldt voor src, srcset, data-lazy-*
 * en url() in inline CSS (Divi zet achtergronden inline).
 */
function ftsn_webp_process( $html ) {
	static $exists = array();
	$count = 0;
	return preg_replace_callback(
		'#((?:https?:)?//[^\s"\'()<>,]+|/wp-content/[^\s"\'()<>,]+)\.(jpe?g|png)(?=[\s"\'),?])#i',
		function ( $m ) use ( &$exists, &$count ) {
			$url = $m[1] . '.' . $m[2];
			if ( ! isset( $exists[ $url ] ) ) {
				if ( $count++ > 400 ) {
					return $m[0];
				}
				$path            = ftsn_upload_path( $url );
				$exists[ $url ] = $path && is_file( $path . '.webp' ) && filemtime( $path . '.webp' ) >= filemtime( $path );
			}
			return $exists[ $url ] ? $url . '.webp' : $m[0];
		},
		$html
	);
}

/**
 * Eén afbeelding omzetten naar WebP (bestand.jpg.webp). Grote afbeeldingen
 * worden verkleind tot 2560 px breed. Geeft array( oud KB, nieuw KB ) of false.
 */
function ftsn_webp_convert( $path ) {
	if ( ! is_file( $path ) || ! preg_match( '#\.(jpe?g|png)$#i', $path ) ) {
		return false;
	}
	$target = $path . '.webp';
	if ( is_file( $target ) && filemtime( $target ) >= filemtime( $path ) ) {
		return array( (int) round( filesize( $path ) / 1024 ), (int) round( filesize( $target ) / 1024 ) );
	}
	$editor = wp_get_image_editor( $path );
	if ( is_wp_error( $editor ) ) {
		return false;
	}
	$size = $editor->get_size();
	if ( ! empty( $size['width'] ) && $size['width'] > 2560 ) {
		$editor->resize( 2560, null, false );
	}
	$editor->set_quality( 80 );
	$saved = $editor->save( $target, 'image/webp' );
	if ( is_wp_error( $saved ) || ! is_file( $target ) ) {
		return false;
	}
	// Groter dan het origineel (kleine PNG's): niet gebruiken.
	if ( filesize( $target ) >= filesize( $path ) ) {
		@unlink( $target ); // phpcs:ignore
		return false;
	}
	return array( (int) round( filesize( $path ) / 1024 ), (int) round( filesize( $target ) / 1024 ) );
}

/**
 * Kan de server WebP maken?
 */
function ftsn_webp_supported() {
	return function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
}

/**
 * Alle jpg/png uit uploads die in deze HTML voorkomen omzetten (max. $max).
 * Geeft array( aantal, KB voor, KB na ).
 */
function ftsn_webp_convert_html( $html, $max = 40 ) {
	if ( ! preg_match_all( '#((?:https?:)?//[^\s"\'()<>,]+|/wp-content/[^\s"\'()<>,]+)\.(jpe?g|png)(?=[\s"\'),?])#i', $html, $m ) ) {
		return array( 0, 0, 0 );
	}
	$done = array();
	$n    = 0;
	$kb0  = 0;
	$kb1  = 0;
	$t0   = time();
	foreach ( array_unique( $m[0] ) as $url ) {
		$path = ftsn_upload_path( $url );
		if ( ! $path || isset( $done[ $path ] ) || ! is_file( $path ) ) {
			continue;
		}
		$done[ $path ] = true;
		$r             = ftsn_webp_convert( $path );
		if ( $r ) {
			$n++;
			$kb0 += $r[0];
			$kb1 += $r[1];
		}
		if ( $n >= $max || time() - $t0 > 25 ) {
			break;
		}
	}
	return array( $n, $kb0, $kb1 );
}
