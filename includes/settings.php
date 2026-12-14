<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Standaardwaarden. Veilig voor elke site: wat iets kapot kan maken
 * (jQuery Migrate, blok-CSS, scripts uitstellen) staat standaard uit.
 */
function ftsn_defaults() {
	return array(
		'fonts'           => 1,
		'fonts_subsets'   => 'latin,latin-ext',
		'emoji'           => 1,
		'oembed'          => 1,
		'dashicons'       => 1,
		'head_cleanup'    => 1,
		'jquery_migrate'  => 0,
		'block_css'       => 0,
		'global_styles'   => 0,
		'lcp'             => 1,
		'lcp_match'       => '',
		'preloads'        => '',
		'preloads_home'   => '',
		'css_async'       => '',
		'css_remove'      => '',
		'viewport'        => 1,
		'main_landmark'   => 1,
		'aria_labels'     => 1,
		'img_dims'        => 0,
		'extra_css'       => '',
		'alt_fill'        => 1,
		'webp'            => 1,
		'auto_css'        => '',
		'auto_contrast'   => '',
		'auto_global'     => '',
		'divi_fixes'      => 1,
		'meta_desc'       => 1,
		'meta_desc_home'  => '',
		'jquery_wait'     => 0,
		'preconnects'     => '',
		'delay'           => 0,
		'delay_patterns'  => "googletagmanager.com\ngoogle-analytics.com\ngtag(\nconnect.facebook.net\nfbq(\nclarity.ms\nhotjar.com\ntrustindex.io",
		'delay_timeout'   => 0,
	);
}

function ftsn_settings( $reset = false ) {
	static $cache = null;
	if ( $reset ) {
		$cache = null;
	}
	if ( $cache === null ) {
		$saved = get_option( 'ftsn_settings', null );
		if ( $saved === null ) {
			// Overstap van 1.0/1.1 (optie heette toen ftws_settings).
			$old = get_option( 'ftws_settings', null );
			if ( is_array( $old ) && isset( $old['delay_patterns'] ) ) {
				update_option( 'ftsn_settings', $old );
				delete_option( 'ftws_settings' );
				$saved = $old;
			} else {
				$saved = array();
			}
		}
		$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), ftsn_defaults() );
	}
	return $cache;
}

function ftsn_opt( $key ) {
	$s = ftsn_settings();
	return isset( $s[ $key ] ) ? $s[ $key ] : null;
}

/**
 * Tekstvak met één waarde per regel omzetten naar een lijst.
 */
function ftsn_lines( $key ) {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) ftsn_opt( $key ) ) as $line ) {
		$line = trim( $line );
		if ( $line !== '' && strpos( $line, '#' ) !== 0 ) {
			$out[] = $line;
		}
	}
	return $out;
}

function ftsn_sanitize( $in ) {
	$d   = ftsn_defaults();
	$out = array();
	$in  = is_array( $in ) ? $in : array();
	foreach ( $d as $key => $default ) {
		if ( is_int( $default ) ) {
			$out[ $key ] = isset( $in[ $key ] ) ? absint( $in[ $key ] ) : 0;
		} else {
			$out[ $key ] = isset( $in[ $key ] ) ? sanitize_textarea_field( wp_unslash( $in[ $key ] ) ) : '';
		}
	}
	$out['delay_timeout'] = min( 30, $out['delay_timeout'] );
	$out['extra_css']     = isset( $in['extra_css'] ) ? wp_strip_all_tags( wp_unslash( $in['extra_css'] ) ) : '';
	// auto_* wordt alleen door de meting gezet, niet via het formulier: bewaren.
	$prev = get_option( 'ftsn_settings', array() );
	foreach ( array( 'auto_css', 'auto_contrast', 'auto_global' ) as $k ) {
		if ( isset( $in[ $k ] ) ) {
			$out[ $k ] = wp_strip_all_tags( wp_unslash( $in[ $k ] ) );
		} else {
			$out[ $k ] = is_array( $prev ) && isset( $prev[ $k ] ) ? $prev[ $k ] : '';
		}
	}
	if ( trim( $out['fonts_subsets'] ) === '' ) {
		$out['fonts_subsets'] = $d['fonts_subsets'];
	}
	return $out;
}

/**
 * Is de oude losse fonts-plugin nog actief? Dan doen we niets met fonts,
 * anders lopen ze elkaar in de weg.
 */
function ftsn_old_fonts_plugin_active() {
	if ( function_exists( 'ftweb_lf_dir' ) || function_exists( 'ftweb_local_fonts_faces' ) ) {
		return true; // Molenbouwers- of Een Gezond Gebit-versie.
	}
	// Alle oude versies (ook De Ganzerik) staan in ftweb-local-fonts/ftweb-local-fonts.php.
	return in_array( 'ftweb-local-fonts/ftweb-local-fonts.php', (array) get_option( 'active_plugins', array() ), true );
}
