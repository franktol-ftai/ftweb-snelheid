<?php
/**
 * Divi: verspringende header bij een transparant, vast menu.
 *
 * Divi geeft de eerste sectie pas via JavaScript extra ruimte bovenaan
 * (hoogte van het menu). Alles eronder schuift dan op: grote CLS.
 * De instellingenpagina laadt de homepage onzichtbaar op desktop- en
 * mobiele breedte, meet wat Divi toevoegt en zet dat vast in CSS
 * (optie auto_css). Divi's eigen waarde wordt daarna door !important genegeerd.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gemeten CSS alleen op de homepage (de waarden horen bij die pagina).
 */
add_action( 'wp_head', function () {
	if ( ! ftsn_is_frontend_request() || ! is_front_page() ) {
		return;
	}
	$css = trim( (string) ftsn_opt( 'auto_css' ) );
	if ( $css !== '' ) {
		echo '<style id="ftsn-auto-css">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}, 98 );

/**
 * Meting opslaan (AJAX vanaf de instellingenpagina).
 */
add_action( 'wp_ajax_ftsn_divi_measure', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( 'Geen toegang.' );
	}
	check_ajax_referer( 'ftsn_divi_measure' );
	$m   = isset( $_POST['m'] ) ? json_decode( wp_unslash( $_POST['m'] ), true ) : null; // phpcs:ignore
	$css = '';
	$msg = '';
	if ( is_array( $m ) && ! empty( $m['sel'] ) && preg_match( '#^\.[a-z0-9_\-]+$#i', $m['sel'] ) ) {
		$sel = '#main-content ' . $m['sel'];
		$d   = $m['desktop'] ?? null;
		$p   = $m['mobile'] ?? null;
		if ( is_array( $d ) && isset( $d['pct'], $d['add'] ) ) {
			$css .= '@media (min-width:981px){' . $sel . '{padding-top:calc(' . round( (float) $d['pct'], 3 ) . '% + ' . (int) $d['add'] . 'px)!important}';
			if ( ! empty( $d['navpad'] ) ) {
				$css .= '#et-top-navigation{padding-left:' . (int) $d['navpad'] . 'px!important}';
			}
			$css .= '}';
		}
		if ( is_array( $p ) && isset( $p['pct'], $p['add'] ) ) {
			$css .= '@media (max-width:980px){' . $sel . '{padding-top:calc(' . round( (float) $p['pct'], 3 ) . '% + ' . (int) $p['add'] . 'px)!important}}';
		}
		$msg = 'Divi-header gemeten en vastgezet (desktop +' . (int) ( $d['add'] ?? 0 ) . ' px, mobiel +' . (int) ( $p['add'] ?? 0 ) . ' px): de pagina verspringt niet meer als het menu wordt opgebouwd.';
	} else {
		$msg = 'Divi verschuift de eerste sectie niet; niets vast te zetten.';
	}
	$s             = ftsn_settings( true );
	$s['auto_css'] = $css;
	update_option( 'ftsn_settings', $s );

	$scan = get_option( 'ftsn_scan', array() );
	if ( is_array( $scan ) ) {
		$scan['lines'] = array_values( array_filter( (array) ( $scan['lines'] ?? array() ), function ( $l ) {
			return strpos( $l[1], 'Divi-header' ) === false && strpos( $l[1], 'Divi verschuift' ) === false;
		} ) );
		$scan['lines'][]   = array( $css ? 'ok' : 'info', $msg );
		$scan['divi_done'] = time();
		update_option( 'ftsn_scan', $scan, false );
	}
	wp_send_json_success( array( 'msg' => $msg, 'css' => $css ) );
} );

/**
 * Moet er gemeten worden? Alleen bij Divi met transparant vast menu, en
 * alleen na een nieuwe scan.
 */
function ftsn_divi_needs_measure() {
	$scan = get_option( 'ftsn_scan', array() );
	return ! empty( $scan['divi_transparent'] ) && empty( $scan['divi_done'] );
}

/**
 * Het meetscript op de instellingenpagina. Laadt de homepage twee keer in een
 * onzichtbare iframe (1350 en 375 px breed) en leest af wat Divi doet.
 */
function ftsn_divi_measure_script() {
	$url   = add_query_arg( 'ftsn_scan', 'divi', home_url( '/' ) );
	$nonce = wp_create_nonce( 'ftsn_divi_measure' );
	?>
<div id="ftsn-divi-status" class="notice notice-info inline"><p>Divi-header meten op desktop- en mobiele breedte...</p></div>
<script>
(function(){
var url=<?php echo wp_json_encode( $url ); ?>, nonce=<?php echo wp_json_encode( $nonce ); ?>, ajax=<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
function measure(width,height){return new Promise(function(done){
 var f=document.createElement('iframe');f.style.cssText='position:absolute;left:-9999px;top:0;width:'+width+'px;height:'+height+'px;max-width:none;min-width:'+width+'px;border:0;visibility:hidden';
 // Niet 'w' als parameter: dat is een WordPress-queryvar (week) en geeft een 404.
 f.src=url+'&ftsn_w='+width;
 var timer=setTimeout(function(){f.remove();done(null);},30000);
 // Niet wachten op 'load': een iframe in de pagina (bijv. reCAPTCHA) kan dat
 // eindeloos tegenhouden. Elke 500 ms kijken of Divi de ruimte al heeft gezet.
 var tries=0, iv=setInterval(function(){
  tries++;
  try{
   var w=f.contentWindow,d=f.contentDocument;
   if(!d||!w||!w.jQuery||d.readyState==='loading'){if(tries>50){clearInterval(iv);clearTimeout(timer);f.remove();done(null);}return;}
   var $=w.jQuery,el=d.querySelector('#main-content [data-fix-page-container="on"]');
   if(!el){
    if(d.querySelector('script[type="text/rocketlazyloadscript"]')&&tries>6){clearInterval(iv);clearTimeout(timer);f.remove();return done('delayed');}
    if(tries>16){clearInterval(iv);clearTimeout(timer);f.remove();return done(false);}
    return;
   }
   // Wachten tot het logo geladen is: Divi zet de ruimte naast het logo pas daarna.
   var logo=d.getElementById('logo');
   if(logo&&!(logo.complete&&logo.naturalWidth>0)&&tries<40){return;}
   if(!f._ready){f._ready=tries;}
   if(tries<f._ready+4){return;} // Daarna nog 2 s voor Divi's tweede berekening.
   clearInterval(iv);clearTimeout(timer);
   var data=$(el).data('fix_page_container_style')||{};var orig=parseFloat(data.paddingTop||'0');
   var now=parseFloat(w.getComputedStyle(el).paddingTop);var parentW=el.parentElement.clientWidth||width;
   var cls=(el.className.match(/et_pb_[a-z_]+_\d+(_tb_[a-z]+)?/g)||[]).pop();
   var nav=d.getElementById('et-top-navigation');var navpad=nav?parseFloat(w.getComputedStyle(nav).paddingLeft):0;
   f.remove();
   done({sel:cls?'.'+cls:'',pct:orig/parentW*100,add:Math.round(now-orig),navpad:Math.round(navpad)});
  }catch(e){clearInterval(iv);clearTimeout(timer);f.remove();done(null);}
 },500);
 document.body.appendChild(f);
});}
var box=document.getElementById('ftsn-divi-status');
measure(1350,900).then(function(dk){return measure(375,812).then(function(mb){return [dk,mb];});}).then(function(r){
 var dk=r[0],mb=r[1];
 if(dk==='delayed'||mb==='delayed'){box.className='notice notice-warning inline';box.innerHTML='<p>Divi-header kon niet gemeten worden: "Delay JavaScript" van WP Rocket / AccelerateWP houdt de scripts van Divi tegen. Zet dat daar uit en klik op Opnieuw automatisch instellen.</p>';return;}
 if(dk===null&&mb===null){box.className='notice notice-warning inline';box.innerHTML='<p>Divi-header meten lukte niet (pagina laadde niet in het meetvenster). Klik later op Opnieuw automatisch instellen.</p>';return;}
 var m=(dk&&dk.sel)?{sel:dk.sel,desktop:dk,mobile:(mb&&mb.sel===dk.sel)?mb:null}:((mb&&mb.sel)?{sel:mb.sel,desktop:null,mobile:mb}:null);
 var fd=new FormData();fd.append('action','ftsn_divi_measure');fd.append('_ajax_nonce',nonce);fd.append('m',JSON.stringify(m));
 fetch(ajax,{method:'POST',body:fd,credentials:'same-origin'}).then(function(x){return x.json();}).then(function(j){
  box.className='notice notice-success inline';box.innerHTML='<p></p>';box.firstChild.textContent=(j&&j.data&&j.data.msg)||'Klaar.';
 });
});
})();
</script>
	<?php
}
