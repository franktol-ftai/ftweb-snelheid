<?php
/**
 * WordPress-extra's die bezoekers niet nodig hebben.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', function () {
	if ( is_admin() ) {
		return;
	}

	// Emoji-script en -CSS (browsers tonen emoji zelf).
	if ( ftsn_opt( 'emoji' ) ) {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'emoji_svg_url', '__return_false' );
		add_filter( 'wp_resource_hints', function ( $urls, $type ) {
			if ( $type === 'dns-prefetch' ) {
				$urls = array_filter( $urls, function ( $u ) {
					return strpos( is_array( $u ) ? (string) ( $u['href'] ?? '' ) : (string) $u, 's.w.org' ) === false;
				} );
			}
			return $urls;
		}, 10, 2 );
	}

	// oEmbed-ontdekking en wp-embed.js (andere sites insluiten blijft werken).
	if ( ftsn_opt( 'oembed' ) ) {
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		add_action( 'wp_footer', function () {
			wp_dequeue_script( 'wp-embed' );
		}, 1 );
	}

	// Overbodige regels in de head.
	if ( ftsn_opt( 'head_cleanup' ) ) {
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		add_filter( 'the_generator', '__return_empty_string' );
	}
} );

add_action( 'wp_enqueue_scripts', function () {
	// Dashicons alleen voor ingelogde gebruikers (adminbalk).
	if ( ftsn_opt( 'dashicons' ) && ! is_user_logged_in() ) {
		wp_dequeue_style( 'dashicons' );
		wp_deregister_style( 'dashicons' );
	}

	// Gutenberg-blok-CSS: alleen uit op sites die geen blokken gebruiken (Oxygen, Divi 4).
	if ( ftsn_opt( 'block_css' ) ) {
		foreach ( array( 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'wc-blocks-style' ) as $h ) {
			wp_dequeue_style( $h );
		}
	}

	// Global styles / SVG-filters van theme.json.
	if ( ftsn_opt( 'global_styles' ) ) {
		wp_dequeue_style( 'global-styles' );
		remove_action( 'wp_body_open', 'wp_global_styles_render_svg_filters' );
	}
}, 100 );

// jQuery Migrate weg op de voorkant (alleen als geen plugin oude jQuery-code gebruikt).
add_action( 'wp_default_scripts', function ( $scripts ) {
	if ( is_admin() || ! ftsn_opt( 'jquery_migrate' ) || ! isset( $scripts->registered['jquery'] ) ) {
		return;
	}
	$jq = $scripts->registered['jquery'];
	if ( $jq->deps ) {
		$jq->deps = array_values( array_diff( $jq->deps, array( 'jquery-migrate' ) ) );
	}
} );
