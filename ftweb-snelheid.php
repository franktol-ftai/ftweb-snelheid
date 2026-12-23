<?php
/**
 * Plugin Name:       FTWeb Snelheid
 * Plugin URI:        https://ftweb.nl
 * Description:       Algemene PageSpeed-plugin voor alle FTWeb-sites: Google Fonts lokaal, WordPress-extra's uit, LCP-afbeelding voorrang, preloads, CSS niet-blokkerend, scripts van derden uitstellen en toegankelijkheidsfixes. Alles per site aan of uit te zetten onder Instellingen > FTWeb Snelheid.
 * Version:           1.4.3
 * Author:            FT Webdiensten
 * Author URI:        https://ftweb.nl
 * License:           GPL-2.0-or-later
 * Requires at least: 5.8
 * Requires PHP:      7.2
 * Text Domain:       ftweb-snelheid
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FTSN_VERSION', '1.4.3' );
define( 'FTSN_FILE', __FILE__ );
define( 'FTSN_DIR', plugin_dir_path( __FILE__ ) );

require_once FTSN_DIR . 'includes/settings.php';
require_once FTSN_DIR . 'includes/fonts.php';
require_once FTSN_DIR . 'includes/cleanup.php';
require_once FTSN_DIR . 'includes/frontend.php';
require_once FTSN_DIR . 'includes/a11y.php';
require_once FTSN_DIR . 'includes/seo.php';
require_once FTSN_DIR . 'includes/images.php';
require_once FTSN_DIR . 'includes/divi.php';
require_once FTSN_DIR . 'includes/autoscan.php';
require_once FTSN_DIR . 'includes/admin.php';

/*
 * Automatische updates vanuit GitHub (releases van franktol-ftai/ftweb-snelheid),
 * net als FTWeb Site Status. De workflow hangt ftweb-snelheid.zip aan elke release.
 * Bij een privé-repo: define( 'FTSN_GITHUB_TOKEN', '...' ); in wp-config.php met een
 * fine-grained token dat alleen Contents: read op deze repo heeft.
 */
require_once FTSN_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';
$ftsn_updater = \YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
	'https://github.com/franktol-ftai/ftweb-snelheid/',
	__FILE__,
	'ftweb-snelheid'
);
$ftsn_updater->getVcsApi()->enableReleaseAssets( '/ftweb-snelheid\.zip/' );
if ( defined( 'FTSN_GITHUB_TOKEN' ) && FTSN_GITHUB_TOKEN ) {
	$ftsn_updater->setAuthentication( FTSN_GITHUB_TOKEN );
}

/**
 * Bezig in een pagebuilder of preview? Dan blijven we overal vanaf.
 */
function ftsn_is_builder() {
	foreach ( array( 'et_fb', 'et_pb_preview', 'ct_builder', 'oxygen_iframe', 'elementor-preview', 'fl_builder', 'bricks', 'breakdance', 'breakdance_iframe', 'customize_changeset_uuid' ) as $p ) {
		if ( isset( $_GET[ $p ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return true;
		}
	}
	return is_customize_preview();
}

/**
 * Hoort deze aanvraag bij de voorkant van de site (een gewone pagina)?
 */
function ftsn_is_frontend_request() {
	if ( isset( $_GET['ftsn_scan'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return false; // Automatisch instellen bekijkt de pagina zonder onze bewerkingen.
	}
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return false;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return false;
	}
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		return false;
	}
	if ( is_feed() || is_robots() || is_trackback() ) {
		return false;
	}
	return ! ftsn_is_builder();
}

/**
 * Eén output buffer voor alle HTML-bewerkingen, zodat de volgorde vastligt:
 * 1. lokale fonts, 2. toegankelijkheid, 3. afmetingen, 4. LCP-afbeelding, 5. scripts uitstellen.
 */
add_action( 'template_redirect', function () {
	if ( ! ftsn_is_frontend_request() ) {
		return;
	}
	ob_start( 'ftsn_process_html' );
}, 0 );

function ftsn_process_html( $html ) {
	if ( ! is_string( $html ) || $html === '' || stripos( $html, '<html' ) === false ) {
		return $html; // Geen HTML-pagina (JSON, XML, leeg).
	}
	if ( ftsn_opt( 'fonts' ) && ! ftsn_old_fonts_plugin_active() ) {
		$html = ftsn_fonts_process( $html );
	}
	$html = ftsn_a11y_process( $html );
	if ( ftsn_opt( 'meta_desc' ) ) {
		$html = ftsn_meta_desc_process( $html );
	}
	if ( ftsn_opt( 'jquery_wait' ) ) {
		$html = ftsn_jquery_wait_process( $html );
	}
	if ( ftsn_opt( 'divi_fixes' ) ) {
		$html = ftsn_divi_multiview_process( $html );
	}
	if ( ftsn_opt( 'alt_fill' ) ) {
		$html = ftsn_alt_process( $html );
	}
	if ( ftsn_opt( 'webp' ) ) {
		$html = ftsn_webp_process( $html );
	}
	if ( ftsn_opt( 'img_dims' ) ) {
		$html = ftsn_img_dims_process( $html );
	}
	if ( ftsn_opt( 'lcp' ) ) {
		$html = ftsn_lcp_process( $html );
	}
	if ( ftsn_opt( 'delay' ) && ! is_user_logged_in() ) {
		$html = ftsn_delay_process( $html );
	}
	return $html;
}

register_deactivation_hook( __FILE__, 'ftsn_fonts_clear' );
