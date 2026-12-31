<?php
/**
 * Automatisch instellen: de plugin haalt de homepage op (zonder eigen
 * bewerkingen) en leidt daaruit af wat er per site ingesteld moet worden.
 *
 * - LCP: eerste beeldvullende afbeelding of CSS-achtergrond na de header.
 * - Scripts van derden die uitgesteld kunnen worden (nooit cookiebanners).
 * - Icoon-CSS niet-blokkerend, ongebruikte genericons weg.
 * - Dashicons: aan laten als de site ze zelf gebruikt.
 * - Gutenberg-blok-CSS: uit als er nergens blokken gebruikt worden.
 * - Conflict met "Delay JavaScript" van WP Rocket / AccelerateWP.
 *
 * De velden blijven daarna gewoon met de hand aan te passen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bekende scripts van derden die veilig tot de eerste interactie kunnen wachten.
 * Patroon => naam voor het rapport.
 */
function ftsn_scan_known_scripts() {
	return array(
		'recaptcha'              => 'Google reCAPTCHA',
		'googletagmanager.com'   => 'Google Tag Manager / Analytics',
		'google-analytics.com'   => 'Google Analytics',
		'gtag('                  => 'Google Analytics (gtag)',
		'connect.facebook.net'   => 'Meta Pixel',
		'fbq('                   => 'Meta Pixel',
		'clarity.ms'             => 'Microsoft Clarity',
		'hotjar.com'             => 'Hotjar',
		'trustindex.io'          => 'Trustindex reviews',
		'embed.tawk.to'          => 'Tawk.to chat',
		'livechatinc.com'        => 'LiveChat',
		'widget.intercom.io'     => 'Intercom',
		'client.crisp.chat'      => 'Crisp chat',
		'code.tidio.co'          => 'Tidio chat',
		'leadinfo.net'           => 'Leadinfo',
		'snap.licdn.com'         => 'LinkedIn Insight',
		'analytics.tiktok.com'   => 'TikTok Pixel',
		'js.hs-scripts.com'      => 'HubSpot',
		'chimpstatic.com'        => 'Mailchimp',
		'static.addtoany.com'    => 'AddToAny',
		'platform.twitter.com'   => 'X/Twitter-widget',
	);
}

/**
 * HTML van de eigen homepage ophalen, zonder bewerkingen van deze plugin
 * en buiten de paginacache (querystring).
 */
function ftsn_scan_fetch( $url ) {
	// Twee pogingen: een afgebroken verbinding (cURL 56, "unexpected eof") is vaak tijdelijk.
	for ( $try = 1; $try <= 2; $try++ ) {
		$res = wp_remote_get(
			add_query_arg( 'ftsn_scan', time(), $url ),
			array(
				'timeout'    => 20,
				'sslverify'  => false,
				'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
			)
		);
		if ( ! is_wp_error( $res ) ) {
			break;
		}
		if ( $try === 1 ) {
			sleep( 1 );
		}
	}
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'ftsn_fetch', 'De homepage kon niet worden opgehaald: ' . $res->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = wp_remote_retrieve_body( $res );
	if ( $code !== 200 || stripos( $body, '<body' ) === false ) {
		return new WP_Error( 'ftsn_fetch', 'De homepage gaf HTTP ' . $code . ' terug (mogelijk houdt een beveiligingsplugin of Cloudflare de aanvraag van de server zelf tegen).' );
	}
	return $body;
}

/**
 * De homepage zoals bezoekers hem krijgen (mét paginacache en optimalisaties
 * van WP Rocket / AccelerateWP), om te zien wat die echt doen.
 */
function ftsn_scan_fetch_cached_home() {
	$res = wp_remote_get( home_url( '/' ), array( 'timeout' => 20, 'sslverify' => false, 'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36' ) );
	return is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
}

/**
 * Een URL van de eigen site naar een pad op schijf. False als dat niet kan.
 */
function ftsn_scan_url_to_path( $url ) {
	$url = strtok( html_entity_decode( $url ), '?#' );
	if ( strpos( $url, '//' ) === 0 ) {
		$url = 'https:' . $url;
	}
	$map = array(
		content_url()  => WP_CONTENT_DIR,
		includes_url() => ABSPATH . WPINC . '/',
		site_url( '/' ) => ABSPATH,
	);
	foreach ( $map as $base => $dir ) {
		foreach ( array( set_url_scheme( $base, 'https' ), set_url_scheme( $base, 'http' ), wp_make_link_relative( $base ) ) as $b ) {
			$b = untrailingslashit( $b );
			if ( $b !== '' && strpos( $url, $b . '/' ) === 0 ) {
				$path = untrailingslashit( $dir ) . substr( $url, strlen( $b ) );
				return ( strpos( $path, '..' ) === false && is_file( $path ) ) ? $path : false;
			}
		}
	}
	return false;
}

/**
 * Alle CSS van de pagina: inline <style> en eigen stylesheets (van schijf).
 */
function ftsn_scan_collect_css( $html ) {
	$css = '';
	if ( preg_match_all( '#<style\b[^>]*>(.*?)</style>#is', $html, $m ) ) {
		$css .= implode( "\n", $m[1] );
	}
	if ( preg_match_all( '#<link\b[^>]*>#i', $html, $links ) ) {
		$n = 0;
		foreach ( $links[0] as $tag ) {
			if ( ! preg_match( '#rel=(["\'])(stylesheet|preload)\1#i', $tag ) || ! preg_match( '#href=(["\'])([^"\']+\.css[^"\']*)\1#i', $tag, $h ) ) {
				continue;
			}
			$path = ftsn_scan_url_to_path( $h[2] );
			if ( $path && filesize( $path ) < 1500000 && $n++ < 25 ) {
				$css .= "\n" . file_get_contents( $path ); // phpcs:ignore
			}
		}
	}
	return $css;
}

/**
 * Achtergrondafbeelding uit een CSS-blok. Gradients en data-URI's tellen niet.
 */
function ftsn_scan_bg_from_decl( $decl ) {
	if ( preg_match_all( '#url\(\s*[\'"]?([^\'")]+)[\'"]?\s*\)#i', $decl, $u ) ) {
		foreach ( $u[1] as $url ) {
			if ( strpos( $url, 'data:' ) !== 0 && preg_match( '#\.(jpe?g|png|webp|avif|gif)(\?|$)#i', $url ) ) {
				return $url;
			}
		}
	}
	return '';
}

/**
 * Zoek de CSS-regel met een achtergrondafbeelding voor een class of id.
 * Alleen regels buiten @media-blokken voor kleine schermen tellen als eerste keus.
 */
function ftsn_scan_bg_for_selector( $css, $sel ) {
	$q = preg_quote( $sel, '#' );
	if ( ! preg_match_all( '#' . $q . '(?![\w-])\s*(?:,[^{}]*)?\{([^}]*)\}#', $css, $m, PREG_OFFSET_CAPTURE ) ) {
		return '';
	}
	foreach ( $m[1] as $decl ) {
		if ( stripos( $decl[0], 'background' ) === false ) {
			continue;
		}
		$url = ftsn_scan_bg_from_decl( $decl[0] );
		if ( $url ) {
			return $url;
		}
	}
	return '';
}

/**
 * Vind de LCP-kandidaat: het eerste grote beeld na de header.
 * Geeft array( 'type' => 'img'|'bg', 'url' => ... ) of null.
 */
function ftsn_scan_find_hero( $html, $css ) {
	$start = false;
	foreach ( array( 'id="main-content"', "id='main-content'", 'ct-inner-content', '<main', 'id="content"', '</header>' ) as $marker ) {
		$p = stripos( $html, $marker );
		if ( $p !== false ) {
			$start = $p;
			break;
		}
	}
	if ( $start === false ) {
		$start = (int) stripos( $html, '<body' );
	}
	$window = substr( $html, $start, 20000 );

	if ( ! preg_match_all( '#<(div|section|header|figure|img|a|span)\b[^>]*>#i', $window, $tags ) ) {
		return null;
	}
	$skip_class = '#^(clearfix|et_pb_(section|row|column|module|with_background|with_border|css_mix_blend_mode_passthrough|gutters\d|fullwidth_section)|et_section_regular|et_had_animation|et-l|et-l--post|et_builder_inner_content|et_pb_row_inner|ct-section-inner-wrap|elementor-(element|widget-wrap|container)|e-con|e-flex|wp-block-group)$#';

	foreach ( array_slice( $tags[0], 0, 80 ) as $tag ) {
		// Afbeelding.
		if ( stripos( $tag, '<img' ) === 0 ) {
			if ( preg_match( '#(logo|icon|avatar|emoji|gravatar|\.svg)#i', $tag ) ) {
				continue;
			}
			if ( preg_match( '#\bwidth=["\']?(\d+)#i', $tag, $w ) && (int) $w[1] > 0 && (int) $w[1] < 300 ) {
				continue;
			}
			$src = '';
			foreach ( array( 'data-lazy-src', 'data-src', 'src' ) as $attr ) {
				if ( preg_match( '#\s' . $attr . '=(["\'])([^"\']+)\1#i', $tag, $s ) && strpos( $s[2], 'data:' ) !== 0 ) {
					$src = $s[2];
					break;
				}
			}
			if ( $src ) {
				return array( 'type' => 'img', 'url' => $src );
			}
			continue;
		}
		// Inline achtergrond.
		if ( preg_match( '#\sstyle=(["\'])([^"\']*background[^"\']*)\1#i', $tag, $st ) ) {
			$url = ftsn_scan_bg_from_decl( html_entity_decode( $st[2] ) );
			if ( $url ) {
				return array( 'type' => 'bg', 'url' => $url );
			}
		}
		// Lazy achtergrond (WP Rocket, Divi, LiteSpeed).
		if ( preg_match( '#\sdata-(?:bg|background|lazy-bg|bg-image)=(["\'])([^"\']+)\1#i', $tag, $lb ) ) {
			$url = ftsn_scan_bg_from_decl( 'url(' . $lb[2] . ')' );
			if ( $url ) {
				return array( 'type' => 'bg', 'url' => $url );
			}
		}
		// Achtergrond via CSS op id of class.
		$sels = array();
		if ( preg_match( '#\sid=(["\'])([^"\']+)\1#i', $tag, $id ) ) {
			$sels[] = '#' . $id[2];
		}
		if ( preg_match( '#\sclass=(["\'])([^"\']+)\1#i', $tag, $cl ) ) {
			foreach ( preg_split( '#\s+#', trim( $cl[2] ) ) as $c ) {
				if ( $c !== '' && ! preg_match( $skip_class, $c ) ) {
					$sels[] = '.' . $c;
				}
			}
		}
		foreach ( $sels as $sel ) {
			$url = ftsn_scan_bg_for_selector( $css, $sel );
			if ( $url ) {
				return array( 'type' => 'bg', 'url' => $url );
			}
		}
	}
	return null;
}

/**
 * Gebruiken pagina's of berichten Gutenberg-blokken?
 */
function ftsn_scan_uses_blocks() {
	if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
		return true;
	}
	$q = new WP_Query( array(
		'post_type'      => array( 'post', 'page' ),
		'post_status'    => 'publish',
		'posts_per_page' => 40,
		'orderby'        => 'modified',
		'no_found_rows'  => true,
	) );
	foreach ( $q->posts as $p ) {
		if ( has_blocks( $p->post_content ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Staat "Delay JavaScript" van WP Rocket / AccelerateWP aan?
 */
function ftsn_scan_rocket_delay( $html = '' ) {
	$o = get_option( 'wp_rocket_settings' );
	if ( ! is_array( $o ) || empty( $o['delay_js'] ) ) {
		return false;
	}
	// Alleen als het ook echt gebeurt: AccelerateWP heeft de optie soms aan
	// zonder dat er scripts worden uitgesteld (debranderij.nl).
	return (bool) preg_match( '#rocketlazyloadscript|data-rocket-src|rocket-delay-js#i', $html );
}

/**
 * Relatief pad maken van een URL op de eigen site (voor de preload).
 */
function ftsn_scan_relative( $url ) {
	$url = html_entity_decode( $url );
	if ( strpos( $url, '//' ) === 0 ) {
		$url = 'https:' . $url;
	}
	$home = wp_parse_url( home_url(), PHP_URL_HOST );
	$host = wp_parse_url( $url, PHP_URL_HOST );
	if ( $host && $home && strcasecmp( $host, $home ) === 0 ) {
		return wp_make_link_relative( $url );
	}
	return $url;
}

/**
 * De scan zelf. Past de instellingen aan en bewaart een rapport.
 */
function ftsn_autoscan( $html = null, $live = null ) {
	if ( $html === null ) {
		$html = ftsn_scan_fetch( home_url( '/' ) );
	}
	if ( is_wp_error( $html ) ) {
		// De server kan zichzelf niet bereiken (loopback): de instellingenpagina laat de browser de HTML ophalen.
		$report = array( 'time' => time(), 'error' => $html->get_error_message(), 'lines' => array(), 'browser' => 1 );
		update_option( 'ftsn_scan', $report, false );
		return $report;
	}

	$s     = ftsn_settings();
	$lines = array();
	$css   = ftsn_scan_collect_css( $html );
	$body  = substr( $html, (int) stripos( $html, '<body' ) );

	// 1. LCP.
	$hero = ftsn_scan_find_hero( $html, $css );
	if ( $hero && $hero['type'] === 'bg' ) {
		$rel                = ftsn_scan_relative( $hero['url'] );
		$s['lcp']           = 1;
		$s['lcp_match']     = 'geen';
		$s['preloads_home'] = $rel;
		$lines[]            = array( 'ok', 'Hero op de homepage is een achtergrondafbeelding: <code>' . esc_html( basename( strtok( $rel, '?' ) ) ) . '</code>. Die wordt op de homepage vooraf geladen; geen enkele &lt;img&gt; krijgt nog voorrang.' );
	} elseif ( $hero && $hero['type'] === 'img' ) {
		$file               = basename( strtok( $hero['url'], '?' ) );
		$match              = preg_replace( '#-\d+x\d+(?=\.[a-z]+$)#i', '', $file ); // Ook de verkleinde versies.
		$match              = preg_replace( '#\.[a-z0-9]+$#i', '', $match );
		$s['lcp']           = 1;
		$s['lcp_match']     = $match;
		$s['preloads_home'] = '';
		$lines[]            = array( 'ok', 'LCP-afbeelding op de homepage: <code>' . esc_html( $file ) . '</code>. Die krijgt voorrang en wordt niet lazy geladen.' );
	} else {
		$s['lcp_match'] = '';
		$lines[]        = array( 'info', 'Geen duidelijke hero-afbeelding gevonden; de LCP is waarschijnlijk tekst. Automatische keuze blijft aan.' );
	}
	if ( $hero ) {
		$path = ftsn_scan_url_to_path( $hero['url'] );
		if ( $path ) {
			$kb = (int) round( filesize( $path ) / 1024 );
			if ( $kb > 250 || preg_match( '#\.png$#i', $path ) ) {
				$lines[] = array( 'warn', 'De hero-afbeelding is ' . $kb . ' KB' . ( preg_match( '#\.png$#i', $path ) ? ' en een PNG' : '' ) . '. Als WebP van maximaal 1920 px breed is dat meestal 100 tot 200 KB, en dat scheelt direct in de LCP.' );
			}
		}
	}

	// 2. Wat doet een andere optimalisatieplugin (WP Rocket / AccelerateWP) in de echte pagina?
	if ( $live === null ) {
		$live = ftsn_scan_fetch_cached_home();
	}
	if ( $live !== '' ) {
		if ( strpos( $live, 'var(--wpr-bg-' ) !== false ) {
			$lines[] = array( 'warn', '<strong>WP Rocket / AccelerateWP laadt achtergrondafbeeldingen lazy</strong>, ook de hero bovenaan. Dat vertraagt de LCP flink. Zet in die plugin <em>LazyLoad voor CSS-achtergronden</em> uit.' );
		}
		if ( preg_match( '#<script[^>]*rocketlazyloadscript[^>]*(cookie-law-info|cookieyes|complianz|cmplz|cookiebot|ftsn-a11y|Divi/js/scripts|et-core-common)#i', $live ) ) {
			$lines[] = array( 'warn', '<strong>"Delay JavaScript" van WP Rocket / AccelerateWP stelt ook scripts uit die de pagina zelf nodig heeft</strong> (cookiebanner, Divi, toegankelijkheid). De pagina verspringt dan en de cookiebanner komt te laat. Zet <em>Delay JavaScript</em> daar uit; deze plugin stelt alleen scripts van derden uit.' );
		}
		if ( preg_match( '#id="wpr-usedcss"|data-wpr-usedcss|rocket-critical-css#i', $live ) ) {
			$lines[] = array( 'info', '"Remove Unused CSS" van WP Rocket / AccelerateWP staat aan. Geeft dat verschuivingen of kale stukken pagina, zet het dan uit.' );
		}
	}

	// 3. Scripts van derden.
	if ( ftsn_scan_rocket_delay( $live ) && ! preg_match( '#<script[^>]*rocketlazyloadscript[^>]*(cookie-law-info|cookieyes|complianz|cmplz|cookiebot|Divi/js/scripts)#i', $live ) ) {
		$s['delay'] = 0;
		$lines[]    = array( 'info', '"Delay JavaScript" van WP Rocket / AccelerateWP staat aan; die doet het uitstellen. Scripts uitstellen in deze plugin blijft daarom uit.' );
	} else {
		$found = array();
		if ( preg_match_all( '#<script\b([^>]*)>(.*?)</script>#is', $html, $sc, PREG_SET_ORDER ) ) {
			foreach ( $sc as $one ) {
				$hay = $one[1] . ' ' . $one[2];
				if ( preg_match( ftsn_consent_regex(), $one[1] . ' ' . substr( $one[2], 0, 2000 ) ) ) {
					continue; // Cookiebanner: nooit uitstellen.
				}
				foreach ( ftsn_scan_known_scripts() as $pattern => $name ) {
					if ( stripos( $hay, $pattern ) !== false ) {
						$found[ $pattern ] = $name;
					}
				}
			}
		}
		if ( $found ) {
			$current             = ftsn_lines( 'delay_patterns' );
			$s['delay']          = 1;
			$s['delay_patterns'] = implode( "\n", array_values( array_unique( array_merge( $current, array_keys( $found ) ) ) ) );
			$lines[]             = array( 'ok', 'Uitgesteld tot de eerste interactie: ' . esc_html( implode( ', ', array_unique( $found ) ) ) . '.' . ( isset( $found['recaptcha'] ) ? ' Test het contactformulier één keer.' : '' ) );
		} else {
			$lines[] = array( 'info', 'Geen bekende scripts van derden gevonden om uit te stellen.' );
		}
	}

	// 3. Icoon-CSS en dashicons.
	$async  = ftsn_lines( 'css_async' );
	$remove = ftsn_lines( 'css_remove' );
	if ( preg_match_all( '#<link\b[^>]*\bid=(["\'])([^"\']+)-css\1[^>]*>#i', $html, $ln ) ) {
		foreach ( $ln[2] as $handle ) {
			if ( preg_match( '#genericons#i', $handle ) && stripos( $body, 'genericon' ) === false ) {
				$remove[] = $handle;
			} elseif ( preg_match( '#(font-?awesome|fontawesome|genericons|ionicons|elegant-?icons|icomoon|google-reviews|trustindex|ti-widget)#i', $handle ) ) {
				$async[] = $handle;
			}
		}
	}
	$uses_dashicons = (bool) preg_match( '#class=(["\'])[^"\']*\bdashicons\b#i', $body );
	if ( $uses_dashicons ) {
		$s['dashicons'] = 0;
		$async[]        = 'dashicons';
		$lines[]        = array( 'info', 'De site gebruikt zelf dashicons; die blijven geladen, maar niet-blokkerend.' );
	} else {
		$s['dashicons'] = 1;
	}
	$s['css_async']  = implode( "\n", array_values( array_unique( $async ) ) );
	$s['css_remove'] = implode( "\n", array_values( array_unique( $remove ) ) );
	if ( $s['css_async'] !== '' ) {
		$lines[] = array( 'ok', 'Niet-blokkerend geladen: <code>' . esc_html( str_replace( "\n", ', ', $s['css_async'] ) ) . '</code>.' );
	}
	if ( $s['css_remove'] !== '' ) {
		$lines[] = array( 'ok', 'Weggehaald (niet gebruikt): <code>' . esc_html( str_replace( "\n", ', ', $s['css_remove'] ) ) . '</code>.' );
	}

	// 4. Gutenberg-blok-CSS.
	if ( ftsn_scan_uses_blocks() || stripos( $body, 'wp-block-' ) !== false ) {
		$s['block_css']     = 0;
		$s['global_styles'] = 0;
		$lines[]            = array( 'info', 'Er worden Gutenberg-blokken gebruikt; blok-CSS blijft aan.' );
	} else {
		$s['block_css'] = 1;
		$lines[]        = array( 'ok', 'Geen Gutenberg-blokken gevonden; blok-CSS is uitgezet.' );
	}

	// 5. Meta-description.
	$head = substr( $html, 0, (int) stripos( $html, '</head>' ) );
	if ( ! preg_match( '#<meta\s[^>]*name=(["\'])description\1#i', $head ) && ! ftsn_has_seo_plugin() && trim( (string) $s['meta_desc_home'] ) === '' ) {
		$lines[] = array( 'warn', 'De homepage heeft geen meta-description. Vul bij SEO een omschrijving in (max. 160 tekens).' );
	}

	// 6. WebP: alle jpg/png van de homepage omzetten (bestand.jpg.webp ernaast).
	if ( ftsn_webp_supported() ) {
		list( $n, $kb0, $kb1 ) = ftsn_webp_convert_html( $html );
		$s['webp'] = 1;
		if ( $n > 0 ) {
			$lines[] = array( 'ok', $n . ' afbeelding(en) van de homepage omgezet naar WebP: ' . $kb0 . ' KB wordt ' . $kb1 . ' KB. Het origineel blijft staan; bezoekers krijgen de WebP.' );
			// De hero-waarschuwing over grootte vervalt als er een WebP is.
			$lines = array_values( array_filter( $lines, function ( $l ) {
				return strpos( $l[1], 'Als WebP van maximaal' ) === false;
			} ) );
		}
	} else {
		$lines[] = array( 'info', 'Deze server kan geen WebP maken (GD/Imagick zonder WebP). Zet afbeeldingen zelf om, of vraag de hoster WebP-ondersteuning aan te zetten.' );
	}

	// 7. Alt-teksten.
	if ( preg_match_all( '#<img\b(?![^>]*\salt=)[^>]*>#i', $body, $noalt ) && count( $noalt[0] ) > 0 ) {
		$s['alt_fill'] = 1;
		$lines[]       = array( 'ok', count( $noalt[0] ) . ' afbeelding(en) zonder alt-tekst op de homepage; die krijgen de alt of titel uit de mediabibliotheek. Een echte beschrijving in de mediabibliotheek is nog beter.' );
	}

	// 8. Divi met transparant vast menu: header meten in de browser (instellingenpagina).
	$divi_transparent = (bool) preg_match( '#<body[^>]*class=(["\'])[^"\']*\bet_transparent_nav\b#i', $html );

	update_option( 'ftsn_settings', $s );
	$report = array( 'time' => time(), 'error' => '', 'lines' => $lines, 'divi_transparent' => $divi_transparent );
	update_option( 'ftsn_scan', $report, false );
	return $report;
}

add_action( 'admin_post_ftsn_autoscan', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Geen toegang.' );
	}
	check_admin_referer( 'ftsn_autoscan' );
	ftsn_autoscan();
	wp_safe_redirect( admin_url( 'options-general.php?page=ftweb-snelheid&ftsn_msg=scan' ) );
	exit;
} );

/**
 * Terugval als de server zijn eigen homepage niet kan ophalen: de browser haalt
 * de HTML op (zelfde domein, zonder inlog) en stuurt die hierheen.
 */
add_action( 'wp_ajax_ftsn_scan_html', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( 'Geen toegang.', 403 );
	}
	check_ajax_referer( 'ftsn_scan_html' );
	$html = isset( $_POST['html'] ) ? (string) wp_unslash( $_POST['html'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$live = isset( $_POST['live'] ) ? (string) wp_unslash( $_POST['live'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( stripos( $html, '<body' ) === false ) {
		wp_send_json_error( 'De browser kreeg geen geldige homepage terug.' );
	}
	$report = ftsn_autoscan( $html, $live );
	$report['via_browser'] = 1;
	if ( empty( $report['error'] ) ) {
		array_unshift( $report['lines'], array( 'info', 'De server kon zijn eigen homepage niet ophalen (loopback geblokkeerd of verbinding afgebroken). Daarom heeft je browser de homepage opgehaald; de scan is verder hetzelfde.' ) );
	}
	update_option( 'ftsn_scan', $report, false );
	wp_send_json_success();
} );
