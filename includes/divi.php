<?php
/**
 * Meting in de browser (instellingenpagina), na Automatisch instellen.
 *
 * De homepage wordt onzichtbaar geladen in een iframe op desktop- en
 * mobiele breedte. Gemeten wordt:
 * - Divi met transparant vast menu: hoeveel ruimte Divi via JavaScript aan
 *   de eerste sectie toevoegt (verspringen). Vastgezet in auto_css (homepage).
 * - Contrast: tekst die onder 4,5:1 (groot: 3:1) zit, krijgt een net iets
 *   donkerdere of lichtere kleur. Divi-modules alleen op de homepage
 *   (auto_contrast), theme builder header/footer en id's overal (auto_global).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gemeten CSS (homepage en sitebreed) plus vaste Divi-fixes.
 */
add_action( 'wp_head', function () {
	if ( ! ftsn_is_frontend_request() ) {
		return;
	}
	$css = trim( (string) ftsn_opt( 'auto_global' ) );
	if ( is_front_page() ) {
		$css .= trim( (string) ftsn_opt( 'auto_css' ) ) . trim( (string) ftsn_opt( 'auto_contrast' ) );
	}
	if ( ftsn_opt( 'divi_fixes' ) && ftsn_is_divi() ) {
		// Sliderbolletjes zijn 7x7 px: te klein om op te tikken. Zelfde bolletje,
		// met een onzichtbaar tikvlak van 25 px eromheen.
		$css .= '.et-pb-controllers a{box-sizing:content-box!important;padding:9px!important;margin:0 1px!important;background-clip:content-box!important}';
	}
	if ( $css !== '' ) {
		echo '<style id="ftsn-auto-css">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}, 98 );

function ftsn_is_divi() {
	$tpl = strtolower( (string) get_template() );
	return $tpl === 'divi' || $tpl === 'extra' || defined( 'ET_BUILDER_VERSION' );
}

/**
 * Selector veilig genoeg om in CSS te zetten?
 */
function ftsn_safe_selector( $sel ) {
	return (bool) preg_match( '#^[a-zA-Z0-9_\-\#\.\s]+$#', $sel ) && strlen( $sel ) < 300;
}

/**
 * Meting opslaan (AJAX vanaf de instellingenpagina).
 */
add_action( 'wp_ajax_ftsn_measure', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( 'Geen toegang.' );
	}
	check_ajax_referer( 'ftsn_measure' );
	$m     = isset( $_POST['m'] ) ? json_decode( wp_unslash( $_POST['m'] ), true ) : null; // phpcs:ignore
	$c     = isset( $_POST['c'] ) ? json_decode( wp_unslash( $_POST['c'] ), true ) : null; // phpcs:ignore
	$scan  = get_option( 'ftsn_scan', array() );
	$s     = ftsn_settings( true );
	$lines = array();

	// Divi-header.
	if ( ! empty( $scan['divi_transparent'] ) ) {
		$css = '';
		if ( is_array( $m ) && ( ! empty( $m['desktop']['sel'] ) || ! empty( $m['mobile']['sel'] ) ) ) {
			// Divi verschuift op desktop en mobiel soms een ander element (header vs. sectie).
			$d   = $m['desktop'] ?? null;
			$p   = $m['mobile'] ?? null;
			$ok  = function ( $x ) {
				return is_array( $x ) && isset( $x['pct'], $x['add'] ) && ! empty( $x['sel'] ) && preg_match( '#^\.[a-z0-9_\-]+$#i', $x['sel'] );
			};
			if ( $ok( $d ) ) {
				$css .= '@media (min-width:981px){#main-content ' . $d['sel'] . '{padding-top:calc(' . round( (float) $d['pct'], 3 ) . '% + ' . (int) $d['add'] . 'px)!important}';
				if ( ! empty( $d['navpad'] ) ) {
					$css .= '#et-top-navigation{padding-left:' . (int) $d['navpad'] . 'px!important}';
				}
				$css .= '}';
			}
			if ( $ok( $p ) ) {
				$css .= '@media (max-width:980px){#main-content ' . $p['sel'] . '{padding-top:calc(' . round( (float) $p['pct'], 3 ) . '% + ' . (int) $p['add'] . 'px)!important}}';
			}
			$lines[] = array( 'ok', 'Divi-header gemeten en vastgezet (desktop +' . (int) ( $d['add'] ?? 0 ) . ' px, mobiel +' . (int) ( $p['add'] ?? 0 ) . ' px): de pagina verspringt niet meer als het menu wordt opgebouwd.' );
		} elseif ( $m === 'delayed' ) {
			$lines[] = array( 'warn', 'Divi-header kon niet gemeten worden: "Delay JavaScript" van WP Rocket / AccelerateWP houdt de scripts van Divi tegen. Zet dat daar uit en meet opnieuw.' );
		}
		$s['auto_css'] = $css;
	}

	// Contrast.
	if ( is_array( $c ) ) {
		$home   = '';
		$global = '';
		$n      = 0;
		foreach ( array_slice( $c, 0, 60 ) as $r ) {
			if ( empty( $r['sel'] ) || empty( $r['val'] ) || ! ftsn_safe_selector( $r['sel'] ) || ! preg_match( '#^rgb\(\d{1,3},\d{1,3},\d{1,3}\)$#', $r['val'] ) ) {
				continue;
			}
			$prop = ( $r['prop'] ?? '' ) === 'background-color' ? 'background-color' : 'color';
			$rule = $r['sel'] . '{' . $prop . ':' . $r['val'] . '!important}';
			if ( ! empty( $r['g'] ) ) {
				$global .= $rule;
			} else {
				$home .= $rule;
			}
			$n++;
		}
		$lines[]            = $n
			? array( 'ok', $n . ' tekstkleur(en) met te weinig contrast iets donkerder of lichter gemaakt (minimaal 4,5:1). Het verschil is nauwelijks te zien.' )
			: array( 'ok', 'Contrast gemeten: alle tekst haalt minimaal 4,5:1.' );
		$s['auto_contrast'] = $home;
		$s['auto_global']   = $global;
	}

	update_option( 'ftsn_settings', $s );

	if ( is_array( $scan ) ) {
		$scan['lines']    = array_values( array_filter( (array) ( $scan['lines'] ?? array() ), function ( $l ) {
			return ! preg_match( '#Divi-header|Contrast gemeten|tekstkleur\(en\)#', $l[1] );
		} ) );
		$scan['lines']    = array_merge( $scan['lines'], $lines );
		$scan['measured'] = time();
		update_option( 'ftsn_scan', $scan, false );
	}
	wp_send_json_success( array( 'msg' => implode( ' ', wp_list_pluck( $lines, 1 ) ) ) );
} );

/**
 * Moet er (nog) gemeten worden? Na elke nieuwe scan één keer.
 */
function ftsn_needs_measure() {
	$scan = get_option( 'ftsn_scan', array() );
	return ! empty( $scan['time'] ) && empty( $scan['error'] ) && empty( $scan['measured'] );
}

/**
 * Het meetscript op de instellingenpagina.
 */
function ftsn_measure_script() {
	$scan  = get_option( 'ftsn_scan', array() );
	$url   = add_query_arg( 'ftsn_scan', 'measure', home_url( '/' ) );
	$nonce = wp_create_nonce( 'ftsn_measure' );
	$divi  = ! empty( $scan['divi_transparent'] );
	?>
<div id="ftsn-measure-status" class="notice notice-info inline"><p>Bezig met meten in de browser (<?php echo $divi ? 'Divi-header en contrast' : 'contrast'; ?>)...</p></div>
<script>
(function(){
var url=<?php echo wp_json_encode( $url ); ?>, nonce=<?php echo wp_json_encode( $nonce ); ?>, ajax=<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, divi=<?php echo $divi ? 'true' : 'false'; ?>;

/* ---------- Contrast ---------- */
function contrast(w,d){
 function parse(c){var m=String(c).match(/[\d.]+/g);return m?m.map(Number):[0,0,0];}
 function ch(v){v/=255;return v<=0.03928?v/12.92:Math.pow((v+0.055)/1.055,2.4);}
 function lum(c){return 0.2126*ch(c[0])+0.7152*ch(c[1])+0.0722*ch(c[2]);}
 function ratio(a,b){var A=lum(a),B=lum(b);return (Math.max(A,B)+0.05)/(Math.min(A,B)+0.05);}
 // Achtergrondkleur onder een element; null als er een achtergrondafbeelding onder ligt (niet te meten).
 function bgInfo(el){while(el&&el.nodeType===1){var cs=w.getComputedStyle(el);if(cs.backgroundImage&&cs.backgroundImage!=='none')return null;var c=parse(cs.backgroundColor);if(c.length<4||c[3]>0.9)return {el:el,c:c.slice(0,3)};el=el.parentElement;}return {el:null,c:[255,255,255]};}
 // Dichtstbijzijnde builder-module (Divi-class of Oxygen-id) als anker voor de CSS.
 function owner(el){var e=el;while(e&&e!==d.body){var cn=typeof e.className==='string'?e.className:'';var m=cn.match(/\bet_pb_[a-z_]+_\d+(_tb_(header|footer|body))?\b/g);if(m){var k=m[m.length-1];return {el:e,sel:'.'+k+'.'+k+'.'+k,g:/_tb_/.test(k)};}if(e.id&&/^[a-z][\w-]*-\d+[\w-]*$/i.test(e.id)){return {el:e,sel:'#'+e.id,g:true};}e=e.parentElement;}return null;}
 // Kleur stap voor stap donkerder (lichte achtergrond) of lichter (donkere achtergrond).
 function adjust(c,against,need){var darken=lum(against)>0.35;c=c.slice(0,3);for(var i=0;i<45;i++){if(ratio(c,against)>=need)return c;c=c.map(function(v){return darken?Math.max(0,v-6):Math.min(255,v+6);});}return ratio(c,against)>=need?c:null;}
 var rules={},seen=[],walker=d.createTreeWalker(d.body,4),n;
 while((n=walker.nextNode())){
  var txt=n.nodeValue.trim();
  // Alleen echte tekst: geen icoon-tekens (Divi/FontAwesome-glyphs) of losse leestekens.
  if(!txt||!/[A-Za-z0-9\u00C0-\u024F]/.test(txt))continue;
  var el=n.parentElement;if(!el||seen.indexOf(el)>-1)continue;seen.push(el);
  if(/(^|\s)(et-pb-icon|fa|fas|far|fab|dashicons|icon)(\s|-|$)/.test(typeof el.className==='string'?el.className:''))continue;
  if(el.closest('script,style,noscript,#wpadminbar,[aria-hidden="true"],.screen-reader-text,svg'))continue;
  var cs=w.getComputedStyle(el);if(cs.visibility==='hidden'||cs.display==='none'||parseFloat(cs.opacity)<0.2)continue;
  var r=el.getBoundingClientRect();if(r.width<2||r.height<2)continue;
  var fgA=parse(cs.color);if(fgA.length>3&&fgA[3]<0.9)continue;var fg=fgA.slice(0,3);
  var bi=bgInfo(el);if(!bi)continue;
  var size=parseFloat(cs.fontSize),bold=parseInt(cs.fontWeight,10)>=700;var need=(size>=24||(bold&&size>=18.66))?3:4.5;
  if(ratio(fg,bi.c)>=need)continue;
  var o=owner(el);if(!o)continue;
  var pre=el.closest('#page-container')?'html body #page-container ':'html body ';
  // Zo precies mogelijk: tag plus eigen class (bijv. "h4.et_pb_module_header"), anders de tag van de ouder erbij.
  function part(x){var c=(typeof x.className==='string'?x.className:'').split(/\s+/).filter(function(k){return /^[a-z][\w-]*$/i.test(k)&&!/^(et_pb_[a-z_]+_\d+.*|et_had_animation|et_animated|et-waypoint)$/.test(k);})[0];return x.tagName.toLowerCase()+(c?'.'+c:'');}
  var sel=pre+o.sel+(el===o.el?'':' '+(el.parentElement&&el.parentElement!==o.el&&!el.className?part(el.parentElement)+' ':'')+part(el));
  var nc=adjust(fg,bi.c,need+0.2);
  if(nc){rules[sel]={sel:sel,prop:'color',val:'rgb('+nc.join(',')+')',g:o.g};continue;}
  // Tekst is al wit of zwart: dan de achtergrond aanpassen (bijv. witte tekst op een rode knop).
  if(bi.el){var ob=owner(bi.el);var nb=adjust(bi.c,fg,need+0.2);if(ob&&nb){var bs=pre+ob.sel+(bi.el===ob.el?'':' '+bi.el.tagName.toLowerCase());rules[bs]={sel:bs,prop:'background-color',val:'rgb('+nb.join(',')+')',g:ob.g};}}
 }
 return Object.keys(rules).map(function(k){return rules[k];});
}

/* ---------- Meten in een onzichtbare iframe ---------- */
function measure(width,height,withContrast){return new Promise(function(done){
 var f=document.createElement('iframe');
 f.style.cssText='position:absolute;left:-9999px;top:0;width:'+width+'px;height:'+height+'px;max-width:none;min-width:'+width+'px;border:0;visibility:hidden';
 // Niet 'w' als parameter: dat is een WordPress-queryvar (week) en geeft een 404.
 f.src=url+'&ftsn_w='+width;
 var iv=null;
 var timer=setTimeout(function(){clearInterval(iv);f.remove();done(null);},30000);
 // Niet wachten op 'load': een iframe in de pagina (bijv. reCAPTCHA) kan dat
 // eindeloos tegenhouden. Elke 500 ms kijken of de pagina en Divi klaar zijn.
 var tries=0;
 iv=setInterval(function(){
  tries++;
  try{
   var w=f.contentWindow,d=f.contentDocument;
   if(!d||!w||!d.body||d.readyState==='loading'){if(tries>50){clearInterval(iv);clearTimeout(timer);f.remove();done(null);}return;}
   var res={};
   if(divi){
    var $=w.jQuery,el=d.querySelector('#main-content [data-fix-page-container="on"]');
    if(!el||!$){
     if(d.querySelector('script[type="text/rocketlazyloadscript"]')&&tries>6){res.header='delayed';}
     else if(tries<=16){return;}
    }else{
     var logo=d.getElementById('logo');
     if(logo&&!(logo.complete&&logo.naturalWidth>0)&&tries<40){return;}
     if(!f._ready){f._ready=tries;}
     if(tries<f._ready+4){return;} // Nog 2 s voor Divi's tweede berekening.
     var data=$(el).data('fix_page_container_style')||{};var orig=parseFloat(data.paddingTop||'0');
     var now=parseFloat(w.getComputedStyle(el).paddingTop);var parentW=el.parentElement.clientWidth||width;
     var cls=(el.className.match(/et_pb_[a-z_]+_\d+(_tb_[a-z]+)?/g)||[]).pop();
     var nav=d.getElementById('et-top-navigation');
     res.header={sel:cls?'.'+cls:'',pct:orig/parentW*100,add:Math.round(now-orig),navpad:nav?Math.round(parseFloat(w.getComputedStyle(nav).paddingLeft)):0};
    }
   }else if(tries<6){return;}
   if(withContrast){res.contrast=contrast(w,d);}
   clearInterval(iv);clearTimeout(timer);f.remove();done(res);
  }catch(e){clearInterval(iv);clearTimeout(timer);f.remove();done(null);}
 },500);
 document.body.appendChild(f);
});}

var box=document.getElementById('ftsn-measure-status');
measure(1350,900,true).then(function(dk){return (divi?measure(375,812,false):Promise.resolve(null)).then(function(mb){return [dk,mb];});}).then(function(r){
 var dk=r[0]||{},mb=r[1]||{};
 if(!r[0]){box.className='notice notice-warning inline';box.innerHTML='<p>Meten lukte niet (de pagina laadde niet in het meetvenster). Klik later op Opnieuw automatisch instellen.</p>';return;}
 var m=null;
 if(dk.header==='delayed'||mb.header==='delayed'){m='delayed';}
 else if((dk.header&&dk.header.sel)||(mb.header&&mb.header.sel)){m={desktop:(dk.header&&dk.header.sel)?dk.header:null,mobile:(mb.header&&mb.header.sel)?mb.header:null};}
 var fd=new FormData();fd.append('action','ftsn_measure');fd.append('_ajax_nonce',nonce);fd.append('m',JSON.stringify(m));fd.append('c',JSON.stringify(dk.contrast||[]));
 fetch(ajax,{method:'POST',body:fd,credentials:'same-origin'}).then(function(x){return x.json();}).then(function(j){
  box.className='notice notice-success inline';box.innerHTML='<p></p>';box.firstChild.textContent=(j&&j.data&&j.data.msg)||'Klaar.';
 });
});
})();
</script>
	<?php
}

/**
 * Divi "multi view"-afbeeldingen (aparte foto voor tablet/mobiel) als <picture>.
 *
 * Divi zet in de HTML de desktopfoto en wisselt die pas via JavaScript om naar
 * de tablet- of mobielversie. Op mobiel laadt de hero dan laat (LCP) en
 * verspringt de pagina als de andere verhouding binnenkomt (CLS). Met <source>
 * per schermbreedte kiest de browser meteen de juiste foto; Divi's latere
 * wissel op de <img> heeft dan geen effect meer.
 */
function ftsn_divi_multiview_process( $html ) {
	if ( strpos( $html, 'data-et-multi-view' ) === false ) {
		return $html;
	}
	return preg_replace_callback(
		'#<img\b[^>]*\sdata-et-multi-view=(["\'])(.*?)\1[^>]*>#is',
		function ( $m ) {
			$tag  = $m[0];
			$data = json_decode( html_entity_decode( $m[2], ENT_QUOTES ), true );
			$v    = $data['schema']['attrs'] ?? null;
			if ( ! is_array( $v ) || empty( $v['desktop']['src'] ) ) {
				return $tag;
			}
			// Een andere foto bij hover: dat wisselt Divi via de <img>; met <source>
			// erboven zou de hoverfoto nooit meer verschijnen. Dan niets doen.
			if ( ! empty( $v['hover']['src'] ) || ! empty( $v['desktop--hover']['src'] ) ) {
				return $tag;
			}
			$sources = '';
			foreach ( array( 'phone' => '(max-width:767px)', 'tablet' => '(max-width:980px)' ) as $view => $media ) {
				if ( empty( $v[ $view ]['src'] ) || $v[ $view ]['src'] === $v['desktop']['src'] ) {
					continue;
				}
				$a      = $v[ $view ];
				$srcset = ! empty( $a['srcset'] ) ? $a['srcset'] : $a['src'];
				$extra  = ! empty( $a['sizes'] ) ? ' sizes="' . esc_attr( $a['sizes'] ) . '"' : '';
				$path   = ftsn_upload_path( $a['src'] );
				$size   = $path && is_file( $path ) ? @getimagesize( $path ) : false; // phpcs:ignore
				if ( $size && ! empty( $size[0] ) ) {
					$extra .= ' width="' . (int) $size[0] . '" height="' . (int) $size[1] . '"';
				}
				$sources .= '<source media="' . $media . '" srcset="' . esc_attr( $srcset ) . '"' . $extra . '>';
			}
			if ( $sources === '' ) {
				return $tag;
			}
			return '<picture class="ftsn-multiview" style="display:contents">' . $sources . $tag . '</picture>';
		},
		$html
	);
}
