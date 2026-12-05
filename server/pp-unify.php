
/* ---------- עיצוב אחיד, חיפוש בכותרת, אזורי דף הבית ועונת החורף ---------- */

/* תרגום מחרוזות באנגלית של התבנית */
add_filter( 'gettext', function ( $t, $text, $domain ) {
	if ( 'blocksy' !== $domain && 'blocksy-companion' !== $domain ) {
		return $t;
	}
	static $map = array(
		'Search'               => 'חיפוש',
		'Shopping cart'        => 'עגלת קניות',
		'Expand dropdown menu' => 'פתיחת תפריט משנה',
		'Menu'                 => 'תפריט',
		'Search modal'         => 'חלון חיפוש',
		'Close search modal'   => 'סגירת החיפוש',
		'Close drawer'         => 'סגירה',
		'Skip to content'      => 'דילוג לתוכן',
		'Search Results for %1$s' => 'תוצאות חיפוש: %1$s',
		'Search Results for %s' => 'תוצאות חיפוש: %s',
		'Search Results for'   => 'תוצאות חיפוש:',
		'Search Results for: %s' => 'תוצאות חיפוש: %s',
		'Nothing Found'        => 'לא נמצאו תוצאות',
	);
	return isset( $map[ $text ] ) ? $map[ $text ] : $t;
}, 20, 3 );

/* מוצרים מפורסמים עם מחיר מתוך החיפוש החכם */
function pp_public_search( $q, $limit = 8 ) {
	if ( ! function_exists( 'pp_search_ids' ) ) {
		return array();
	}
	$out = array();
	foreach ( pp_search_ids( $q ) as $id ) {
		if ( 'publish' !== get_post_status( $id ) ) {
			continue;
		}
		$out[] = (int) $id;
		if ( $limit && count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}


/* מחיר קצר להצעות החיפוש */
function pp_qs_price( $p ) {
	$v = $p->is_type( 'variable' ) ? (float) $p->get_variation_price( 'min', true ) : (float) $p->get_price();
	if ( $v <= 0 ) {
		return '';
	}
	$s = '₪ ' . number_format( $v, 2 );
	return $p->is_type( 'variable' ) && (float) $p->get_variation_price( 'max', true ) > $v ? 'החל מ-' . $s : $s;
}
/* הצעות חיפוש תוך כדי הקלדה */
add_action( 'rest_api_init', function () {
	register_rest_route( 'pp/v1', '/qs', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( $r ) {
			$q = trim( (string) $r->get_param( 'q' ) );
			if ( mb_strlen( $q ) < 2 ) {
				return array( 'items' => array(), 'total' => 0 );
			}
			$all   = pp_public_search( $q, 0 );
			$items = array();
			foreach ( array_slice( $all, 0, 6 ) as $id ) {
				$p = wc_get_product( $id );
				if ( ! $p ) {
					continue;
				}
				$items[] = array(
					'n' => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
					'u' => get_permalink( $id ),
					'i' => (string) get_the_post_thumbnail_url( $id, 'thumbnail' ),
					'p' => pp_qs_price( $p ),
				);
			}
			return array( 'items' => $items, 'total' => count( $all ) );
		},
	) );
} );

/* דף תוצאות החיפוש באתר לפי החיפוש החכם */
add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! $q->is_search() ) {
		return;
	}
	$s = trim( (string) $q->get( 's' ) );
	if ( '' === $s ) {
		return;
	}
	$ids = pp_public_search( $s, 400 );
	$q->set( 'post_type', 'product' );
	$q->set( 'post__in', $ids ? $ids : array( 0 ) );
	$q->set( 'orderby', 'post__in' );
	$q->set( 'pp_smart', 1 );
} );
add_filter( 'posts_search', function ( $sql, $q ) {
	return $q->get( 'pp_smart' ) ? '' : $sql;
}, 10, 2 );

/* אזור בדף הבית שמוסתר כשאין בו מוצרים: [pp_section title="" link="" more=""]...[/pp_section] */
add_shortcode( 'pp_section', function ( $a, $content = '' ) {
	$a    = shortcode_atts( array( 'title' => '', 'link' => '', 'more' => 'לכל המוצרים', 'empty' => '' ), $a );
	$html = do_shortcode( $content );
	if ( false === strpos( $html, ' type-product' ) ) {
		return $a['empty'] ? '<p class="pp-empty">' . esc_html( $a['empty'] ) . '</p>' : '';
	}
	$h = '<section class="pp-sec">';
	if ( $a['title'] ) {
		$h .= '<div class="pp-sec-h"><h2>' . esc_html( $a['title'] ) . '</h2>';
		if ( $a['link'] ) {
			$h .= '<a class="pp-sec-more" href="' . esc_url( $a['link'] ) . '">' . esc_html( $a['more'] ) . ' ←</a>';
		}
		$h .= '</div>';
	}
	return $h . $html . '</section>';
} );

/* ---------- עונת החורף ---------- */
function pp_winter_on() {
	$m = (int) current_time( 'n' );
	return in_array( $m, array( 12, 1, 2 ), true ); // דצמבר עד סוף פברואר
}
function pp_winter_groups() {
	return array(
		'coats' => array( 'מעילים וסוודרים', array( 'מעיל', 'סוודר' ), '🧥' ),
		'beds'  => array( 'מיטות חמות', array( 'מיטה' ), '🛏️' ),
		'mats'  => array( 'מזרנים', array( 'מזרן' ), '🟫' ),
		'heat'  => array( 'חימום', array( 'מנורת חימום', 'בית מנורה' ), '🔆' ),
	);
}
function pp_winter_ids( $g ) {
	$key = 'pp_winter_' . $g;
	$c   = get_transient( $key );
	if ( is_array( $c ) ) {
		return $c;
	}
	$gs  = pp_winter_groups();
	$ids = array();
	if ( isset( $gs[ $g ] ) ) {
		foreach ( $gs[ $g ][1] as $w ) {
			foreach ( pp_public_search( $w, 0 ) as $id ) {
				$t = get_the_title( $id );
				if ( false === mb_strpos( $t, $w ) ) {
					continue; // רק כשהמילה מופיעה בשם המוצר
				}
				$p = wc_get_product( $id );
				if ( $p && '' !== $p->get_price() && (float) $p->get_price() > 0 && $p->is_in_stock() ) {
					$ids[ $id ] = $id;
				}
			}
		}
	}
	$ids = array_values( $ids );
	set_transient( $key, $ids, HOUR_IN_SECONDS );
	return $ids;
}
add_action( 'save_post_product', function () {
	foreach ( array_keys( pp_winter_groups() ) as $g ) {
		delete_transient( 'pp_winter_' . $g );
	}
} );

/* באנר חורף בדף הבית */
add_shortcode( 'pp_winter', function () {
	if ( ! pp_winter_on() ) {
		return '';
	}
	$page  = get_page_by_path( 'winter' );
	$base  = $page ? get_permalink( $page ) : '';
	$tiles = '';
	foreach ( pp_winter_groups() as $g => $d ) {
		$ids = pp_winter_ids( $g );
		if ( ! $ids ) {
			continue;
		}
		$img    = get_the_post_thumbnail_url( $ids[0], 'woocommerce_thumbnail' );
		$tiles .= '<a class="pp-wt" href="' . esc_url( $base . '#' . $g ) . '"><span class="pp-wt-i">' . ( $img ? '<img src="' . esc_url( $img ) . '" alt="" loading="lazy">' : '<b>' . $d[2] . '</b>' ) . '</span><span class="pp-wt-t">' . esc_html( $d[0] ) . '</span><span class="pp-wt-c">' . count( $ids ) . ' מוצרים</span></a>';
	}
	if ( ! $tiles ) {
		return '';
	}
	return '<section class="pp-winter"><div class="pp-winter-top"><div><span class="pp-winter-k">❄️ העונה</span><h2>חורף חם לחיות שלכם</h2><p>מעילים, סוודרים, מיטות חמות ומזרנים לימים הקרים.</p></div>' . ( $base ? '<a class="pp-winter-btn" href="' . esc_url( $base ) . '">לכל מוצרי החורף</a>' : '' ) . '</div><div class="pp-winter-tiles">' . $tiles . '</div></section>';
} );

/* עמוד מוצרי החורף */
add_shortcode( 'pp_winter_products', function () {
	$h = '<nav class="pp-wnav">';
	$b = '';
	foreach ( pp_winter_groups() as $g => $d ) {
		$ids = pp_winter_ids( $g );
		if ( ! $ids ) {
			continue;
		}
		$h .= '<a href="#' . esc_attr( $g ) . '">' . $d[2] . ' ' . esc_html( $d[0] ) . '</a>';
		$b .= '<section class="pp-sec" id="' . esc_attr( $g ) . '"><div class="pp-sec-h"><h2>' . esc_html( $d[0] ) . '</h2></div>' . do_shortcode( '[products ids="' . implode( ',', $ids ) . '" columns="4" limit="48" orderby="post__in"]' ) . '</section>';
	}
	return $b ? $h . '</nav>' . $b : '<p>כרגע אין מוצרי חורף זמינים.</p>';
} );

/* כותרת לעמוד המאמרים */
add_action( 'blocksy:content:top', function () {
	if ( is_home() && ! is_front_page() ) {
		$pid = (int) get_option( 'page_for_posts' );
		echo '<div class="hero-section pp-hero" data-type="type-1"><header class="entry-header"><h1 class="page-title">' . esc_html( $pid ? get_the_title( $pid ) : 'מאמרים' ) . '</h1></header></div>';
	}
} );

/* עיצוב אחיד + שורת חיפוש */
add_action( 'wp_head', function () {
	if ( is_admin() ) {
		return;
	}
	?>
<style id="pp-unify">
:root{--theme-font-family:Assistant,Arial,sans-serif;--pp-g:#1d815d;--pp-gd:#0e4329;--pp-gl:#eef6f2;--pp-r:10px}
body,button,input,select,textarea,.woocommerce-result-count,.entry-meta,.price,.woocommerce-Price-amount{font-family:Assistant,Arial,sans-serif}
h1,h2,h3,h4,.page-title,.woocommerce-loop-product__title,.product_title{font-family:Rubik,Arial,sans-serif}
.woocommerce a.button,.woocommerce button.button,.woocommerce input.button,a.button,button.button,.single_add_to_cart_button,.checkout-button,.wc-block-components-button,input[type=submit],.wpcf7-submit,.wp-block-button__link{border-radius:var(--pp-r)!important;font-family:Assistant,Arial,sans-serif!important;font-weight:700!important}
.woocommerce a.button:not(.ct-cart-item),.woocommerce button.button,a.button,button.button,.single_add_to_cart_button,.checkout-button,input[type=submit],.wpcf7-submit{background-color:var(--pp-g);border-color:var(--pp-g);color:#fff}
.woocommerce a.button:hover,.woocommerce button.button:hover,a.button:hover,button.button:hover,.single_add_to_cart_button:hover,.checkout-button:hover,input[type=submit]:hover,.wpcf7-submit:hover{background-color:var(--pp-gd);border-color:var(--pp-gd);color:#fff}
.pp-qv-btn{border-radius:8px!important}
.hero-section[data-type="type-1"],.hero-section[data-type="type-2"]{background:#f5f7f6!important;border-radius:16px;padding:26px 20px!important;margin:0 auto 28px!important;text-align:center}
.hero-section[data-type="type-1"]{max-width:var(--theme-normal-container-max-width,1290px)}
.hero-section .page-title{color:var(--pp-gd)!important;font-size:30px!important;margin:0!important;text-align:center!important}
.hero-section .page-description{text-align:center;color:#555;margin-top:6px}
.blog .ct-container[data-vertical-spacing]{padding-top:24px}
.single-product .hero-section{background:none!important;padding:0!important;text-align:start;margin:0!important}
.single-product .hero-section .page-title{text-align:start!important;font-size:inherit!important}
.pp-sec{margin:0 0 44px}
.pp-sec-h{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:16px}
.pp-sec-h h2{margin:0;font-size:28px;color:#111}
.pp-sec-more{color:var(--pp-g);font-weight:700;text-decoration:none;white-space:nowrap}
.pp-sec-more:hover{color:var(--pp-gd)}
.pp-empty{text-align:center;background:#f5f7f6;border-radius:16px;padding:28px 20px;color:#444;font-size:17px}
.pp-winter{background:linear-gradient(135deg,#0e4329 0%,#1d815d 100%);color:#fff;border-radius:20px;padding:26px;margin:0 0 44px}
.pp-winter-top{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:18px}
.pp-winter-k{display:inline-block;background:rgba(255,255,255,.16);border-radius:999px;padding:3px 12px;font-size:14px;font-weight:700}
.pp-winter h2{color:#fff;margin:8px 0 4px;font-size:30px}
.pp-winter p{margin:0;opacity:.92;font-size:17px}
.pp-winter-btn{background:#fff;color:var(--pp-gd)!important;border-radius:var(--pp-r);padding:11px 22px;font-weight:700;text-decoration:none!important;white-space:nowrap}
.pp-winter-tiles{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}
.pp-wt{display:flex;flex-direction:column;align-items:center;background:#fff;border-radius:16px;padding:12px;text-decoration:none!important;color:#111!important;text-align:center;transition:transform .15s}
.pp-wt:hover{transform:translateY(-3px)}
.pp-wt-i{width:100%;aspect-ratio:1;display:flex;align-items:center;justify-content:center;border-radius:12px;overflow:hidden;background:#f5f7f6;margin-bottom:8px}
.pp-wt-i img{width:100%;height:100%;object-fit:contain}
.pp-wt-i b{font-size:44px}
.pp-wt-t{font-family:Rubik,Arial,sans-serif;font-weight:700;font-size:17px}
.pp-wt-c{font-size:14px;color:#666}
.pp-wnav{display:flex;flex-wrap:wrap;gap:10px;justify-content:center;margin:0 0 28px}
.pp-wnav a{background:var(--pp-gl);color:var(--pp-gd);border-radius:999px;padding:8px 16px;font-weight:700;text-decoration:none}
/* חיפוש בכותרת */
.pp-hs{position:relative;flex:1 1 420px;max-width:520px;margin-inline-end:auto;margin-inline-start:24px}
.pp-hs form{display:flex;align-items:center;background:#fff;border:2px solid var(--pp-g);border-radius:999px;overflow:hidden;height:46px}
.pp-hs input{flex:1;border:0!important;outline:0;box-shadow:none!important;background:transparent!important;font-size:16px;padding:0 18px!important;height:100%;min-width:0;color:#111}
.pp-hs button{border:0;background:var(--pp-g);color:#fff;height:100%;padding:0 18px;cursor:pointer;display:flex;align-items:center;gap:6px;font-weight:700;font-size:15px;border-radius:0!important}
.pp-hs button:hover{background:var(--pp-gd)}
.pp-hs-r{position:absolute;top:calc(100% + 6px);inset-inline:0;background:#fff;border-radius:14px;box-shadow:0 14px 40px rgba(0,0,0,.18);z-index:9990;overflow:hidden;display:none;text-align:start}
.pp-hs-r.on{display:block}
.pp-hs-r a{display:flex;align-items:center;gap:10px;padding:8px 12px;color:#111;text-decoration:none;border-bottom:1px solid #f0f2f1}
.pp-hs-r a:hover,.pp-hs-r a.sel{background:var(--pp-gl)}
.pp-hs-r img{width:44px;height:44px;object-fit:contain;border-radius:8px;background:#f5f7f6;flex:none}
.pp-hs-r .n{flex:1;font-size:15px;line-height:1.3}
.pp-hs-r .p{color:var(--pp-g);font-weight:700;font-size:14px;white-space:nowrap}
.pp-hs-r .all{justify-content:center;color:var(--pp-g);font-weight:700;border-bottom:0}
.pp-hs-r .none{padding:14px;color:#666;text-align:center}
[data-device="desktop"] .ct-header-search{display:none!important}
.pp-hs-m{display:none}
@media (min-width:1000px){[data-device="desktop"] .ct-header-text{flex:none}[data-device="desktop"] .pp-badge{white-space:nowrap}.pp-hs-d{max-width:460px}}
@media (max-width:999px){
 .pp-hs-d{display:none}
 .pp-hs-m{display:block;padding:8px 14px 10px;background:#fff;border-bottom:1px solid #eef1ef}
 .pp-hs-m .pp-hs{max-width:none;margin:0}
 .pp-hs form{height:44px}
 .pp-hs button span{display:none}
 .pp-winter{padding:18px;border-radius:16px}
 .pp-winter h2{font-size:24px}
 .pp-winter-tiles{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
 .pp-sec-h h2{font-size:22px}
 .hero-section .page-title{font-size:24px!important}
}
</style>
	<?php
}, 120 );

add_action( 'wp_footer', function () {
	if ( is_admin() ) {
		return;
	}
	$val = is_search() ? get_search_query() : '';
	?>
<template id="pp-hs-t"><div class="pp-hs"><form role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>"><input type="search" name="s" value="<?php echo esc_attr( $val ); ?>" placeholder="חפשו מוצר, מותג או טעם…" aria-label="חיפוש מוצרים" autocomplete="off"><input type="hidden" name="post_type" value="product"><button type="submit" aria-label="חיפוש"><svg width="16" height="16" viewBox="0 0 15 15" aria-hidden="true"><path fill="currentColor" d="M14.8,13.7L12,11c0.9-1.2,1.5-2.6,1.5-4.2c0-3.7-3-6.8-6.8-6.8S0,3,0,6.8s3,6.8,6.8,6.8c1.6,0,3.1-0.6,4.2-1.5l2.8,2.8c0.3,0.3,0.8,0.3,1.1,0C15.1,14.5,15.1,14,14.8,13.7z M1.5,6.8c0-2.9,2.4-5.2,5.2-5.2S12,3.9,12,6.8S9.6,12,6.8,12S1.5,9.7,1.5,6.8z"/></svg><span>חיפוש</span></button></form><div class="pp-hs-r" role="listbox"></div></div></template>
<script>
(function(){var t=document.getElementById('pp-hs-t');if(!t)return;var api='<?php echo esc_js( rest_url( 'pp/v1/qs' ) ); ?>';
function mk(){return t.content.firstElementChild.cloneNode(true);}
var d=document.querySelector('header [data-device="desktop"] [data-row="middle"] [data-column="end"] [data-items]');
if(d){var a=mk();d.insertBefore(a,d.firstChild);a.classList.add('pp-hs-d');}
var m=document.querySelector('header [data-device="mobile"]');
if(m){var mw=document.createElement('div');mw.className='pp-hs-m';mw.appendChild(mk());m.appendChild(mw);}
function esc(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
document.querySelectorAll('.pp-hs').forEach(function(box){var inp=box.querySelector('input[name=s]'),res=box.querySelector('.pp-hs-r'),tm,last='',ctl;
 function close(){res.classList.remove('on');}
 inp.addEventListener('input',function(){var q=inp.value.trim();clearTimeout(tm);if(q.length<2){close();return;}tm=setTimeout(function(){if(q===last){res.classList.add('on');return;}last=q;if(ctl)ctl.abort();ctl=window.AbortController?new AbortController():null;fetch(api+'?q='+encodeURIComponent(q),ctl?{signal:ctl.signal}:{}).then(function(r){return r.json();}).then(function(j){var h='';(j.items||[]).forEach(function(it){h+='<a href="'+esc(it.u)+'">'+(it.i?'<img src="'+esc(it.i)+'" alt="">':'<img alt="">')+'<span class="n">'+esc(it.n)+'</span><span class="p">'+esc(it.p)+'</span></a>';});
  if(!h){h='<div class="none">לא נמצאו מוצרים. נסו מילה אחרת.</div>';}else if(j.total>j.items.length){h+='<a class="all" href="'+esc(box.querySelector('form').action)+'?s='+encodeURIComponent(q)+'&post_type=product">לכל '+j.total+' התוצאות ←</a>';}
  res.innerHTML=h;res.classList.add('on');}).catch(function(){});},220);});
 inp.addEventListener('focus',function(){if(res.innerHTML&&inp.value.trim().length>1)res.classList.add('on');});
 inp.addEventListener('keydown',function(e){var ls=[].slice.call(res.querySelectorAll('a'));if(!ls.length||!res.classList.contains('on'))return;var i=ls.findIndex(function(x){return x.classList.contains('sel');});
  if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();if(i>-1)ls[i].classList.remove('sel');i=e.key==='ArrowDown'?(i+1)%ls.length:(i<=0?ls.length-1:i-1);ls[i].classList.add('sel');}
  else if(e.key==='Enter'&&i>-1){e.preventDefault();location.href=ls[i].href;}else if(e.key==='Escape'){close();}});
 document.addEventListener('click',function(e){if(!box.contains(e.target))close();});
});
})();
</script>
	<?php
}, 25 );
