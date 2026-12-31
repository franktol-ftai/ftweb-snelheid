<?php
/**
 * Instellingenpagina: Instellingen > FTWeb Snelheid.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', function () {
	register_setting( 'ftsn', 'ftsn_settings', array(
		'type'              => 'array',
		'sanitize_callback' => 'ftsn_sanitize',
		'default'           => ftsn_defaults(),
	) );
} );

add_action( 'admin_menu', function () {
	add_options_page( 'FTWeb Snelheid', 'FTWeb Snelheid', 'manage_options', 'ftweb-snelheid', 'ftsn_admin_page' );
} );

add_filter( 'plugin_action_links_' . plugin_basename( FTSN_FILE ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=ftweb-snelheid' ) ) . '">Instellingen</a>' );
	return $links;
} );

// Knop: lokale fonts opnieuw ophalen.
add_action( 'admin_post_ftsn_clear_fonts', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Geen toegang.' );
	}
	check_admin_referer( 'ftsn_clear_fonts' );
	ftsn_fonts_clear();
	ftsn_purge_caches();
	wp_safe_redirect( admin_url( 'options-general.php?page=ftweb-snelheid&ftsn_msg=fonts' ) );
	exit;
} );

// Na opslaan de paginacache legen, anders zie je de wijziging niet.
add_action( 'update_option_ftsn_settings', 'ftsn_purge_caches' );

/**
 * Bekende paginacaches legen (alleen als die plugin er is).
 */
function ftsn_purge_caches() {
	if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
		sg_cachepress_purge_cache();
	}
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
	if ( has_action( 'litespeed_purge_all' ) ) {
		do_action( 'litespeed_purge_all' );
	}
	wp_cache_flush();
}

/**
 * Wat draait er op deze site? Voor de meldingen bovenaan.
 */
function ftsn_environment() {
	$theme = wp_get_theme();
	$tpl   = strtolower( $theme->get_template() );
	$env   = array();

	if ( defined( 'CT_VERSION' ) ) {
		$env['builder'] = 'Oxygen ' . CT_VERSION;
	} elseif ( defined( 'BREAKDANCE_VERSION' ) || defined( '__BREAKDANCE_VERSION' ) ) {
		$env['builder'] = 'Breakdance';
	} elseif ( $tpl === 'divi' || defined( 'ET_BUILDER_VERSION' ) ) {
		$env['builder'] = 'Divi ' . ( defined( 'ET_BUILDER_VERSION' ) ? ET_BUILDER_VERSION : '' );
	} elseif ( defined( 'ELEMENTOR_VERSION' ) ) {
		$env['builder'] = 'Elementor ' . ELEMENTOR_VERSION;
	} elseif ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
		$env['builder'] = 'Gutenberg (blokthema ' . $theme->get( 'Name' ) . ')';
	} else {
		$env['builder'] = 'Thema ' . $theme->get( 'Name' );
	}

	$env['sg_optimizer'] = ftsn_is_plugin_active( 'sg-cachepress/sg-cachepress.php' );
	$env['uses_blocks']  = $env['builder'] === '' || strpos( $env['builder'], 'Gutenberg' ) === 0;
	return $env;
}

function ftsn_is_plugin_active( $file ) {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	return is_plugin_active( $file );
}

function ftsn_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// Eerste keer openen: meteen automatisch instellen.
	if ( get_option( 'ftsn_scan' ) === false ) {
		ftsn_autoscan();
		ftsn_settings( true );
	}
	$scan = get_option( 'ftsn_scan', array() );
	$s    = ftsn_settings();
	$env  = ftsn_environment();
	$fc  = ftsn_fonts_count();

	$checkbox = function ( $key, $label, $help = '' ) use ( $s ) {
		printf(
			'<label><input type="checkbox" name="ftsn_settings[%1$s]" value="1" %2$s> %3$s</label>%4$s<br>',
			esc_attr( $key ),
			checked( ! empty( $s[ $key ] ), true, false ),
			esc_html( $label ),
			$help ? '<p class="description" style="margin:2px 0 10px 24px">' . wp_kses_post( $help ) . '</p>' : ''
		);
	};
	$textarea = function ( $key, $rows, $placeholder ) use ( $s ) {
		// "bijv." ervoor, zodat een voorbeeld niet voor een ingevulde waarde wordt aangezien.
		$placeholder = $placeholder !== '' ? 'bijv. ' . $placeholder : '';
		printf(
			'<textarea name="ftsn_settings[%1$s]" rows="%2$d" class="large-text code" placeholder="%3$s">%4$s</textarea>',
			esc_attr( $key ),
			(int) $rows,
			esc_attr( $placeholder ),
			esc_textarea( $s[ $key ] )
		);
	};
	?>
	<div class="wrap">
		<h1>FTWeb Snelheid <span style="font-size:13px;color:#646970">versie <?php echo esc_html( FTSN_VERSION ); ?></span></h1>

		<div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;padding:12px 16px;margin:16px 0;max-width:1100px">
			<h2 style="margin:0 0 6px">Automatisch instellen</h2>
			<p style="margin:0 0 10px">De plugin bekijkt de homepage en stelt zelf in wat hieronder per site verschilt: de hero (LCP), scripts van derden, icoon-CSS, dashicons, blok-CSS, WebP en alt-teksten. Daarna meet hij in je browser de Divi-header en het contrast. Daarna kun je alles nog met de hand aanpassen.</p>
			<?php if ( ! empty( $scan['error'] ) && ! empty( $scan['browser'] ) ) : ?>
				<p id="ftsn-browserscan" style="color:#2271b1"><strong>De server kon zijn eigen homepage niet ophalen</strong> (<?php echo esc_html( $scan['error'] ); ?>). Je browser haalt hem nu op en de scan gaat daarmee verder...</p>
				<script>
				(function(){
					var el = document.getElementById('ftsn-browserscan');
					var home = <?php echo wp_json_encode( home_url( '/' ) ); ?>;
					function get(u){ return fetch(u, {credentials:'omit', cache:'no-store'}).then(function(r){ if(!r.ok){ throw new Error('HTTP ' + r.status); } return r.text(); }); }
					function fail(m){ el.style.color = '#b32d2e'; el.innerHTML = '<strong>Scan mislukt:</strong> ook de browser kon de homepage niet ophalen (' + m + '). Probeer het later opnieuw.'; }
					get(home + (home.indexOf('?') < 0 ? '?' : '&') + 'ftsn_scan=' + Date.now()).then(function(html){
						return get(home).catch(function(){ return ''; }).then(function(live){
							var fd = new FormData();
							fd.append('action', 'ftsn_scan_html');
							fd.append('_ajax_nonce', <?php echo wp_json_encode( wp_create_nonce( 'ftsn_scan_html' ) ); ?>);
							fd.append('html', html);
							fd.append('live', live);
							return fetch(ajaxurl, {method:'POST', credentials:'same-origin', body:fd}).then(function(r){ return r.json(); });
						});
					}).then(function(res){
						if (res && res.success) {
							location.href = <?php echo wp_json_encode( admin_url( 'options-general.php?page=ftweb-snelheid&ftsn_msg=scan' ) ); ?>;
						} else {
							fail(res && res.data ? res.data : 'onbekende fout');
						}
					}).catch(function(e){ fail(e.message); });
				})();
				</script>
			<?php elseif ( ! empty( $scan['error'] ) ) : ?>
				<p style="color:#b32d2e"><strong>Scan mislukt:</strong> <?php echo esc_html( $scan['error'] ); ?></p>
			<?php elseif ( ! empty( $scan['lines'] ) ) : ?>
				<ul style="margin:0 0 10px">
				<?php
				$icons = array( 'ok' => '&#10003;', 'info' => '&#8505;', 'warn' => '&#9888;' );
				$color = array( 'ok' => '#00a32a', 'info' => '#2271b1', 'warn' => '#dba617' );
				foreach ( $scan['lines'] as $l ) {
					printf( '<li><span style="color:%s;font-weight:700;display:inline-block;width:18px">%s</span> %s</li>', esc_attr( $color[ $l[0] ] ), $icons[ $l[0] ], wp_kses_post( $l[1] ) ); // phpcs:ignore
				}
				?>
				</ul>
			<?php endif; ?>
			<?php if ( ftsn_needs_measure() ) { ftsn_measure_script(); } ?>
			<p style="margin:0">
				<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ftsn_autoscan' ), 'ftsn_autoscan' ) ); ?>"><?php echo empty( $scan['time'] ) ? 'Automatisch instellen' : 'Opnieuw automatisch instellen'; ?></a>
				<?php if ( ! empty( $scan['time'] ) ) : ?>
					<span class="description">Laatste scan: <?php echo esc_html( wp_date( 'j F Y, H:i', $scan['time'] ) ); ?>. Opnieuw doen na een nieuwe hero, een nieuwe plugin of een nieuw formulier.</span>
				<?php endif; ?>
			</p>
		</div>

		<?php if ( isset( $_GET['ftsn_msg'] ) && $_GET['ftsn_msg'] === 'scan' && empty( $scan['error'] ) ) : // phpcs:ignore ?>
			<div class="notice notice-success"><p>Automatisch ingesteld. Controleer de site even (formulier, menu, cookiebanner) en meet daarna opnieuw.</p></div>
		<?php endif; ?>

		<?php if ( isset( $_GET['ftsn_msg'] ) && $_GET['ftsn_msg'] === 'fonts' ) : // phpcs:ignore ?>
			<div class="notice notice-success"><p>Lokale fonts gewist. Open de homepage één keer, dan worden ze opnieuw opgehaald.</p></div>
		<?php endif; ?>

		<p>Builder: <strong><?php echo esc_html( $env['builder'] ); ?></strong>.
			SiteGround Speed Optimizer: <strong><?php echo $env['sg_optimizer'] ? 'actief' : 'niet actief'; ?></strong>.</p>

		<?php if ( ftsn_old_fonts_plugin_active() ) : ?>
			<div class="notice notice-warning inline"><p>De losse plugin <strong>FT Webdiensten - Local Fonts</strong> is nog actief. Zolang die aan staat, doet deze plugin niets met fonts. Deactiveer de oude plugin; de lokale bestanden worden daarbij gewist en door deze plugin opnieuw opgehaald.</p></div>
		<?php endif; ?>

		<?php if ( $env['sg_optimizer'] ) : ?>
			<div class="notice notice-info inline"><p>Speed Optimizer staat aan. Zet daar <strong>Frontend &gt; Web Fonts optimalisatie</strong> uit en haal bij <em>Vooraf laden van lettertypen</em> de gstatic-regels weg; dat doet deze plugin. Minify, defer en lazy load van Speed Optimizer kunnen gewoon aan blijven.</p></div>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'ftsn' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Lettertypes</th>
					<td>
						<?php $checkbox( 'fonts', 'Google Fonts lokaal serveren', 'Haalt de fonts die de pagina gebruikt één keer op en serveert ze vanaf de eigen site. Verwijdert preconnects en preloads naar Google en zet font-display op swap. Nu opgeslagen: ' . (int) $fc['css'] . ' stylesheet(s), ' . (int) $fc['files'] . ' fontbestand(en).' ); ?>
						<p style="margin-left:24px">Subsets: <input type="text" name="ftsn_settings[fonts_subsets]" value="<?php echo esc_attr( $s['fonts_subsets'] ); ?>" class="regular-text"></p>
						<p style="margin-left:24px"><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ftsn_clear_fonts' ), 'ftsn_clear_fonts' ) ); ?>">Lokale fonts opnieuw ophalen</a>
						<span class="description">Na een ander lettertype in de builder.</span></p>
					</td>
				</tr>
				<tr>
					<th scope="row">WordPress-extra's</th>
					<td>
						<?php
						$checkbox( 'emoji', 'Emoji-script uit' );
						$checkbox( 'oembed', 'oEmbed-links en wp-embed.js uit', 'YouTube en andere insluitingen blijven werken.' );
						$checkbox( 'dashicons', 'Dashicons alleen voor ingelogde gebruikers', 'Gebruikt het menu of de site zelf een dashicon (zoals op Een Gezond Gebit)? Zet dit dan uit en zet <code>dashicons</code> bij Stylesheets &gt; niet-blokkerend.' );
						$checkbox( 'head_cleanup', 'Overbodige head-regels weg (RSD, wlwmanifest, generator, shortlink)' );
						$checkbox( 'jquery_migrate', 'jQuery Migrate uit', 'Alleen aanzetten als na het testen nergens een fout in de console staat. Oude plugins en sliders hebben het soms nodig.' );
						$checkbox( 'block_css', 'Gutenberg-blok-CSS uit', $env['uses_blocks'] ? '<strong style="color:#b32d2e">Deze site lijkt blokken te gebruiken: laat dit uit.</strong>' : 'Veilig op Oxygen en Divi 4 zonder Gutenberg-blokken op pagina\'s of berichten.' );
						$checkbox( 'global_styles', 'Global styles (theme.json) uit', 'Alleen voor sites zonder blokthema.' );
						?>
					</td>
				</tr>
				<tr>
					<th scope="row">LCP-afbeelding</th>
					<td>
						<?php $checkbox( 'lcp', 'Belangrijkste afbeelding voorrang geven', 'Haalt lazy load weg en zet fetchpriority="high". Zonder invulling hieronder: de eerste grote afbeelding op de pagina (logo\'s en iconen worden overgeslagen).' ); ?>
						<p style="margin-left:24px">Herkennen aan (optioneel, komma-gescheiden): <input type="text" name="ftsn_settings[lcp_match]" value="<?php echo esc_attr( $s['lcp_match'] ); ?>" class="regular-text" placeholder="hero, header-foto.webp"></p>
						<p class="description" style="margin-left:24px">Deel van de bestandsnaam of een class. Kijk in PageSpeed bij <em>Largest Contentful Paint element</em> welke afbeelding het is. Is de LCP een sectie met achtergrondafbeelding of een tekst, vul dan <code>geen</code> in en zet die achtergrond bij Preload &gt; Alleen op de homepage.</p>
						<?php $checkbox( 'webp', 'WebP-versies gebruiken', 'Als er naast een jpg/png een .webp staat (wordt gemaakt bij Automatisch instellen), krijgen bezoekers die. Geldt voor afbeeldingen en achtergronden in de pagina.' ); ?>
						<?php $checkbox( 'alt_fill', 'Ontbrekende alt-teksten aanvullen', 'Uit de mediabibliotheek (alt, anders titel, anders bestandsnaam). Een bewust lege alt van een decoratieve afbeelding blijft staan.' ); ?>
						<?php $checkbox( 'divi_fixes', 'Divi: tikvlakken sliderbolletjes en eigen afbeeldingen per scherm', 'Sliderbolletjes krijgen een onzichtbaar tikvlak van 25 px (Lighthouse: tikdoelen). Afbeeldingen met een eigen tablet- of telefoonversie in Divi worden een &lt;picture&gt;, zodat de browser meteen de goede laadt (geen wissel met JavaScript, minder verspringen). Alleen op Divi-sites.' ); ?>
						<?php foreach ( array( 'auto_css' => 'Gemeten Divi-headerfix (homepage)', 'auto_contrast' => 'Contrastcorrecties (homepage)', 'auto_global' => 'Contrastcorrecties (hele site)' ) as $k => $label ) : ?>
							<?php if ( trim( (string) $s[ $k ] ) !== '' ) : ?>
								<p class="description" style="margin:6px 0 10px 0"><?php echo esc_html( $label ); ?>: <code style="word-break:break-all"><?php echo esc_html( $s[ $k ] ); ?></code></p>
							<?php endif; ?>
						<?php endforeach; ?>
						<?php $checkbox( 'img_dims', 'Ontbrekende width/height aanvullen', 'Voor afbeeldingen zonder afmetingen (bijv. logo\'s in Max Mega Menu), tegen verspringen (CLS). Meet het bestand op de server. Standaard uit: loop na aanzetten de site na op vervormde afbeeldingen.' ); ?>
					</td>
				</tr>
				<tr>
					<th scope="row">Preload</th>
					<td>
						<?php $textarea( 'preloads', 3, "/wp-content/uploads/ftweb-local-fonts/files/....woff2\n/wp-content/uploads/2026/12/hero.webp" ); ?>
						<p class="description">Op alle pagina's. Eén URL per regel. Type wordt herkend aan de extensie (woff2, webp, css, ...). Meestal alleen het lettertype van de tekst boven de vouw.</p>
						<p style="margin-top:12px"><strong>Alleen op de homepage:</strong></p>
						<?php $textarea( 'preloads_home', 2, '/wp-content/uploads/2026/11/hero-home.webp' ); ?>
						<p class="description">Voor een hero die een CSS-achtergrond is (Divi-sectie, Oxygen-sectie): die vindt de browser anders pas laat. Eén afbeelding, geen aparte mobiele variant, anders laden ze allebei.</p>
					</td>
				</tr>
				<tr>
					<th scope="row">Stylesheets</th>
					<td>
						<p><strong>Weghalen</strong> (handle per regel):</p>
						<?php $textarea( 'css_remove', 2, 'megamenu-genericons' ); ?>
						<p style="margin-top:12px"><strong>Niet-blokkerend laden</strong> (handle per regel):</p>
						<?php $textarea( 'css_async', 4, "megamenu-fontawesome6\nftweb-google-reviews\ndp-divi-filtergrid-bundle-style" ); ?>
						<p class="description">Voor CSS die pas onder de vouw nodig is: iconen, reviews, filters, sliders onderaan. De handle is het id van de link-tag zonder <code>-css</code> (in de broncode: <code>id="ftweb-google-reviews-css"</code> wordt <code>ftweb-google-reviews</code>). Nooit de CSS van de builder zelf.</p>
					</td>
				</tr>
				<tr>
					<th scope="row">Preconnect</th>
					<td>
						<?php $textarea( 'preconnects', 2, 'https://cdn.voorbeeld.nl' ); ?>
						<p class="description">Domeinen die boven de vouw nodig zijn. Meestal leeg laten.</p>
					</td>
				</tr>
				<tr>
					<th scope="row">Toegankelijkheid</th>
					<td>
						<?php
						$checkbox( 'viewport', 'Inzoomen op mobiel toestaan', 'Vervangt een viewport met user-scalable=0 of maximum-scale=1 (Divi).' );
						$checkbox( 'main_landmark', 'Main-landmark toevoegen', 'Als de pagina geen &lt;main&gt; heeft: role="main" op de content-wrapper van Divi, Oxygen, Breakdance, Bricks of Elementor.' );
						$checkbox( 'aria_labels', 'Aria-labels voor icoon-links', 'Links met alleen een icoon (telefoon, e-mail, WhatsApp, social, menuknop) krijgen een label voor schermlezers.' );
						?>
						<p style="margin-top:12px"><strong>Extra CSS voor deze site</strong> (contrastcorrecties en dergelijke):</p>
						<?php $textarea( 'extra_css', 5, 'a.custom-button.left{color:#1C7A69!important;}' ); ?>
						<p class="description">Voor kleuren die net onder 4,5:1 contrast zitten. Liever direct in de builder aanpassen; dit is voor wat daar lastig kan (bijv. kleuren van plugins).</p>
					</td>
				</tr>
				<tr>
					<th scope="row">SEO</th>
					<td>
						<?php $checkbox( 'meta_desc', 'Meta-description als vangnet', ftsn_has_seo_plugin() ? '<strong>Er is een SEO-plugin actief; die regelt dit, deze optie doet dan niets.</strong>' : 'Alleen als de pagina er nog geen heeft en er geen SEO-plugin (Yoast, Rank Math e.d.) actief is. Pagina\'s: de samenvatting of het begin van de tekst.' ); ?>
						<p style="margin-top:8px">Omschrijving homepage (max. 160 tekens, ook gebruikt als terugval):</p>
						<?php $textarea( 'meta_desc_home', 2, '' ); ?>
					</td>
				</tr>
				<tr>
					<th scope="row">Scripts uitstellen</th>
					<td>
						<?php $checkbox( 'delay', 'Scripts van derden pas laden bij de eerste interactie', 'Analytics, pixels en widgets laden pas bij scrollen, klikken of typen. Grote winst op TBT en INP. Niet voor ingelogde gebruikers. Test na het aanzetten of formulieren, cookiebanner en reviews werken.' ); ?>
						<?php $textarea( 'delay_patterns', 6, '' ); ?>
						<p class="description">Eén patroon per regel; het script wordt uitgesteld als de src of de code dit bevat. Zet hier nooit de cookiebanner (Complianz) of jQuery in.</p>
						<?php $checkbox( 'jquery_wait', 'Inline jQuery-scripts laten wachten op jQuery', 'Alleen aanzetten als de console "jQuery is not defined" geeft, meestal door "Defer render-blocking JS" in Speed Optimizer op Oxygen-sites (menu, AOS).' ); ?>
						<p>Toch laden na <input type="number" min="0" max="30" name="ftsn_settings[delay_timeout]" value="<?php echo (int) $s['delay_timeout']; ?>" style="width:60px"> seconden zonder interactie (0 = alleen bij interactie).</p>
					</td>
				</tr>
			</table>
			<?php submit_button( 'Opslaan' ); ?>
		</form>
		<p class="description">Na opslaan wordt de paginacache van Speed Optimizer (of WP Rocket / LiteSpeed) geleegd. Gebruik je Cloudflare APO, doe dan ook daar een purge.</p>
	</div>
	<?php
}
