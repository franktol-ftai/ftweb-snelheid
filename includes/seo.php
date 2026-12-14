<?php
/**
 * Meta-description als vangnet en de jQuery-wachtlus
 * (uit ftweb-site-fixes van De Ganzerik).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is er een SEO-plugin die zelf de meta-description regelt?
 */
function ftsn_has_seo_plugin() {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'SEOPRESS_VERSION' )
		|| defined( 'AIOSEO_VERSION' ) || class_exists( 'The_SEO_Framework\\Load' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' );
}

/**
 * Lighthouse SEO: "Document heeft geen meta-description". Alleen toevoegen
 * als de pagina er nog geen heeft en er geen SEO-plugin actief is.
 * Homepage: vaste tekst uit de instellingen (anders de slogan van de site).
 * Overige pagina's: de samenvatting, anders het begin van de tekst.
 */
function ftsn_meta_desc_process( $html ) {
	if ( ftsn_has_seo_plugin() ) {
		return $html;
	}
	$head_end = stripos( $html, '</head>' );
	if ( $head_end === false || preg_match( '#<meta\s[^>]*name=(["\'])description\1#i', substr( $html, 0, $head_end ) ) ) {
		return $html;
	}

	$desc = '';
	if ( is_front_page() ) {
		$desc = (string) ftsn_opt( 'meta_desc_home' );
	} elseif ( is_singular() ) {
		$post = get_queried_object();
		if ( $post && ! empty( $post->post_excerpt ) ) {
			$desc = $post->post_excerpt;
		} elseif ( $post && ! empty( $post->post_content ) ) {
			$desc = wp_trim_words( strip_shortcodes( $post->post_content ), 30, '' );
		}
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$desc = term_description();
	}
	if ( trim( wp_strip_all_tags( $desc ) ) === '' ) {
		$desc = is_front_page() || ! ftsn_opt( 'meta_desc_home' ) ? get_bloginfo( 'description' ) : ftsn_opt( 'meta_desc_home' );
	}

	$desc = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $desc ) ) );
	// Shortcodes van builders die strip_shortcodes niet kent ([ct_...], [et_pb_...]).
	$desc = trim( preg_replace( '/\[[^\]]*\]/', '', $desc ) );
	if ( $desc === '' ) {
		return $html;
	}
	if ( mb_strlen( $desc ) > 160 ) {
		$desc = preg_replace( '/\s+\S*$/u', '', mb_substr( $desc, 0, 157 ) ) . '...';
	}

	$tag = '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
	return substr_replace( $html, $tag . '</head>', $head_end, 7 );
}

/**
 * Als Speed Optimizer jQuery uitstelt ("Defer render-blocking JS"), draaien
 * inline scripts van Oxygen of plugins die jQuery meteen aanroepen te vroeg:
 * "jQuery is not defined". Deze lus laat ze wachten tot jQuery er is.
 * Zelfde markering als ftweb-site-fixes, zodat er nooit dubbel gewikkeld wordt.
 */
function ftsn_jquery_wait_process( $html ) {
	if ( strpos( $html, 'jQuery' ) === false && strpos( $html, '$(' ) === false ) {
		return $html;
	}
	return preg_replace_callback(
		'#<script\b(?![^>]*\bsrc=)([^>]*)>([\s\S]*?)</script>#i',
		function ( $m ) {
			$attrs = $m[1];
			$code  = $m[2];
			if ( preg_match( '/\btype\s*=\s*["\']([^"\']*)["\']/i', $attrs, $tm ) ) {
				$type = strtolower( trim( $tm[1] ) );
				if ( $type !== '' && $type !== 'text/javascript' && $type !== 'application/javascript' ) {
					return $m[0];
				}
			}
			if ( strpos( $code, 'jQuery' ) === false || strpos( $code, 'ftwebJqWait' ) !== false || stripos( $attrs, 'data-ftweb-nodelay' ) !== false ) {
				return $m[0];
			}
			$open  = "document.addEventListener('DOMContentLoaded',function(){(function ftwebJqWait(){if(window.jQuery){";
			$close = "}else{setTimeout(ftwebJqWait,25);}})();});";
			return '<script' . $attrs . '>' . $open . $code . $close . '</script>';
		},
		$html
	);
}
