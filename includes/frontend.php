<?php
/**
 * Preloads, LCP-afbeelding en scripts van derden uitstellen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * Preconnect en preload (per site in te vullen)
 * ---------------------------------------------------------------------- */

add_action( 'wp_head', function () {
	if ( ! ftsn_is_frontend_request() ) {
		return;
	}

	foreach ( ftsn_lines( 'preconnects' ) as $origin ) {
		$origin = esc_url( $origin );
		if ( $origin ) {
			echo '<link rel="preconnect" href="' . $origin . '" crossorigin>' . "\n";
		}
	}

	$preloads = ftsn_lines( 'preloads' );
	if ( is_front_page() ) {
		$preloads = array_merge( $preloads, ftsn_lines( 'preloads_home' ) );
	}
	foreach ( $preloads as $url ) {
		$tag = ftsn_preload_tag( $url );
		if ( $tag ) {
			echo $tag . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}
}, 1 );

/**
 * Preload-tag op basis van de extensie. Relatieve paden (/wp-content/...) mogen.
 */
function ftsn_preload_tag( $url ) {
	$path = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	$ext  = pathinfo( $path, PATHINFO_EXTENSION );
	$href = esc_url( $url );
	if ( ! $href ) {
		return '';
	}
	switch ( $ext ) {
		case 'woff2':
		case 'woff':
		case 'ttf':
		case 'otf':
			return '<link rel="preload" href="' . $href . '" as="font" type="font/' . ( $ext === 'ttf' ? 'ttf' : ( $ext === 'otf' ? 'otf' : $ext ) ) . '" crossorigin>';
		case 'jpg':
		case 'jpeg':
		case 'png':
		case 'webp':
		case 'avif':
		case 'svg':
		case 'gif':
			return '<link rel="preload" href="' . $href . '" as="image" fetchpriority="high">';
		case 'css':
			return '<link rel="preload" href="' . $href . '" as="style">';
		case 'js':
			return '<link rel="preload" href="' . $href . '" as="script">';
	}
	return '';
}

/* -------------------------------------------------------------------------
 * Stylesheets: weghalen of niet-blokkerend laden (op handle)
 * ---------------------------------------------------------------------- */

add_action( 'wp_enqueue_scripts', function () {
	if ( ! ftsn_is_frontend_request() ) {
		return;
	}
	foreach ( ftsn_lines( 'css_remove' ) as $handle ) {
		wp_dequeue_style( $handle );
	}
}, 999 );

/**
 * Stylesheets die boven de vouw niet nodig zijn (iconen, reviews, filters)
 * laden via media="print" en daarna "all". Niet voor ingelogde gebruikers,
 * zodat de adminbalk gewoon werkt.
 */
add_filter( 'style_loader_tag', function ( $tag, $handle ) {
	if ( is_admin() || is_user_logged_in() || ftsn_is_builder() ) {
		return $tag;
	}
	$async = ftsn_lines( 'css_async' );
	if ( ! $async || ! in_array( $handle, $async, true ) || strpos( $tag, 'onload=' ) !== false ) {
		return $tag;
	}
	$noscript = '<noscript>' . trim( $tag ) . '</noscript>';
	$tag      = preg_replace( '#\smedia=(["\'])[^"\']*\1#', '', $tag );
	$tag      = str_replace( '<link ', '<link media="print" onload="this.media=\'all\'" ', $tag );
	return $tag . $noscript . "\n";
}, 10, 2 );

/* -------------------------------------------------------------------------
 * Afbeeldingen zonder width/height: afmetingen aanvullen (CLS)
 * ---------------------------------------------------------------------- */

/**
 * Alleen voor afbeeldingen uit de eigen uploads of het thema, waar we het
 * bestand kunnen meten. Standaard uit: zonder height:auto in de CSS kan een
 * afbeelding vervormen. Na aanzetten de site even nalopen.
 */
function ftsn_img_dims_process( $html ) {
	$map = array(
		untrailingslashit( content_url() ) => untrailingslashit( WP_CONTENT_DIR ),
	);
	$n    = 0;
	$html = preg_replace_callback(
		'#<img\b[^>]*>#i',
		function ( $m ) use ( $map, &$n ) {
			$tag = $m[0];
			if ( $n >= 40 || preg_match( '#\s(width|height)=#i', $tag ) ) {
				return $tag;
			}
			if ( ! preg_match( '#\ssrc=(["\'])([^"\']+)\1#i', $tag, $s ) || strpos( $s[2], 'data:' ) === 0 ) {
				return $tag;
			}
			$url  = strtok( html_entity_decode( $s[2] ), '?' );
			$path = '';
			foreach ( $map as $base_url => $base_dir ) {
				$rel_url = wp_make_link_relative( $base_url );
				if ( strpos( $url, $base_url ) === 0 ) {
					$path = $base_dir . substr( $url, strlen( $base_url ) );
				} elseif ( strpos( $url, $rel_url . '/' ) === 0 ) {
					$path = $base_dir . substr( $url, strlen( $rel_url ) );
				}
			}
			if ( ! $path || strpos( $path, '..' ) !== false || ! is_file( $path ) ) {
				return $tag;
			}
			$n++;
			if ( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) === 'svg' ) {
				$svg = @file_get_contents( $path, false, null, 0, 2048 ); // phpcs:ignore
				if ( $svg && preg_match( '#viewBox=["\'][\d.\-]+[\s,]+[\d.\-]+[\s,]+([\d.]+)[\s,]+([\d.]+)#i', $svg, $vb ) ) {
					return preg_replace( '#<img\b#i', '<img width="' . (int) round( $vb[1] ) . '" height="' . (int) round( $vb[2] ) . '"', $tag, 1 );
				}
				return $tag;
			}
			$size = @getimagesize( $path ); // phpcs:ignore
			if ( ! $size || empty( $size[0] ) ) {
				return $tag;
			}
			return preg_replace( '#<img\b#i', '<img width="' . (int) $size[0] . '" height="' . (int) $size[1] . '"', $tag, 1 );
		},
		$html
	);
	return $html;
}

/* -------------------------------------------------------------------------
 * LCP-afbeelding: niet lazy, wel fetchpriority="high"
 * ---------------------------------------------------------------------- */

/**
 * Welke afbeelding is de LCP? Ingevuld bij "Herkennen aan" (deel van de
 * bestandsnaam of een class), anders de eerste <img> in de body die geen
 * logo of icoon lijkt.
 */
function ftsn_lcp_process( $html ) {
	$body_pos = stripos( $html, '<body' );
	if ( $body_pos === false ) {
		return $html;
	}
	$head = substr( $html, 0, $body_pos );
	$body = substr( $html, $body_pos );

	$needles = array_filter( array_map( 'trim', explode( ',', (string) ftsn_opt( 'lcp_match' ) ) ) );
	$no_auto = $needles && in_array( strtolower( $needles[0] ), array( 'geen', 'none', '-' ), true );
	if ( $no_auto ) {
		$needles = array(); // Bewust geen afbeelding: de LCP is bijv. een CSS-achtergrond (gebruik dan de homepage-preload).
	}

	if ( ! preg_match_all( '#<img\b[^>]*>#i', $body, $all, PREG_OFFSET_CAPTURE ) ) {
		return $html;
	}

	$target = null;
	foreach ( ( $no_auto ? array() : $all[0] ) as $img ) {
		$tag = $img[0];
		if ( $needles ) {
			foreach ( $needles as $n ) {
				if ( stripos( $tag, $n ) !== false ) {
					$target = $img;
					break 2;
				}
			}
			continue;
		}
		// Automatisch: logo's, iconen en kleine plaatjes overslaan.
		if ( preg_match( '#(logo|icon|avatar|emoji|gravatar|\.svg)#i', $tag ) ) {
			continue;
		}
		// Afbeeldingen in galerijen, carrousels en lightboxen staan zelden boven
		// de vouw; voorrang geven kost dan juist bandbreedte voor de echte LCP.
		$before = substr( $body, max( 0, $img[1] - 600 ), min( 600, $img[1] ) );
		if ( preg_match( '#(gallery|galerij|carousel|swiper|slick|owl-|lightbox|portfolio)#i', $before ) ) {
			continue;
		}
		// Alleen in het eerste deel van de pagina zoeken.
		if ( $img[1] > strlen( $body ) * 0.35 ) {
			break;
		}
		if ( preg_match( '#\bwidth=["\']?(\d+)#i', $tag, $w ) && (int) $w[1] > 0 && (int) $w[1] < 300 ) {
			continue;
		}
		$target = $img;
		break;
	}
	// WordPress zelf (sinds 6.3) en sommige builders zetten fetchpriority="high"
	// op de eerste grote afbeelding, ook als die in een galerij onder de vouw
	// staat. Er mag er maar één voorrang hebben: alle andere halen we weg.
	$body = preg_replace_callback(
		'#<img\b[^>]*\sfetchpriority=(["\']?)high\1[^>]*>#i',
		function ( $m ) use ( $target ) {
			if ( $target && $m[0] === $target[0] ) {
				return $m[0];
			}
			return preg_replace( '#\sfetchpriority=(["\']?)high\1#i', '', $m[0] );
		},
		$body
	);
	if ( ! $target ) {
		return $head . $body;
	}
	// Offset opnieuw bepalen: de body kan hierboven korter zijn geworden.
	$pos = strpos( $body, $target[0] );
	if ( $pos === false ) {
		return $head . $body;
	}
	$target[1] = $pos;

	$old = $target[0];
	$new = $old;

	// Lazy load eruit.
	$new = preg_replace( '#\sloading=(["\']?)lazy\1#i', '', $new );
	// Bekende lazy-load-scripts die src naar data-src verplaatsen terugdraaien.
	if ( preg_match( '#\sdata-(?:lazy-)?src=(["\'])([^"\']+)\1#i', $new, $ds ) ) {
		if ( preg_match( '#\ssrc=(["\'])(data:image[^"\']*|[^"\']*placeholder[^"\']*)\1#i', $new ) ) {
			$new = preg_replace( '#\ssrc=(["\'])[^"\']*\1#i', ' src="' . $ds[2] . '"', $new, 1 );
		}
	}
	if ( preg_match( '#\sdata-(?:lazy-)?srcset=(["\'])([^"\']+)\1#i', $new, $dss ) && ! preg_match( '#\ssrcset=#i', $new ) ) {
		$new = preg_replace( '#<img\b#i', '<img srcset="' . $dss[2] . '"', $new, 1 );
	}
	// Uitzonderingsmarkeringen die de meeste lazy-load-plugins respecteren.
	if ( preg_match( '#\sclass=(["\'])([^"\']*)\1#i', $new, $c ) ) {
		$classes = preg_replace( '#\blazyload(ed)?\b#i', '', $c[2] );
		$classes = trim( preg_replace( '#\s+#', ' ', $classes . ' skip-lazy no-lazyload' ) );
		$new     = str_replace( $c[0], ' class="' . $classes . '"', $new );
	} else {
		$new = preg_replace( '#<img\b#i', '<img class="skip-lazy no-lazyload"', $new, 1 );
	}
	if ( stripos( $new, 'data-no-lazy' ) === false ) {
		$new = preg_replace( '#<img\b#i', '<img data-no-lazy="1"', $new, 1 );
	}
	// Voorrang.
	$new = preg_replace( '#\sfetchpriority=(["\']?)\w+\1#i', '', $new );
	$new = preg_replace( '#<img\b#i', '<img fetchpriority="high"', $new, 1 );

	if ( $new === $old ) {
		return $html;
	}
	$body = substr_replace( $body, $new, $target[1], strlen( $old ) );
	return $head . $body;
}

/* -------------------------------------------------------------------------
 * Scripts van derden uitstellen tot de eerste interactie
 * ---------------------------------------------------------------------- */

/**
 * Scripts waarvan de src of inhoud een van de patronen bevat, krijgen
 * type="ftweb/delay". Een klein script laat ze pas lopen bij de eerste
 * scroll, klik, toets of aanraking (of na de ingestelde seconden).
 */
function ftsn_consent_regex() {
	return '#(cookie-law-info|Cli_Data|cookieyes|\\bcky[-_]|complianz|cmplz|cookiebot|borlabs|iubenda|moove_gdpr|real-cookie-banner|cookie-notice|cn_args|gdpr-cookie|consent_mode|gtag\\(\\s*[\'"]consent[\'"]\\s*,\\s*[\'"]default)#i';
}

function ftsn_delay_process( $html ) {
	$patterns = ftsn_lines( 'delay_patterns' );
	if ( ! $patterns ) {
		return $html;
	}
	$count = 0;

	$html = preg_replace_callback(
		'#<script\b([^>]*)>(.*?)</script>#is',
		function ( $m ) use ( $patterns, &$count ) {
			$attrs = $m[1];
			$code  = $m[2];

			// JSON-LD, templates en al uitgestelde scripts met rust laten.
			if ( preg_match( '#\stype=(["\']?)([^"\'\s>]+)\1#i', $attrs, $t ) ) {
				$type = strtolower( $t[2] );
				if ( ! in_array( $type, array( 'text/javascript', 'application/javascript', 'module' ), true ) ) {
					return $m[0];
				}
			}
			if ( stripos( $attrs, 'data-ftweb-nodelay' ) !== false ) {
				return $m[0];
			}
			// Cookiebanners en toestemmingsscripts nooit uitstellen, ook niet als
			// een patroon toevallig matcht (CookieYes noemt bijv. _GRECAPTCHA).
			if ( preg_match( ftsn_consent_regex(), $attrs . ' ' . substr( $code, 0, 2000 ) ) ) {
				return $m[0];
			}

			$src = '';
			if ( preg_match( '#\ssrc=(["\'])([^"\']+)\1#i', $attrs, $s ) ) {
				$src = $s[2];
			}
			$haystack = $src !== '' ? $src : $code;
			$hit      = false;
			foreach ( $patterns as $p ) {
				if ( stripos( $haystack, $p ) !== false ) {
					$hit = true;
					break;
				}
			}
			if ( ! $hit ) {
				return $m[0];
			}

			$count++;
			$orig_type = isset( $type ) && $type === 'module' ? ' data-ftweb-type="module"' : '';
			$attrs     = preg_replace( '#\stype=(["\']?)[^"\'\s>]+\1#i', '', $attrs );
			if ( $src !== '' ) {
				$attrs = preg_replace( '#\ssrc=(["\'])([^"\']+)\1#i', ' data-ftweb-src=$1$2$1', $attrs, 1 );
			}
			return '<script type="ftweb/delay"' . $orig_type . $attrs . '>' . $code . '</script>';
		},
		$html
	);

	if ( $count === 0 ) {
		return $html;
	}

	$timeout = (int) ftsn_opt( 'delay_timeout' );
	$loader  = '<script data-ftweb-nodelay>(function(){var done=false,ev=["pointerdown","keydown","touchstart","wheel","scroll","mousemove"];'
		. 'function run(){if(done)return;done=true;ev.forEach(function(e){window.removeEventListener(e,run,{passive:true});});'
		. 'var list=[].slice.call(document.querySelectorAll(\'script[type="ftweb/delay"]\')),i=0;'
		. 'function next(){if(i>=list.length)return;var o=list[i++],n=document.createElement("script");'
		. 'for(var a=0;a<o.attributes.length;a++){var at=o.attributes[a];if(at.name==="type"||at.name==="data-ftweb-src"||at.name==="data-ftweb-type")continue;n.setAttribute(at.name,at.value);}'
		. 'if(o.getAttribute("data-ftweb-type"))n.type=o.getAttribute("data-ftweb-type");'
		. 'var src=o.getAttribute("data-ftweb-src");'
		. 'if(src){n.async=false;n.onload=n.onerror=next;n.src=src;o.parentNode.replaceChild(n,o);}'
		. 'else{n.text=o.text;o.parentNode.replaceChild(n,o);next();}}'
		. 'next();}'
		. 'ev.forEach(function(e){window.addEventListener(e,run,{passive:true});});'
		. ( $timeout > 0 ? 'setTimeout(run,' . ( $timeout * 1000 ) . ');' : '' )
		. '})();</script>';

	$pos = strripos( $html, '</body>' );
	return $pos === false ? $html . $loader : substr_replace( $html, $loader . '</body>', $pos, 7 );
}
