
/* ---------- אפליקציית מחירים ועריכת מוצרים (pp-app) ---------- */
add_action( 'admin_menu', function () {
	add_submenu_page( 'pp-prices', 'אפליקציית מוצרים ומחירים', 'אפליקציה (נייד)', 'pp_edit_prices', 'pp-app', '__return_null' );
}, 20 );
add_action( 'admin_init', function () {
	if ( ! isset( $_GET['page'] ) || 'pp-app' !== $_GET['page'] || wp_doing_ajax() ) { return; }
	if ( ! pp_can_prices() ) { wp_die( 'אין הרשאה' ); }
	nocache_headers();
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	pp_app_render();
	exit;
} );
add_action( 'template_redirect', function () {
	$path = trim( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
	if ( 'pp-app' === $path ) {
		nocache_headers();
		wp_redirect( admin_url( 'admin.php?page=pp-app' ) );
		exit;
	}
} );
add_action( 'init', function () {
	if ( '1' === get_option( 'pp_edit_role_v' ) ) { return; }
	$ro = get_role( 'pp_price_editor' );
	if ( $ro ) { $ro->add_cap( 'pp_edit_products' ); $ro->add_cap( 'upload_files' ); }
	update_option( 'pp_edit_role_v', '1' );
}, 20 );
add_action( 'init', function () {
	if ( '4' === get_option( 'pp_act_clean_v' ) ) { return; }
	$nt = get_option( 'pp_notes', array() );
	if ( is_array( $nt ) ) {
		update_option( 'pp_notes', array_values( array_filter( $nt, function ( $e ) { return 0 !== strpos( (string) $e['x'], 'בדיקה:' ); } ) ), false );
	}
	$log = get_option( 'pp_activity_log', array() );
	if ( is_array( $log ) ) {
		$log = array_values( array_filter( $log, function ( $e ) { return ! ( in_array( (int) $e['id'], array( 2164, 1589, 5044 ), true ) && 0 === strpos( (string) $e['t'], '2026-12-02' ) ); } ) );
		update_option( 'pp_activity_log', $log, false );
	}
	update_option( 'pp_act_clean_v', '4' );
}, 30 );
/* התראת מלאי נמוך: נשלחת כשמלאי יורד בהזמנה. בהזנה ידנית באפליקציה (ספירת מלאי) לא נשלחת. */
function pp_stock_mail_from_app() {
	$u = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
	return false !== strpos( $u, '/pp/v1/' ) || false !== strpos( $u, 'pp%2Fv1%2F' );
}
add_filter( 'woocommerce_should_send_low_stock_notification', function ( $send ) { return pp_stock_mail_from_app() ? false : $send; } );
add_filter( 'woocommerce_should_send_no_stock_notification', function ( $send ) { return pp_stock_mail_from_app() ? false : $send; } );
add_action( 'init', function () {
	if ( '1' === get_option( 'pp_low_stock_v' ) ) { return; }
	update_option( 'woocommerce_notify_low_stock_amount', 10 );
	update_option( 'pp_low_stock_v', '1' );
}, 30 );
function pp_can_edit_products() {
	return current_user_can( 'edit_products' ) || current_user_can( 'pp_edit_products' );
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'pp/v1', '/prices/item', array(
		'methods'             => 'GET',
		'permission_callback' => function () { return pp_can_prices(); },
		'callback'            => 'pp_app_item',
	) );
	register_rest_route( 'pp/v1', '/edit', array(
		'methods'             => 'POST',
		'permission_callback' => function () { return pp_can_edit_products(); },
		'callback'            => 'pp_app_edit',
	) );
	register_rest_route( 'pp/v1', '/barcode', array(
		'methods'             => 'GET',
		'permission_callback' => function () { return pp_can_prices(); },
		'callback'            => 'pp_app_barcode',
	) );
	register_rest_route( 'pp/v1', '/barcode-info', array(
		'methods'             => 'GET',
		'permission_callback' => function () { return pp_can_prices(); },
		'callback'            => 'pp_app_barcode_info',
	) );
	register_rest_route( 'pp/v1', '/scan-queue', array(
		array( 'methods' => 'GET', 'permission_callback' => function () { return pp_can_prices(); }, 'callback' => 'pp_scan_queue_get' ),
		array( 'methods' => 'POST', 'permission_callback' => function () { return pp_can_edit_products(); }, 'callback' => 'pp_scan_queue_post' ),
	) );
	register_rest_route( 'pp/v1', '/suppliers', array(
		array( 'methods' => 'GET', 'permission_callback' => function () { return pp_can_prices(); }, 'callback' => function () { return array_values( pp_suppliers() ); } ),
		array( 'methods' => 'POST', 'permission_callback' => function () { return pp_can_edit_products(); }, 'callback' => 'pp_suppliers_post' ),
	) );
	register_rest_route( 'pp/v1', '/reorder', array(
		'methods'             => 'GET',
		'permission_callback' => function () { return pp_can_prices(); },
		'callback'            => 'pp_reorder_get',
	) );
	register_rest_route( 'pp/v1', '/po', array(
		array( 'methods' => 'GET', 'permission_callback' => function () { return pp_can_prices(); }, 'callback' => function () { return array_reverse( (array) get_option( 'pp_po', array() ) ); } ),
		array( 'methods' => 'POST', 'permission_callback' => function () { return pp_can_edit_products(); }, 'callback' => 'pp_po_post' ),
	) );
	register_rest_route( 'pp/v1', '/scan-log', array(
		'methods'             => 'GET',
		'permission_callback' => function () { return current_user_can( 'manage_woocommerce' ); },
		'callback'            => function () { return array_reverse( (array) get_option( 'pp_scan_log', array() ) ); },
	) );
	register_rest_route( 'pp/v1', '/gtin-batch', array(
		'methods'             => 'POST',
		'permission_callback' => function () { return current_user_can( 'manage_woocommerce' ); },
		'callback'            => 'pp_app_gtin_batch',
	) );
	register_rest_route( 'pp/v1', '/activity', array(
		'methods'             => 'GET',
		'permission_callback' => function () { return pp_can_prices(); },
		'callback'            => 'pp_app_activity',
	) );
	register_rest_route( 'pp/v1', '/app-manifest', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => 'pp_app_manifest',
	) );
} );
function pp_app_manifest() {
	$icons = array();
	foreach ( array( 192, 512 ) as $s ) {
		$u = get_site_icon_url( $s );
		if ( $u ) { $icons[] = array( 'src' => $u, 'sizes' => $s . 'x' . $s, 'purpose' => 'any' ); }
	}
	return array(
		'name'             => 'Pet Products - ניהול מוצרים ומחירים',
		'short_name'       => 'מחירים',
		'start_url'        => admin_url( 'admin.php?page=pp-app' ),
		'scope'            => admin_url(),
		'display'          => 'standalone',
		'dir'              => 'rtl',
		'lang'             => 'he',
		'background_color' => '#f4f6f5',
		'theme_color'      => '#1f6b4f',
		'icons'            => $icons,
	);
}

/* ---- יומן שינויים ---- */
function pp_act( $id, $name, $text ) {
	$log = get_option( 'pp_activity_log', array() );
	if ( ! is_array( $log ) ) { $log = array(); }
	$u     = wp_get_current_user();
	$log[] = array(
		't' => current_time( 'mysql' ),
		'u' => ( $u && $u->ID ) ? $u->display_name : '',
		'id' => (int) $id,
		'n' => html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ),
		'x' => $text,
	);
	if ( count( $log ) > 5000 ) { $log = array_slice( $log, -5000 ); }
	update_option( 'pp_activity_log', $log, false );
}
add_action( 'update_option_pp_price_log', function ( $old, $new ) {
	if ( ! is_array( $new ) || ! $new ) { return; }
	$e = end( $new );
	if ( empty( $e['id'] ) ) { return; }
	$pp  = wc_get_product( (int) $e['id'] );
	$par = ( $pp && $pp->get_parent_id() ) ? $pp->get_parent_id() : (int) $e['id'];
	$lab = ( 'price' === $e['f'] ) ? 'מחיר מכירה' : 'מחיר קנייה';
	$o   = ( '' === (string) $e['old'] ) ? 'ריק' : $e['old'];
	$n   = ( '' === (string) $e['new'] ) ? 'ריק' : $e['new'];
	pp_act( $par, $pp ? $pp->get_name() : '', $lab . ': ' . $o . ' ← ' . $n );
}, 20, 2 );
function pp_app_activity( $r ) {
	$log = get_option( 'pp_activity_log', array() );
	$log = array_reverse( is_array( $log ) ? $log : array() );
	$id  = (int) $r['id'];
	if ( $id ) {
		$log = array_values( array_filter( $log, function ( $e ) use ( $id ) { return (int) $e['id'] === $id; } ) );
	}
	return array_slice( $log, 0, $id ? 60 : 400 );
}

/* ---- הערות לעדכון (מלל חופשי לכל מוצר) ---- */
function pp_notes_get() {
	$n = get_option( 'pp_notes', array() );
	return is_array( $n ) ? $n : array();
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'pp/v1', '/notes', array(
		array(
			'methods'             => 'GET',
			'permission_callback' => function () { return pp_can_prices(); },
			'callback'            => function ( $r ) {
				$id   = (int) $r['id'];
				$open = ! empty( $r['open'] );
				$out  = array();
				foreach ( array_reverse( pp_notes_get() ) as $e ) {
					if ( $id && (int) $e['id'] !== $id ) { continue; }
					if ( $open && ! empty( $e['done'] ) ) { continue; }
					$out[] = $e;
				}
				return array_slice( $out, 0, 500 );
			},
		),
		array(
			'methods'             => 'POST',
			'permission_callback' => function () { return pp_can_prices(); },
			'callback'            => function ( $r ) {
				$notes = pp_notes_get();
				$u     = wp_get_current_user();
				if ( ! empty( $r['nid'] ) ) {
					foreach ( $notes as $k => $e ) {
						if ( (int) $e['nid'] === (int) $r['nid'] ) {
							$notes[ $k ]['done'] = ! empty( $r['done'] );
							$notes[ $k ]['by']   = $u ? $u->display_name : '';
							$notes[ $k ]['dt']   = current_time( 'mysql' );
							update_option( 'pp_notes', $notes, false );
							pp_act( (int) $e['id'], $e['n'], ( ! empty( $r['done'] ) ? 'סימן הערה כטופלה: ' : 'פתח מחדש הערה: ' ) . wp_html_excerpt( $e['x'], 80, '…' ) );
							return $notes[ $k ];
						}
					}
					return new WP_Error( 'pp_bad', 'ההערה לא נמצאה', array( 'status' => 404 ) );
				}
				$id = (int) $r['id'];
				$x  = trim( sanitize_textarea_field( (string) $r['x'] ) );
				$p  = wc_get_product( $id );
				if ( ! $p || '' === $x ) { return new WP_Error( 'pp_bad', 'יש לכתוב הערה', array( 'status' => 400 ) ); }
				$nid     = (int) get_option( 'pp_notes_seq', 0 ) + 1;
				update_option( 'pp_notes_seq', $nid, false );
				$e       = array( 'nid' => $nid, 'id' => $id, 'n' => html_entity_decode( $p->get_name(), ENT_QUOTES, 'UTF-8' ), 't' => current_time( 'mysql' ), 'u' => $u ? $u->display_name : '', 'x' => $x, 'done' => false );
				$notes[] = $e;
				if ( count( $notes ) > 3000 ) { $notes = array_slice( $notes, -3000 ); }
				update_option( 'pp_notes', $notes, false );
				pp_act( $id, $e['n'], 'כתב הערה לעדכון: ' . wp_html_excerpt( $x, 120, '…' ) );
				return $e;
			},
		),
	) );
} );

/* ---- מסך כניסה מעוצב לאפליקציה (wp-login.php כשנכנסים מהאפליקציה) ---- */
function pp_is_app_login() {
	$r = isset( $_REQUEST['redirect_to'] ) ? (string) wp_unslash( $_REQUEST['redirect_to'] ) : '';
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
	return false !== strpos( $r, 'pp-app' ) || false !== strpos( $ua, 'PetPricesApp' ) || false !== strpos( $ua, '; wv)' );
}
function pp_app_logo() {
	$id = (int) get_theme_mod( 'custom_logo' );
	$u  = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';
	return $u ? $u : (string) get_site_icon_url( 192 );
}
add_filter( 'login_redirect', function ( $to, $req, $user ) {
	if ( $user instanceof WP_User && pp_is_app_login() && $user->has_cap( 'pp_edit_prices' ) ) { return admin_url( 'admin.php?page=pp-app' ); }
	return $to;
}, 100, 3 );
add_filter( 'logout_redirect', function ( $to ) {
	return pp_is_app_login() ? admin_url( 'admin.php?page=pp-app' ) : $to;
}, 100 );
add_filter( 'login_display_language_dropdown', function ( $v ) { return pp_is_app_login() ? false : $v; } );
add_filter( 'login_headerurl', function ( $u ) { return pp_is_app_login() ? home_url( '/' ) : $u; } );
add_filter( 'login_headertext', function ( $t ) { return pp_is_app_login() ? 'Pet Products' : $t; } );
add_filter( 'login_body_class', function ( $c ) { if ( pp_is_app_login() ) { $c[] = 'pp-app-login'; } return $c; } );
add_filter( 'login_message', function ( $m ) {
	if ( ! pp_is_app_login() ) { return $m; }
	return '<div class="pp-lh"><h2>ניהול מוצרים ומחירים</h2><p>כניסה לצוות Pet Products</p><p lang="ar" style="margin-top:4px">إدارة المنتجات والأسعار · دخول فريق Pet Products</p></div>';
} );
add_action( 'login_enqueue_scripts', function () {
	if ( ! pp_is_app_login() ) { return; }
	$logo = pp_app_logo();
	?>
<meta name="theme-color" content="#1f6b4f">
<style>
body.pp-app-login{background:linear-gradient(180deg,#1f6b4f 0,#1f6b4f 300px,#f4f6f5 300px);font-family:system-ui,-apple-system,"Segoe UI",Arial,sans-serif;min-height:100vh}
body.pp-app-login #login{width:100%;max-width:400px;padding:36px 18px 24px;box-sizing:border-box}
body.pp-app-login h1 a{background:#fff url(<?php echo esc_url( $logo ); ?>) center/contain no-repeat;background-origin:content-box;padding:14px;box-sizing:border-box;width:200px;height:120px;border-radius:20px;box-shadow:0 6px 20px rgba(0,0,0,.18);margin:0 auto 18px}
body.pp-app-login .pp-lh{text-align:center;color:#fff;margin:0 0 18px}
body.pp-app-login .pp-lh h2{font-size:22px;font-weight:700;margin:0 0 4px;color:#fff}
body.pp-app-login .pp-lh p{font-size:15px;margin:0;opacity:.9}
body.pp-app-login .message,body.pp-app-login .notice-info,body.pp-app-login #backtoblog,body.pp-app-login .privacy-policy-page-link,body.pp-app-login .language-switcher,body.pp-app-login .forgetmenot{display:none!important}
body.pp-app-login #login_error,body.pp-app-login .notice-error{border:0;border-radius:12px;background:#fde8e6;color:#b42318;box-shadow:none;margin:0 0 12px;font-size:15px}
body.pp-app-login #loginform{border:0;border-radius:18px;box-shadow:0 8px 28px rgba(0,0,0,.10);padding:24px 20px 22px;margin-top:0}
body.pp-app-login #loginform label{font-size:15px;font-weight:600;color:#1d2b25}
body.pp-app-login #loginform input[type=text],body.pp-app-login #loginform input[type=password]{font-size:18px;min-height:52px;border:1px solid #cfd8d3;border-radius:12px;padding:8px 14px;margin:6px 0 16px;background:#fbfcfb;box-shadow:none}
body.pp-app-login #loginform input:focus{border-color:#1f6b4f;box-shadow:0 0 0 2px rgba(31,107,79,.25)}
body.pp-app-login .wp-pwd .button.wp-hide-pw{height:52px;width:52px;margin-top:6px;color:#1f6b4f}
body.pp-app-login .wp-pwd .button.wp-hide-pw .dashicons{color:#1f6b4f}
body.pp-app-login .submit{display:block;float:none;margin-top:6px}
body.pp-app-login #wp-submit{float:none;width:100%;height:54px;font-size:18px;font-weight:700;border:0;border-radius:12px;background:#1f6b4f;box-shadow:none;text-shadow:none}
body.pp-app-login #wp-submit:hover,body.pp-app-login #wp-submit:focus{background:#185a42}
body.pp-app-login #nav{text-align:center;margin:18px 0 0;padding:0}
body.pp-app-login #nav a{color:#1f6b4f;font-size:15px;text-decoration:none}
body.pp-app-login .pp-foot{text-align:center;color:#6b7a72;font-size:13px;margin-top:18px}
</style>
	<?php
} );
add_action( 'login_footer', function () {
	if ( ! pp_is_app_login() ) { return; }
	?>
<div class="pp-foot">Pet Products · petproducts.co.il</div>
<script>
(function(){
	var r=document.getElementById('rememberme');if(r)r.checked=true;
	var u=document.getElementById('user_login');if(u){u.setAttribute('autocapitalize','none');u.setAttribute('autocorrect','off');var lu=document.querySelector('label[for=user_login]');if(lu)lu.textContent='שם משתמש';}
	var lp=document.querySelector('label[for=user_pass]');if(lp)lp.textContent='סיסמה';
	var b=document.getElementById('wp-submit');if(b)b.value='כניסה';
	var n=document.querySelector('#nav a');if(n)n.textContent='שכחת סיסמה?';
})();
</script>
	<?php
} );

/* ---- חיפוש לפי שם, מק"ט או ברקוד (משמש את רשימת המוצרים) ---- */
/* ---------- חיפוש חכם: מילים בכל סדר, חלק ממילה, מותג/קטגוריה/מק"ט/ברקוד, יחידות, אותיות שימוש, טעות הקלדה אחת ---------- */
function pp_norm( $s ) {
	$s = mb_strtolower( html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' ) );
	$s = preg_replace( '/[\x{0591}-\x{05C7}]/u', '', $s );
	$s = strtr( $s, array( 'ך' => 'כ', 'ם' => 'מ', 'ן' => 'נ', 'ף' => 'פ', 'ץ' => 'צ', '״' => '', '"' => '', '׳' => '', "'" => '', '`' => '', '×' => ' x ' ) );
	$s = preg_replace( '/(\d)([^\d\s.,])/u', '$1 $2', $s );
	$s = preg_replace( '/([^\d\s.,])(\d)/u', '$1 $2', $s );
	$s = preg_replace( '/[^\p{L}\p{N}\.]+/u', ' ', $s );
	$s = preg_replace( '/(?<![\p{L}\p{N}])(קילו|קילוגרמ|kg|kgs)(?![\p{L}\p{N}])/u', 'קג', $s );
	$s = preg_replace( '/(?<![\p{L}\p{N}])(גרמ|gr|g|gram|grams)(?![\p{L}\p{N}])/u', 'גר', $s );
	$s = preg_replace( '/(?<![\p{L}\p{N}])(ליטר|l|lt|liter|litre)(?![\p{L}\p{N}])/u', 'ליטר', $s );
	$s = preg_replace( '/(?<![\p{L}\p{N}])(מל|ml)(?![\p{L}\p{N}])/u', 'מל', $s );
	return trim( preg_replace( '/\s+/u', ' ', $s ) );
}
function pp_tok_variants( $t ) {
	$v = array( $t );
	$x = $t;
	for ( $k = 0; $k < 2; $k++ ) {
		if ( mb_strlen( $x ) >= 4 && false !== mb_strpos( 'והבלמשכ', mb_substr( $x, 0, 1 ) ) ) { $x = mb_substr( $x, 1 ); $v[] = $x; } else { break; }
	}
	foreach ( $v as $w ) {
		if ( mb_strlen( $w ) >= 5 && preg_match( '/(ימ|ות)$/u', $w ) ) { $v[] = mb_substr( $w, 0, -2 ); }
		if ( mb_strlen( $w ) >= 4 && preg_match( '/ה$/u', $w ) ) { $v[] = mb_substr( $w, 0, -1 ); }
	}
	if ( preg_match( '/^0\d{3,}$/', $t ) ) { $v[] = ltrim( $t, '0' ); }
	return array_values( array_unique( $v ) );
}
function pp_lev1( $a, $b ) {
	$la = mb_strlen( $a ); $lb = mb_strlen( $b );
	if ( abs( $la - $lb ) > 1 ) { return false; }
	$A = preg_split( '//u', $a, -1, PREG_SPLIT_NO_EMPTY ); $B = preg_split( '//u', $b, -1, PREG_SPLIT_NO_EMPTY );
	$i = 0; $j = 0; $d = 0;
	while ( $i < $la && $j < $lb ) {
		if ( $A[ $i ] === $B[ $j ] ) { $i++; $j++; continue; }
		if ( ++$d > 1 ) { return false; }
		if ( $la > $lb ) { $i++; } elseif ( $lb > $la ) { $j++; } else { $i++; $j++; }
	}
	return ( $d + ( $la - $i ) + ( $lb - $j ) ) <= 1;
}
/* מנקד חיפוש ($hay = כל השדות, $title = השם) – מחזיר ניקוד או 0 */
function pp_smart_score( $toks, $hay, $title, $fuzzy = false ) {
	$sc = 0;
	$words = null;
	foreach ( $toks as $t ) {
		$best = 0;
		foreach ( pp_tok_variants( $t ) as $v ) {
			if ( '' === $v ) { continue; }
			if ( false !== mb_strpos( ' ' . $title . ' ', ' ' . $v . ' ' ) ) { $best = max( $best, 4 ); }
			elseif ( false !== mb_strpos( $title, $v ) ) { $best = max( $best, 3 ); }
			elseif ( false !== mb_strpos( $hay, $v ) ) { $best = max( $best, 1.5 ); }
		}
		if ( ! $best && $fuzzy && mb_strlen( $t ) >= 4 && ! preg_match( '/^\d+$/', $t ) ) {
			if ( null === $words ) { $words = array_unique( explode( ' ', $hay ) ); }
			foreach ( $words as $w ) { if ( mb_strlen( $w ) >= 3 && pp_lev1( $t, $w ) ) { $best = 1; break; } }
		}
		if ( ! $best ) { return 0; }
		$sc += $best;
	}
	if ( $toks && 0 === mb_strpos( $title, $toks[0] ) ) { $sc += 2; }
	return $sc;
}
function pp_search_index() {
	$x = get_transient( 'pp_sidx2' );
	if ( is_array( $x ) ) { return $x; }
	global $wpdb;
	$rows = $wpdb->get_results( "SELECT ID, post_title, post_parent, post_type, post_status FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation') AND post_status NOT IN ('trash','auto-draft','inherit')" );
	$idx  = array();
	$par  = array();
	foreach ( $rows as $r ) {
		if ( 'product' === $r->post_type ) { $idx[ (int) $r->ID ] = array( 't' => $r->post_title, 'h' => $r->post_title, 'p' => 'publish' === $r->post_status ? 1 : 0 ); }
		else { $par[ (int) $r->ID ] = (int) $r->post_parent; }
	}
	foreach ( $rows as $r ) { if ( 'product_variation' === $r->post_type && isset( $idx[ (int) $r->post_parent ] ) ) { $idx[ (int) $r->post_parent ]['h'] .= ' ' . $r->post_title; } }
	$meta = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_sku','_global_unique_id') AND meta_value <> ''" );
	foreach ( $meta as $m ) {
		$pid = isset( $idx[ (int) $m->post_id ] ) ? (int) $m->post_id : ( $par[ (int) $m->post_id ] ?? 0 );
		if ( $pid && isset( $idx[ $pid ] ) ) { $idx[ $pid ]['h'] .= ' ' . $m->meta_value; }
	}
	$terms = $wpdb->get_results( "SELECT tr.object_id, t.name FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy IN ('product_brand','product_cat','pa_taste')" );
	foreach ( $terms as $m ) { if ( isset( $idx[ (int) $m->object_id ] ) ) { $idx[ (int) $m->object_id ]['h'] .= ' ' . $m->name; } }
	$out = array();
	foreach ( $idx as $id => $v ) { $out[ $id ] = array( pp_norm( $v['t'] ), pp_norm( $v['h'] ), $v['p'] ); }
	set_transient( 'pp_sidx2', $out, 6 * HOUR_IN_SECONDS );
	return $out;
}
function pp_search_flush() { delete_transient( 'pp_sidx2' ); }
add_action( 'save_post_product', 'pp_search_flush' );
add_action( 'save_post_product_variation', 'pp_search_flush' );
add_action( 'woocommerce_update_product', 'pp_search_flush' );
add_action( 'set_object_terms', function ( $oid, $terms, $tt, $tax ) { if ( in_array( $tax, array( 'product_brand', 'product_cat', 'pa_taste' ), true ) ) { pp_search_flush(); } }, 10, 4 );
add_action( 'edited_term', function ( $tid, $ttid, $tax ) { if ( in_array( $tax, array( 'product_brand', 'product_cat', 'pa_taste' ), true ) ) { pp_search_flush(); } }, 10, 3 );
function pp_search_ids( $s ) {
	$q = pp_norm( $s );
	if ( '' === $q ) { return array(); }
	$toks = array_values( array_filter( explode( ' ', $q ), 'strlen' ) );
	$idx  = pp_search_index();
	$res  = array();
	foreach ( $idx as $id => $v ) { $sc = pp_smart_score( $toks, $v[1], $v[0] ); if ( $sc ) { $res[ $id ] = $sc + $v[2]; } }
	if ( ! $res ) { foreach ( $idx as $id => $v ) { $sc = pp_smart_score( $toks, $v[1], $v[0], true ); if ( $sc ) { $res[ $id ] = $sc + $v[2]; } } }
	arsort( $res );
	return array_map( 'intval', array_keys( $res ) );
}
add_filter( 'pp_prices_query_args', function ( $args, $r ) {
	if ( ! empty( $r['s'] ) && ! empty( $args['post__in'] ) && array( 0 ) !== $args['post__in'] ) { $args['orderby'] = 'post__in'; unset( $args['order'] ); }
	return $args;
}, 99, 2 );

/* ---- מוצרים דומים (אותו מוצר בטעם / ניחוח אחר) ---- */
function pp_name_tokens( $s ) {
	$s = mb_strtolower( html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ) );
	$s = preg_replace( '/[^\p{L}\p{N}\.]+/u', ' ', $s );
	return array_values( array_filter( explode( ' ', $s ), 'strlen' ) );
}
function pp_app_similar( $r ) {
	$p = wc_get_product( (int) $r['id'] );
	if ( ! $p || ! $p->is_type( 'simple' ) ) { return array(); }
	$brand = wp_get_post_terms( $p->get_id(), 'product_brand', array( 'fields' => 'ids' ) );
	if ( is_wp_error( $brand ) || ! $brand ) { return array(); }
	$ids = get_posts( array(
		'post_type'      => 'product',
		'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
		'posts_per_page' => 400,
		'fields'         => 'ids',
		'post__not_in'   => array( $p->get_id() ),
		'tax_query'      => array( array( 'taxonomy' => 'product_brand', 'field' => 'term_id', 'terms' => (int) $brand[0] ) ),
	) );
	$a    = pp_name_tokens( $p->get_name() );
	$num  = array_values( array_filter( $a, function ( $t ) { return (bool) preg_match( '/[0-9]/', $t ); } ) );
	sort( $num );
	$out = array();
	foreach ( $ids as $id ) {
		$q = wc_get_product( $id );
		if ( ! $q || ! $q->is_type( 'simple' ) ) { continue; }
		$b  = pp_name_tokens( $q->get_name() );
		$nb = array_values( array_filter( $b, function ( $t ) { return (bool) preg_match( '/[0-9]/', $t ); } ) );
		sort( $nb );
		if ( $nb !== $num ) { continue; }
		$common = count( array_intersect( array_unique( $a ), array_unique( $b ) ) );
		$union  = count( array_unique( array_merge( $a, $b ) ) );
		if ( ! $union || $common / $union < 0.6 ) { continue; }
		$out[] = array(
			'id'     => $id,
			'name'   => html_entity_decode( $q->get_name(), ENT_QUOTES, 'UTF-8' ),
			'img'    => pp_prices_thumb( $q->get_image_id() ),
			'price'  => pp_prices_num( $q->get_regular_price() ),
			'cost'   => pp_prices_num( get_post_meta( $id, '_pp_cost', true ) ),
			'status' => $q->get_status(),
		);
	}
	usort( $out, function ( $x, $y ) { return strcmp( $x['name'], $y['name'] ); } );
	return $out;
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'pp/v1', '/similar', array(
		'methods'             => 'GET',
		'permission_callback' => function () { return pp_can_prices(); },
		'callback'            => 'pp_app_similar',
	) );
} );

/* ---- סינון לפי "עודכן מחיר ידנית" (רשימת המוצרים באפליקציה) ---- */
add_filter( 'pp_prices_query_args', function ( $args, $r ) {
	$m = (string) $r['man'];
	if ( 'done' !== $m && 'todo' !== $m ) { return $args; }
	global $wpdb;
	$ids = array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT IF(p.post_type = 'product_variation', p.post_parent, p.ID) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ('_pp_man_price','_pp_man_cost')" ) );
	if ( 'done' === $m ) {
		$args['post__in'] = ! empty( $args['post__in'] ) ? array_values( array_intersect( $args['post__in'], $ids ) ) : $ids;
		if ( ! $args['post__in'] ) { $args['post__in'] = array( 0 ); }
	} else {
		if ( ! empty( $args['post__in'] ) ) {
			$args['post__in'] = array_values( array_diff( $args['post__in'], $ids ) );
			if ( ! $args['post__in'] ) { $args['post__in'] = array( 0 ); }
		} else {
			$args['post__not_in'] = $ids;
		}
	}
	return $args;
}, 10, 2 );

/* ---- סינון לפי מלאי (רשימת המוצרים באפליקציה) ---- */
add_filter( 'pp_prices_query_args', function ( $args, $r ) {
	$k = (string) $r['stk'];
	if ( ! in_array( $k, array( 'out', 'low', 'counted', 'uncounted' ), true ) ) { return $args; }
	global $wpdb;
	$low = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
	$sel = "SELECT DISTINCT IF(p.post_type = 'product_variation', p.post_parent, p.ID) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type IN ('product','product_variation') AND ";
	if ( 'out' === $k ) {
		$ids = $wpdb->get_col( $sel . "m.meta_key = '_stock_status' AND m.meta_value = 'outofstock'" );
	} elseif ( 'low' === $k ) {
		$ids = $wpdb->get_col( $wpdb->prepare( $sel . "m.meta_key = '_stock' AND m.meta_value <> '' AND CAST(m.meta_value AS SIGNED) BETWEEN 1 AND %d AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} x WHERE x.post_id = p.ID AND x.meta_key = '_manage_stock' AND x.meta_value = 'yes')", $low ) );
	} else {
		$ids = $wpdb->get_col( $sel . "m.meta_key = '_manage_stock' AND m.meta_value = 'yes'" );
	}
	$ids = array_map( 'intval', $ids );
	if ( 'uncounted' === $k ) {
		if ( ! empty( $args['post__in'] ) ) { $args['post__in'] = array_values( array_diff( $args['post__in'], $ids ) ); if ( ! $args['post__in'] ) { $args['post__in'] = array( 0 ); } }
		else { $args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $ids ); }
		return $args;
	}
	$args['post__in'] = ! empty( $args['post__in'] ) ? array_values( array_intersect( $args['post__in'], $ids ) ) : $ids;
	if ( ! $args['post__in'] ) { $args['post__in'] = array( 0 ); }
	return $args;
}, 11, 2 );

/* ---- נתוני מוצר מלאים ---- */
function pp_app_item_data( $p ) {
	$id   = $p->get_id();
	$row  = pp_prices_row( $p );
	$imgs = array();
	$ids  = array_merge( array( $p->get_image_id() ), $p->get_gallery_image_ids() );
	foreach ( array_unique( array_filter( array_map( 'intval', $ids ) ) ) as $iid ) {
		$u = wp_get_attachment_image_url( $iid, 'large' );
		if ( $u ) { $imgs[] = array( 'id' => $iid, 'u' => $u ); }
	}
	$atts = array();
	foreach ( $p->get_attributes() as $key => $a ) {
		if ( ! is_object( $a ) ) { continue; }
		$vals   = $a->is_taxonomy() ? wc_get_product_terms( $id, $a->get_name(), array( 'fields' => 'names' ) ) : $a->get_options();
		$atts[] = array(
			'key'    => (string) $key,
			'name'   => wc_attribute_label( $a->get_name(), $p ),
			'tax'    => $a->is_taxonomy(),
			'var'    => (bool) $a->get_variation(),
			'values' => array_map( function ( $x ) { return html_entity_decode( (string) $x, ENT_QUOTES, 'UTF-8' ); }, array_values( (array) $vals ) ),
		);
	}
	$brand = wp_get_post_terms( $id, 'product_brand', array( 'fields' => 'ids' ) );
	$tags  = wp_get_post_terms( $id, 'product_tag', array( 'fields' => 'names' ) );
	$row['sku']       = $p->get_sku();
	$row['sup']       = (string) get_post_meta( $id, '_pp_sup', true );
	$sa               = pp_sup_for( $id );
	$row['sup_auto']  = $sa[1] ? $sa[0] : '';
	$row['min']       = get_post_meta( $id, '_pp_min', true );
	$row['deal_q']    = get_post_meta( $id, '_pp_deal_q', true );
	$row['deal_p']    = get_post_meta( $id, '_pp_deal_p', true );
	$row['oq']        = get_post_meta( $id, '_pp_oq', true );
	$row['gtin']      = method_exists( $p, 'get_global_unique_id' ) ? $p->get_global_unique_id() : '';
	$row['imgs']      = $imgs;
	$row['short']     = wpautop( $p->get_short_description() );
	$row['desc']      = wpautop( $p->get_description() );
	$row['short_raw'] = $p->get_short_description();
	$row['desc_raw']  = $p->get_description();
	$row['atts']      = $atts;
	$row['tags']      = is_wp_error( $tags ) ? '' : implode( ', ', $tags );
	$row['weight']    = $p->get_weight();
	$row['stock']     = $p->get_stock_status();
	$row['qty']       = $p->managing_stock() ? $p->get_stock_quantity() : null;
	$row['brand_id']  = ( is_wp_error( $brand ) || ! $brand ) ? 0 : (int) $brand[0];
	$row['cat_ids']   = array_map( 'intval', $p->get_category_ids() );
	$row['trash']     = ( 'trash' === get_post_status( $id ) );
	$row['modified']  = $p->get_date_modified() ? $p->get_date_modified()->date_i18n( 'd.m.Y H:i' ) : '';
	foreach ( $row['vars'] as $k => $vr ) {
		$v = wc_get_product( $vr['id'] );
		if ( ! $v ) { continue; }
		$av = array();
		foreach ( $v->get_attributes() as $ak => $val ) {
			$disp = (string) $val;
			if ( taxonomy_exists( $ak ) && '' !== $disp ) {
				$t = get_term_by( 'slug', $disp, $ak );
				if ( $t ) { $disp = $t->name; }
			}
			$av[ $ak ] = html_entity_decode( $disp, ENT_QUOTES, 'UTF-8' );
		}
		$row['vars'][ $k ]['sku']    = $v->get_sku();
		$row['vars'][ $k ]['min']    = get_post_meta( $v->get_id(), '_pp_min', true );
		$row['vars'][ $k ]['deal_q'] = get_post_meta( $v->get_id(), '_pp_deal_q', true );
		$row['vars'][ $k ]['deal_p'] = get_post_meta( $v->get_id(), '_pp_deal_p', true );
		$row['vars'][ $k ]['oq']     = get_post_meta( $v->get_id(), '_pp_oq', true );
		$row['vars'][ $k ]['gtin']   = method_exists( $v, 'get_global_unique_id' ) ? $v->get_global_unique_id() : '';
		$row['vars'][ $k ]['stock']  = $v->get_stock_status();
		$row['vars'][ $k ]['qty']    = ( 'yes' === $v->get_manage_stock( 'edit' ) || true === $v->get_manage_stock( 'edit' ) ) ? $v->get_stock_quantity() : null;
		$row['vars'][ $k ]['weight'] = $v->get_weight();
		$row['vars'][ $k ]['on']     = ( 'private' !== $v->get_status() );
		$row['vars'][ $k ]['av']     = (object) $av;
		$row['vars'][ $k ]['img_id'] = (int) $v->get_image_id();
	}
	return $row;
}
/* חיפוש מדויק לפי ברקוד או מק"ט (סריקה באפליקציה). מתעלם מאפסים בהתחלה (EAN-13 מול UPC). */
function pp_app_barcode( $r ) {
	global $wpdb;
	$c = preg_replace( '/\s+/', '', (string) $r['code'] );
	if ( '' === $c ) { return array(); }
	$t = ltrim( $c, '0' );
	if ( '' === $t ) { $t = '0'; }
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT p.ID, p.post_type, p.post_parent, m.meta_key FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ('_global_unique_id','_sku') AND m.meta_value <> '' AND ( m.meta_value = %s OR TRIM(LEADING '0' FROM m.meta_value) = %s ) AND p.post_type IN ('product','product_variation') AND p.post_status <> 'trash' LIMIT 20",
		$c,
		$t
	) );
	$out = array();
	foreach ( $rows as $x ) {
		$isv = ( 'product_variation' === $x->post_type );
		$pid = $isv ? (int) $x->post_parent : (int) $x->ID;
		$k   = $pid . '-' . ( $isv ? (int) $x->ID : 0 );
		if ( isset( $out[ $k ] ) || 'trash' === get_post_status( $pid ) ) { continue; }
		$p = wc_get_product( $pid );
		if ( ! $p ) { continue; }
		$vn = '';
		if ( $isv ) { $v = wc_get_product( (int) $x->ID ); $vn = $v ? pp_var_label( $v ) : ''; }
		$out[ $k ] = array( 'id' => $pid, 'vid' => $isv ? (int) $x->ID : 0, 'name' => html_entity_decode( $p->get_name(), ENT_QUOTES, 'UTF-8' ), 'vname' => $vn, 'status' => get_post_status( $pid ), 'by' => ( '_sku' === $x->meta_key ? 'sku' : 'gtin' ) );
	}
	$out = array_values( $out );
	if ( ! $out && ! empty( $r['scan'] ) && empty( $r['_rt'] ) && pp_scan_restore_trash( $c, $t ) ) { $r['_rt'] = 1; return pp_app_barcode( $r ); }
	if ( ! empty( $r['scan'] ) ) { foreach ( $out as $o ) { pp_scan_mark( $o['id'], $o['vid'] ); } }
	pp_scan_log_add( $c, count( $out ) );
	if ( ! $out && preg_match( '/^\d{8,14}$/', $c ) ) { pp_scan_q_set( $c, array() ); }
	return $out;
}
/* "נסרקו ולא היו": תור ברקודים שלא נמצאו בסריקה */
function pp_scan_q_set( $code, $data ) {
	$q = (array) get_option( 'pp_scan_queue', array() );
	if ( ! isset( $q[ $code ] ) ) {
		$u = wp_get_current_user();
		$q[ $code ] = array( 'c' => (string) $code, 't' => current_time( 'mysql' ), 'u' => $u ? $u->display_name : '', 'st' => 'new', 'pid' => 0, 'on' => '', 'img' => '', 'src' => '' );
	}
	$q[ $code ] = array_merge( $q[ $code ], $data );
	update_option( 'pp_scan_queue', $q, false );
}
function pp_scan_queue_get() {
	global $wpdb;
	$q   = (array) get_option( 'pp_scan_queue', array() );
	$out = array();
	foreach ( $q as $code => $e ) {
		$t   = ltrim( (string) $code, '0' );
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT p.ID, p.post_type, p.post_parent FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ('_global_unique_id','_sku') AND m.meta_value <> '' AND ( m.meta_value = %s OR TRIM(LEADING '0' FROM m.meta_value) = %s ) AND p.post_type IN ('product','product_variation') AND p.post_status <> 'trash' LIMIT 1",
			$code,
			$t
		) );
		if ( $row ) {
			$e['pid'] = 'product_variation' === $row->post_type ? (int) $row->post_parent : (int) $row->ID;
			$e['st'] = get_post_meta( $e['pid'], '_pp_scan', true ) ? 'added' : 'linked';
		} elseif ( $e['pid'] && ! get_post( $e['pid'] ) ) {
			$e['pid'] = 0;
			$e['st']  = 'new';
		}
		if ( $e['pid'] ) {
			$e['name']   = html_entity_decode( get_the_title( $e['pid'] ), ENT_QUOTES, 'UTF-8' );
			$e['status'] = get_post_status( $e['pid'] );
			$pr          = wc_get_product( $e['pid'] );
			$e['thumb']  = ( $pr && $pr->get_image_id() ) ? wp_get_attachment_image_url( $pr->get_image_id(), 'thumbnail' ) : $e['img'];
			$e['miss']   = pp_scan_missing( $e['pid'] );
			$e['need']   = (bool) $e['miss'];
		}
		$out[] = $e;
	}
	usort( $out, function ( $a, $b ) { return strcmp( $b['t'], $a['t'] ); } );
	return $out;
}
function pp_scan_queue_post( $r ) {
	$q = (array) get_option( 'pp_scan_queue', array() );
	$c = (string) $r['code'];
	if ( 'del' === (string) $r['op'] && isset( $q[ $c ] ) ) { unset( $q[ $c ] ); update_option( 'pp_scan_queue', $q, false ); }
	return pp_scan_queue_get();
}
/* הוספת מוצר חדש לאתר מנתוני הום פט סנטר (שם, מחיר, תמונות, קטגוריה, מותג, ברקוד). נשמר במחסן; התיאור יושלם ממקור יצרן. */
function pp_hpc_create( $x, $code ) {
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$p = new WC_Product_Simple();
	$p->set_name( html_entity_decode( wp_strip_all_tags( (string) $x['name'] ), ENT_QUOTES, 'UTF-8' ) );
	$p->set_status( 'draft' );
	$mu = isset( $x['prices']['currency_minor_unit'] ) ? (int) $x['prices']['currency_minor_unit'] : 2;
	if ( isset( $x['prices']['regular_price'] ) && '' !== (string) $x['prices']['regular_price'] ) { $p->set_regular_price( wc_format_decimal( (int) $x['prices']['regular_price'] / pow( 10, $mu ) ) ); }
	try { $p->set_global_unique_id( $code ); } catch ( Exception $e ) {}
	$cats = array();
	foreach ( (array) ( isset( $x['categories'] ) ? $x['categories'] : array() ) as $ct ) {
		$t = get_term_by( 'name', html_entity_decode( (string) $ct['name'], ENT_QUOTES, 'UTF-8' ), 'product_cat' );
		if ( $t ) { $cats[] = (int) $t->term_id; }
	}
	if ( $cats ) { $p->set_category_ids( $cats ); }
	$id = $p->save();
	update_post_meta( $id, '_pp_src', 'hpc:' . (int) $x['id'] );
	update_post_meta( $id, '_pp_scan', current_time( 'mysql' ) );
	update_post_meta( $id, '_pp_needinfo', 1 );
	foreach ( (array) ( isset( $x['brands'] ) ? $x['brands'] : array() ) as $br ) {
		$t = get_term_by( 'name', html_entity_decode( (string) $br['name'], ENT_QUOTES, 'UTF-8' ), 'product_brand' );
		if ( $t ) { wp_set_object_terms( $id, array( (int) $t->term_id ), 'product_brand' ); break; }
	}
	$imgs = array();
	foreach ( array_slice( (array) ( isset( $x['images'] ) ? $x['images'] : array() ), 0, 4 ) as $im ) {
		if ( empty( $im['src'] ) ) { continue; }
		$aid = media_sideload_image( $im['src'], $id, null, 'id' );
		if ( ! is_wp_error( $aid ) ) { $imgs[] = (int) $aid; }
	}
	if ( $imgs ) {
		$p = wc_get_product( $id );
		$p->set_image_id( array_shift( $imgs ) );
		$p->set_gallery_image_ids( $imgs );
		$p->save();
	}
	pp_act( $id, $p->get_name(), 'הוסיף מוצר חדש מסריקת ברקוד ' . $code . ' (נתונים מ-Home Pet Center, נשמר במחסן)' );
	return $id;
}
function pp_scan_log_add( $code, $n ) {
	$l   = (array) get_option( 'pp_scan_log', array() );
	$u   = wp_get_current_user();
	$l[] = array( 't' => current_time( 'mysql' ), 'u' => $u ? $u->display_name : '', 'c' => (string) $code, 'n' => (int) $n );
	if ( count( $l ) > 1000 ) { $l = array_slice( $l, -1000 ); }
	update_option( 'pp_scan_log', $l, false );
}
/* מידע על ברקוד שלא נמצא: הום פט סנטר, Open Pet/Food Facts, ומוצרים שלנו מאותו יצרן (תחילת ברקוד זהה) */
function pp_app_barcode_info( $r ) {
	global $wpdb;
	$c = preg_replace( '/\D+/', '', (string) $r['code'] );
	if ( strlen( $c ) < 8 ) { return array( 'online' => array(), 'near' => array() ); }
	$ck  = 'pp_bci_' . $c;
	$res = get_transient( $ck );
	if ( ! is_array( $res ) ) {
		$on = array();
		foreach ( array( 'products?sku=', 'products?type=variation&sku=', 'R:products?sku=' ) as $q ) {
			$host = 'homepetcenter.co.il';
			if ( 0 === strpos( $q, 'R:' ) ) {
				if ( $on ) { break; }
				$host = 'premio.co.il';
				$q    = substr( $q, 2 );
			}
			$rr = wp_remote_get( 'https://' . $host . '/wp-json/wc/store/v1/' . $q . rawurlencode( $c ), array( 'timeout' => 8 ) );
			if ( is_wp_error( $rr ) || 200 !== wp_remote_retrieve_response_code( $rr ) ) { continue; }
			$j = json_decode( wp_remote_retrieve_body( $rr ), true );
			if ( ! empty( $j[0] ) ) {
				$x    = $j[0];
				$pid  = ! empty( $x['parent'] ) ? (int) $x['parent'] : (int) $x['id'];
				if ( 'premio.co.il' === $host ) {
					$on[] = array( 'src' => 'Randi Pets (היבואן של פרמיו)', 'parent' => 1, 'name' => html_entity_decode( wp_strip_all_tags( (string) $x['name'] ), ENT_QUOTES, 'UTF-8' ), 'img' => isset( $x['images'][0]['thumbnail'] ) ? $x['images'][0]['thumbnail'] : '', 'url' => isset( $x['permalink'] ) ? $x['permalink'] : '', 'price' => '', 'hpc' => 0 );
					break;
				}
				$raw  = $x;
				$on[] = array( 'src' => 'Home Pet Center', 'parent' => ! empty( $x['parent'] ) ? 1 : 0, 'name' => html_entity_decode( wp_strip_all_tags( (string) $x['name'] ), ENT_QUOTES, 'UTF-8' ), 'img' => isset( $x['images'][0]['thumbnail'] ) ? $x['images'][0]['thumbnail'] : '', 'url' => isset( $x['permalink'] ) ? $x['permalink'] : '', 'price' => isset( $x['prices']['price'] ) ? ( (int) $x['prices']['price'] / pow( 10, (int) $x['prices']['currency_minor_unit'] ) ) : '', 'hpc' => $pid );
				break;
			}
		}
		foreach ( array( 'world.openpetfoodfacts.org', 'world.openfoodfacts.org' ) as $h ) {
			$rr = wp_remote_get( 'https://' . $h . '/api/v2/product/' . $c . '.json?fields=product_name,brands,quantity,image_front_small_url', array( 'timeout' => 6, 'user-agent' => 'PetProducts/1.0 (petproducts.co.il)' ) );
			if ( is_wp_error( $rr ) ) { continue; }
			$j = json_decode( wp_remote_retrieve_body( $rr ), true );
			if ( ! empty( $j['status'] ) && ! empty( $j['product'] ) ) {
				$pp   = $j['product'];
				$on[] = array( 'src' => ( false !== strpos( $h, 'pet' ) ? 'Open Pet Food Facts' : 'Open Food Facts' ), 'name' => trim( ( isset( $pp['brands'] ) ? $pp['brands'] . ' – ' : '' ) . ( isset( $pp['product_name'] ) ? $pp['product_name'] : '' ) . ( ! empty( $pp['quantity'] ) ? ' ' . $pp['quantity'] : '' ) ), 'img' => isset( $pp['image_front_small_url'] ) ? $pp['image_front_small_url'] : '', 'url' => 'https://' . $h . '/product/' . $c, 'price' => '', 'hpc' => 0 );
				break;
			}
		}
		$res = array( 'online' => $on );
		if ( isset( $raw ) ) { $res['raw'] = $raw; }
		set_transient( $ck, $res, 3 * DAY_IN_SECONDS );
	}
	/* המוצר שלנו שיובא מהום פט סנטר */
	foreach ( $res['online'] as $k => $o ) {
		$res['online'][ $k ]['ours'] = 0;
		if ( ! empty( $o['hpc'] ) ) {
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_pp_src' AND meta_value = %s LIMIT 1", 'hpc:' . (int) $o['hpc'] ) );
			if ( $id && 'trash' !== get_post_status( $id ) ) { $res['online'][ $k ]['ours'] = $id; $res['online'][ $k ]['ours_name'] = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ); }
		}
	}
	/* עדכון התור; מוצר שקיים רק בהום פט סנטר – נוסף לאתר (במחסן) */
	$first = isset( $res['online'][0] ) ? $res['online'][0] : null;
	$qd    = array( 'st' => $first ? 'online' : 'notfound', 'on' => $first ? $first['name'] : '', 'img' => $first ? $first['img'] : '', 'src' => $first ? $first['src'] : '' );
	foreach ( $res['online'] as $k => $o ) {
		if ( ! empty( $o['ours'] ) ) { $qd['st'] = 'ours'; $qd['pid'] = $o['ours']; break; }
		if ( 'Home Pet Center' === $o['src'] && empty( $o['parent'] ) && ! empty( $res['raw'] ) && current_user_can( 'pp_edit_products' ) || ( 'Home Pet Center' === $o['src'] && empty( $o['parent'] ) && ! empty( $res['raw'] ) && current_user_can( 'edit_products' ) ) ) {
			$new = pp_hpc_create( $res['raw'], $c );
			if ( $new ) {
				$res['online'][ $k ]['ours']      = $new;
				$res['online'][ $k ]['ours_name'] = html_entity_decode( get_the_title( $new ), ENT_QUOTES, 'UTF-8' );
				$res['online'][ $k ]['created']   = 1;
				$qd['st']  = 'added';
				$qd['pid'] = $new;
				delete_transient( $ck );
			}
			break;
		}
	}
	pp_scan_q_set( $c, $qd );
	unset( $res['raw'] );
	/* מוצרים שלנו עם תחילת ברקוד זהה (אותו יצרן / אותה סדרה) */
	$near = array();
	foreach ( array( 9, 8, 7 ) as $len ) {
		if ( strlen( $c ) <= $len ) { continue; }
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT p.ID, p.post_type, p.post_parent, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ('_global_unique_id','_sku') AND m.meta_value LIKE %s AND p.post_status NOT IN ('trash') AND p.post_type IN ('product','product_variation') LIMIT 40",
			$wpdb->esc_like( substr( $c, 0, $len ) ) . '%'
		) );
		foreach ( $rows as $x ) {
			$isv = ( 'product_variation' === $x->post_type );
			$pid = $isv ? (int) $x->post_parent : (int) $x->ID;
			if ( 'trash' === get_post_status( $pid ) ) { continue; }
			$k = $pid . '-' . ( $isv ? (int) $x->ID : 0 );
			if ( isset( $near[ $k ] ) ) { continue; }
			$v = $isv ? wc_get_product( (int) $x->ID ) : null;
			$near[ $k ] = array( 'id' => $pid, 'vid' => $isv ? (int) $x->ID : 0, 'name' => html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ), 'vname' => $v ? pp_var_label( $v ) : '', 'gtin' => $x->meta_value );
		}
		if ( count( $near ) >= 3 ) { break; }
	}
	/* כל הטעמים של אותה סדרה: מוצרים מאותו מותג ובאותו משקל כמו המוצרים שנמצאו (גם בלי ברקוד) */
	$ids = array();
	foreach ( $near as $x ) { $ids[ $x['id'] ] = 1; }
	foreach ( $res['online'] as $o ) { if ( ! empty( $o['ours'] ) ) { $ids[ (int) $o['ours'] ] = 1; } }
	if ( $ids ) {
		$brands = array();
		$wts    = array();
		foreach ( array_keys( $ids ) as $pid ) {
			$b = wp_get_post_terms( $pid, 'product_brand', array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $b ) ) { foreach ( $b as $bb ) { $brands[ (int) $bb ] = 1; } }
			if ( preg_match_all( '/(\d+(?:[.,]\d+)?)\s*(גרם|גר\b|ק"ג|ק״ג|קג|מ"ל|מ״ל|ליטר)/u', get_the_title( $pid ), $mm, PREG_SET_ORDER ) ) {
				foreach ( $mm as $w ) { $wts[ $w[1] . ' ' . $w[2] ] = $w[1]; }
			}
		}
		if ( $brands ) {
			$cand = get_posts( array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 300,
				'fields'         => 'ids',
				'tax_query'      => array( array( 'taxonomy' => 'product_brand', 'field' => 'term_id', 'terms' => array_keys( $brands ) ) ),
			) );
			foreach ( $cand as $pid ) {
				$k = $pid . '-0';
				if ( isset( $near[ $k ] ) ) { continue; }
				$tt = html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' );
				if ( $wts ) {
					$okw = false;
					foreach ( $wts as $lbl => $num ) { if ( preg_match( '/(^|[^\d.])' . preg_quote( $num, '/' ) . '\s*' . preg_quote( substr( $lbl, strlen( $num ) + 1 ), '/' ) . '/u', $tt ) ) { $okw = true; break; } }
					if ( ! $okw ) { continue; }
				}
				$near[ $k ] = array( 'id' => (int) $pid, 'vid' => 0, 'name' => $tt, 'vname' => '', 'gtin' => '', 'line' => 1, 'nob' => pp_has_barcode( $pid ) ? 0 : 1 );
			}
		}
	}
	$near = array_values( $near );
	usort( $near, function ( $a, $b ) { $x = ( empty( $b['nob'] ) ? 0 : 1 ) - ( empty( $a['nob'] ) ? 0 : 1 ); return $x ? $x : strcmp( $a['name'], $b['name'] ); } );
	$res['near'] = array_slice( $near, 0, 60 );
	return $res;
}
/* מילוי ברקודים בכמות (רק לשדה ריק), בלי רישום בהיסטוריה */
function pp_app_gtin_batch( $r ) {
	$items = (array) $r->get_param( 'items' );
	$res   = array( 'set' => 0, 'skip' => 0, 'err' => array() );
	foreach ( $items as $it ) {
		$pid  = (int) $it[0];
		$vid  = (int) $it[1];
		$code = preg_replace( '/\D+/', '', (string) $it[2] );
		$o    = wc_get_product( $vid ? $vid : $pid );
		if ( ! $o || ( $vid && (int) $o->get_parent_id() !== $pid ) || strlen( $code ) < 8 ) { $res['skip']++; continue; }
		if ( '' !== (string) $o->get_global_unique_id() ) { $res['skip']++; continue; }
		try {
			$o->set_global_unique_id( $code );
			$o->save();
			$res['set']++;
		} catch ( Exception $e ) {
			$res['err'][] = array( $pid, $vid, $code, $e->getMessage() );
		}
	}
	return $res;
}
/* ---- מבצעי כמות: "3 ב-10" ---- */
function pp_deal( $oid ) {
	$q = (int) get_post_meta( $oid, '_pp_deal_q', true );
	$p = (float) get_post_meta( $oid, '_pp_deal_p', true );
	return ( $q >= 2 && $p > 0 ) ? array( $q, $p ) : null;
}
function pp_deal_txt( $d ) { return $d[0] . ' ב-' . wc_format_localized_price( wc_format_decimal( $d[1], wc_get_price_decimals(), true ) ) . ' ₪'; }
function pp_deal_msg( $oid, $label ) {
	$d = pp_deal( $oid );
	return ( $label ? 'מבצע כמות של "' . $label . '": ' : 'מבצע כמות: ' ) . ( $d ? pp_deal_txt( $d ) : 'אין (או לא הושלם – כמות ומחיר)' );
}
function pp_deal_ids() {
	$ids = get_transient( 'pp_deal_ids' );
	if ( is_array( $ids ) ) { return $ids; }
	global $wpdb;
	$rows = $wpdb->get_results( "SELECT p.ID, p.post_type, p.post_parent FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_pp_deal_q' AND m.meta_value <> '' AND p.post_status IN ('publish','private')" );
	$ids  = array();
	foreach ( $rows as $r ) { if ( pp_deal( (int) $r->ID ) ) { $ids[] = 'product_variation' === $r->post_type ? (int) $r->post_parent : (int) $r->ID; } }
	$ids = array_values( array_unique( $ids ) );
	set_transient( 'pp_deal_ids', $ids, DAY_IN_SECONDS );
	return $ids;
}
function pp_deal_flush() { delete_transient( 'pp_deal_ids' ); }
function pp_deal_tag( $t ) { return '<span class="pp-deal" style="display:inline-block;margin-inline-start:6px;background:#e53935;color:#fff;border-radius:6px;padding:1px 8px;font-size:.85em;font-weight:700;white-space:nowrap">' . esc_html( $t ) . '</span>'; }
/* תצוגה באתר: תווית "מבצע 3 ב-10 ₪" ליד המחיר, וסימון כמבצע */
add_filter( 'woocommerce_get_price_html', function ( $html, $product ) {
	if ( is_admin() && ! wp_doing_ajax() ) { return $html; }
	$d = pp_deal( $product->get_id() );
	if ( $d ) { return $html . pp_deal_tag( 'מבצע ' . pp_deal_txt( $d ) ); }
	if ( $product->is_type( 'variable' ) && in_array( $product->get_id(), pp_deal_ids(), true ) ) { return $html . pp_deal_tag( 'יש מבצע כמות' ); }
	return $html;
}, 20, 2 );
add_filter( 'woocommerce_product_is_on_sale', function ( $on, $product ) {
	if ( $on ) { return $on; }
	return (bool) ( pp_deal( $product->get_id() ) || in_array( $product->get_id(), pp_deal_ids(), true ) );
}, 20, 2 );
add_filter( 'woocommerce_shortcode_products_query', function ( $args, $atts, $type ) {
	if ( 'sale_products' === $type ) {
		$args['post__in'] = array_values( array_unique( array_merge( isset( $args['post__in'] ) ? (array) $args['post__in'] : array( 0 ), pp_deal_ids() ) ) );
	}
	return $args;
}, 20, 3 );
/* בסל: כל N יחידות של אותו פריט במחיר המבצע, השאר במחיר הרגיל */
add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { return; }
	foreach ( $cart->get_cart() as $item ) {
		$pr = $item['data'];
		if ( ! $pr ) { continue; }
		$d = pp_deal( $pr->get_id() );
		if ( ! $d ) { continue; }
		$q    = (int) $item['quantity'];
		$unit = (float) wc_get_product( $pr->get_id() )->get_price( 'edit' );
		if ( $q < $d[0] || $unit <= 0 ) { continue; }
		$tot = floor( $q / $d[0] ) * $d[1] + ( $q % $d[0] ) * $unit;
		$pr->set_price( round( $tot / $q, 4 ) );
	}
}, 20 );
add_filter( 'woocommerce_cart_item_price', function ( $html, $item ) {
	$d = ! empty( $item['data'] ) ? pp_deal( $item['data']->get_id() ) : null;
	return $d ? $html . '<br><small class="pp-deal" style="color:#e53935;font-weight:700">מבצע ' . esc_html( pp_deal_txt( $d ) ) . '</small>' : $html;
}, 20, 2 );
/* ---- ספקים, מלאי מינימום והזמנות לספקים ---- */
function pp_suppliers() { $l = get_option( 'pp_suppliers', array() ); return is_array( $l ) ? $l : array(); }
function pp_suppliers_post( $r ) {
	$l  = pp_suppliers();
	$op = (string) $r['op'];
	if ( 'del' === $op ) {
		$id = (string) $r['id'];
		unset( $l[ $id ] );
	} elseif ( 'brands' === $op ) {
		$id = (string) $r['id'];
		if ( ! isset( $l[ $id ] ) ) { return new WP_Error( 'pp_bad', 'ספק לא נמצא', array( 'status' => 404 ) ); }
		$bs = array_values( array_unique( array_filter( array_map( 'intval', (array) $r['brands'] ) ) ) );
		$l[ $id ]['brands'] = $bs;
		$nm = array();
		foreach ( $bs as $b ) { $t = get_term( $b, 'product_brand' ); if ( $t && ! is_wp_error( $t ) ) { $nm[] = $t->name; } }
		pp_act( 0, 'ספקים', 'מותגים של ' . $l[ $id ]['name'] . ': ' . ( $nm ? implode( ', ', $nm ) : 'ללא' ) );
	} else {
		$name = trim( wp_strip_all_tags( (string) $r['name'] ) );
		if ( '' === $name ) { return new WP_Error( 'pp_bad', 'יש להזין שם ספק', array( 'status' => 400 ) ); }
		$id = (string) $r['id'];
		if ( '' === $id || ! isset( $l[ $id ] ) ) { $id = 's' . substr( md5( $name . microtime() ), 0, 8 ); }
		$keep = isset( $l[ $id ]['brands'] ) ? $l[ $id ]['brands'] : array();
		$l[ $id ] = array(
			'id'      => $id,
			'brands'  => $keep,
			'name'    => $name,
			'contact' => trim( wp_strip_all_tags( (string) $r['contact'] ) ),
			'phone'   => preg_replace( '/[^\d+]/', '', (string) $r['phone'] ),
			'email'   => sanitize_email( (string) $r['email'] ),
			'notes'   => trim( wp_strip_all_tags( (string) $r['notes'] ) ),
		);
		pp_act( 0, 'ספקים', ( '' === (string) $r['id'] ? 'הוסיף ספק: ' : 'עדכן ספק: ' ) . $name );
	}
	update_option( 'pp_suppliers', $l, false );
	return array_values( $l );
}
/* הספק של מוצר: מה שנקבע במוצר, אחרת לפי המותג */
function pp_sup_for( $pid ) {
	$sl  = pp_suppliers();
	$sup = (string) get_post_meta( $pid, '_pp_sup', true );
	if ( '' !== $sup && isset( $sl[ $sup ] ) ) { return array( $sup, false ); }
	$b = wp_get_post_terms( $pid, 'product_brand', array( 'fields' => 'ids' ) );
	if ( ! is_wp_error( $b ) && $b ) {
		foreach ( $sl as $k => $x ) { if ( ! empty( $x['brands'] ) && array_intersect( array_map( 'intval', $b ), array_map( 'intval', $x['brands'] ) ) ) { return array( $k, true ); } }
	}
	return array( '', false );
}
/* מוצרים וגדלים שהמלאי שלהם הגיע למינימום, מקובצים לפי ספק */
function pp_reorder_get() {
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_pp_min' AND meta_value <> ''" );
	$sl  = pp_suppliers();
	$g   = array();
	foreach ( array_unique( array_map( 'intval', $ids ) ) as $oid ) {
		$o = wc_get_product( $oid );
		if ( ! $o || 'trash' === get_post_status( $oid ) || ! $o->managing_stock() ) { continue; }
		$min = (int) get_post_meta( $oid, '_pp_min', true );
		$qty = (int) $o->get_stock_quantity();
		if ( $qty > $min ) { continue; }
		$isv = $o->is_type( 'variation' );
		$pid = $isv ? (int) $o->get_parent_id() : $oid;
		if ( 'trash' === get_post_status( $pid ) ) { continue; }
		list( $sup ) = pp_sup_for( $pid );
		$oq  = get_post_meta( $oid, '_pp_oq', true );
		$oq  = '' === $oq ? max( 1, $min * 2 - $qty ) : (int) $oq;
		$cost = get_post_meta( $oid, '_pp_cost', true );
		if ( ! isset( $g[ $sup ] ) ) { $g[ $sup ] = array( 'sup' => $sup ? $sl[ $sup ] : null, 'items' => array() ); }
		$g[ $sup ]['items'][] = array(
			'id'    => $pid,
			'vid'   => $isv ? $oid : 0,
			'name'  => html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ) . ( $isv ? ' – ' . pp_var_label( $o ) : '' ),
			'sku'   => $o->get_sku(),
			'gtin'  => method_exists( $o, 'get_global_unique_id' ) ? $o->get_global_unique_id() : '',
			'qty'   => $qty,
			'min'   => $min,
			'oq'    => $oq,
			'cost'  => '' === $cost ? null : (float) $cost,
		);
	}
	foreach ( $g as $k => $x ) { usort( $g[ $k ]['items'], function ( $a, $b ) { return strcmp( $a['name'], $b['name'] ); } ); }
	return array_values( $g );
}
/* רישום הזמנה שנשלחה לספק (השליחה עצמה – מהטלפון, באישור המשתמש) */
function pp_po_post( $r ) {
	$l   = (array) get_option( 'pp_po', array() );
	$u   = wp_get_current_user();
	$sup = (string) $r['sup'];
	$sl  = pp_suppliers();
	$items = array();
	foreach ( (array) $r['items'] as $it ) {
		$items[] = array( 'name' => wp_strip_all_tags( (string) $it['name'] ), 'q' => (int) $it['q'], 'c' => ( isset( $it['c'] ) && '' !== $it['c'] && null !== $it['c'] ) ? (float) $it['c'] : null );
	}
	$po  = array( 'n' => count( $l ) + 1, 't' => current_time( 'mysql' ), 'u' => $u ? $u->display_name : '', 'sup' => $sup, 'sname' => isset( $sl[ $sup ] ) ? $sl[ $sup ]['name'] : '', 'via' => sanitize_key( (string) $r['via'] ), 'items' => $items, 'total' => (float) $r['total'] );
	$l[] = $po;
	if ( count( $l ) > 500 ) { $l = array_slice( $l, -500 ); }
	update_option( 'pp_po', $l, false );
	pp_act( 0, 'הזמנות לספקים', 'הזמנה #' . $po['n'] . ' לספק ' . $po['sname'] . ' (' . count( $items ) . ' פריטים)' );
	return $po;
}
function pp_app_item( $r ) {
	$p = wc_get_product( (int) $r['id'] );
	if ( ! $p ) { return new WP_Error( 'nf', 'המוצר לא נמצא', array( 'status' => 404 ) ); }
	return pp_app_item_data( $p );
}

/* ---- עריכה ---- */
function pp_app_edit( WP_REST_Request $r ) {
	$id = (int) $r['id'];
	$op = (string) $r['op'];
	$p  = wc_get_product( $id );
	if ( ! $p || $p->is_type( 'variation' ) ) { return new WP_Error( 'pp_bad', 'המוצר לא נמצא', array( 'status' => 404 ) ); }
	$name = $p->get_name();
	try {
		switch ( $op ) {
			case 'field':
				$msg = pp_app_set_field( $p, (string) $r['f'], $r['v'] );
				break;
			case 'trash':
				wp_trash_post( $id );
				$msg = 'מחק את המוצר (הועבר לפח)';
				break;
			case 'restore':
				wp_untrash_post( $id );
				$msg = 'שחזר את המוצר מהפח (למחסן)';
				break;
			case 'var_add':
				$msg = pp_app_var_add( $p, (array) $r['vals'] );
				break;
			case 'var_set':
				$msg = pp_app_var_set( $p, (int) $r['vid'], (string) $r['f'], $r['v'] );
				break;
			case 'var_del':
				$msg = pp_app_var_del( $p, (int) $r['vid'] );
				break;
			default:
				throw new Exception( 'פעולה לא מוכרת' );
		}
	} catch ( Exception $e ) {
		return new WP_Error( 'pp_bad', $e->getMessage(), array( 'status' => 400 ) );
	}
	if ( $msg ) { pp_act( $id, $name, $msg ); }
	clean_post_cache( $id );
	wc_delete_product_transients( $id );
	return pp_app_item_data( wc_get_product( $id ) );
}
function pp_app_set_field( $p, $f, $v ) {
	$id = $p->get_id();
	switch ( $f ) {
		case 'name':
			$v   = trim( wp_strip_all_tags( (string) $v ) );
			$old = $p->get_name();
			if ( '' === $v ) { throw new Exception( 'שם המוצר לא יכול להיות ריק' ); }
			if ( $old === $v ) { return ''; }
			$p->set_name( $v );
			$p->save();
			return 'שינה שם מ-"' . $old . '" ל-"' . $v . '"';
		case 'status':
			$v = ( 'publish' === $v ) ? 'publish' : 'draft';
			if ( $p->get_status() === $v ) { return ''; }
			$p->set_status( $v );
			$p->save();
			return ( 'publish' === $v ) ? 'החזיר לחנות (מוצג באתר)' : 'העביר למחסן (לא מוצג באתר)';
		case 'brand':
			$b = (int) $v;
			wp_set_object_terms( $id, $b ? array( $b ) : array(), 'product_brand' );
			$t = $b ? get_term( $b, 'product_brand' ) : null;
			return 'שינה מותג ל-' . ( ( $t && ! is_wp_error( $t ) ) ? $t->name : 'ללא מותג' );
		case 'cats':
			$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $v ) ) ) );
			$p->set_category_ids( $ids );
			$p->save();
			$names = array();
			foreach ( $ids as $c ) { $t = get_term( $c, 'product_cat' ); if ( $t && ! is_wp_error( $t ) ) { $names[] = $t->name; } }
			return 'שינה קטגוריות: ' . ( $names ? implode( ', ', $names ) : 'ללא' );
		case 'sku':
			$p->set_sku( wc_clean( (string) $v ) );
			$p->save();
			return 'שינה מק"ט ל-' . ( '' === (string) $v ? 'ריק' : $v );
		case 'gtin':
			if ( ! method_exists( $p, 'set_global_unique_id' ) ) { throw new Exception( 'לא נתמך' ); }
			$p->set_global_unique_id( wc_clean( (string) $v ) );
			$p->save();
			return 'שינה ברקוד ל-' . ( '' === (string) $v ? 'ריק' : $v );
		case 'weight':
			$p->set_weight( wc_format_decimal( (string) $v ) );
			$p->save();
			return 'שינה משקל ל-' . ( '' === (string) $v ? 'ריק' : $v . ' ק"ג' );
		case 'sup':
			$sl = pp_suppliers();
			$v  = (string) $v;
			if ( '' !== $v && ! isset( $sl[ $v ] ) ) { throw new Exception( 'ספק לא מוכר' ); }
			update_post_meta( $id, '_pp_sup', $v );
			return '' === $v ? 'הסיר ספק' : 'קבע ספק: ' . $sl[ $v ]['name'];
		case 'deal_q':
		case 'deal_p':
			$v = trim( (string) $v );
			if ( '' !== $v && ( ! is_numeric( $v ) || $v <= 0 || ( 'deal_q' === $f && (int) $v < 2 ) ) ) { throw new Exception( 'deal_q' === $f ? 'כמות במבצע – מספר מ-2 ומעלה' : 'יש להזין מחיר' ); }
			update_post_meta( $id, 'deal_q' === $f ? '_pp_deal_q' : '_pp_deal_p', '' === $v ? '' : ( 'deal_q' === $f ? (int) $v : wc_format_decimal( $v ) ) );
			pp_deal_flush();
			return pp_deal_msg( $id, '' );
		case 'min':
		case 'oq':
			$v = trim( (string) $v );
			if ( '' !== $v && ( ! is_numeric( $v ) || $v < 0 ) ) { throw new Exception( 'יש להזין מספר' ); }
			update_post_meta( $id, 'min' === $f ? '_pp_min' : '_pp_oq', '' === $v ? '' : (int) $v );
			return ( 'min' === $f ? 'מלאי מינימום להזמנה: ' : 'כמות להזמנה מהספק: ' ) . ( '' === $v ? 'ריק' : (int) $v );
		case 'qty':
			if ( '' === trim( (string) $v ) ) {
				$p->set_manage_stock( false );
				$p->save();
				return 'הפסיק לספור מלאי';
			}
			if ( ! is_numeric( $v ) ) { throw new Exception( 'יש להזין מספר' ); }
			$p->set_manage_stock( true );
			$p->set_stock_quantity( (int) $v );
			$p->save();
			return 'עדכן כמות במלאי: ' . (int) $v;
		case 'stock':
			$s = ( 'outofstock' === $v ) ? 'outofstock' : 'instock';
			$p->set_stock_status( $s );
			$p->save();
			return 'outofstock' === $s ? 'סימן "אזל מהמלאי"' : 'סימן "במלאי"';
		case 'short':
			$p->set_short_description( wp_kses_post( (string) $v ) );
			$p->save();
			return 'עדכן תיאור קצר';
		case 'desc':
			$p->set_description( wp_kses_post( (string) $v ) );
			$p->save();
			return 'עדכן תיאור מלא';
		case 'images':
			$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $v ) ) ) );
			$p->set_image_id( $ids ? $ids[0] : '' );
			$p->set_gallery_image_ids( array_slice( $ids, 1 ) );
			$p->save();
			return 'עדכן תמונות – ' . ( 1 === count( $ids ) ? 'תמונה אחת' : count( $ids ) . ' תמונות' );
		case 'img_url':
			/* הוספת תמונה מכתובת (תמונת יצרן/יבואן) – רק למנהל */
			if ( ! current_user_can( 'manage_woocommerce' ) ) { throw new Exception( 'אין הרשאה' ); }
			$u = esc_url_raw( (string) $v );
			if ( ! preg_match( '#^https://#', $u ) ) { throw new Exception( 'כתובת לא תקינה' ); }
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$aid = media_sideload_image( $u, $p->get_id(), $p->get_name(), 'id' );
			if ( is_wp_error( $aid ) ) { throw new Exception( $aid->get_error_message() ); }
			if ( ! $p->get_image_id() ) { $p->set_image_id( $aid ); } else { $g = $p->get_gallery_image_ids(); $g[] = $aid; $p->set_gallery_image_ids( $g ); }
			$p->save();
			return 'הוסיף תמונה';
		case 'attr_set':
			$v = (array) $v;
			return pp_app_attr_set( $p, isset( $v['key'] ) ? (string) $v['key'] : '', isset( $v['name'] ) ? (string) $v['name'] : '', isset( $v['value'] ) ? (string) $v['value'] : '' );
	}
	throw new Exception( 'שדה לא מוכר' );
}
function pp_app_term_ids( $tax, $vals ) {
	$out = array();
	foreach ( $vals as $x ) {
		$t = get_term_by( 'name', $x, $tax );
		if ( ! $t ) {
			$res = wp_insert_term( $x, $tax );
			if ( is_wp_error( $res ) ) { throw new Exception( $res->get_error_message() ); }
			$out[] = (int) $res['term_id'];
		} else {
			$out[] = (int) $t->term_id;
		}
	}
	return $out;
}
function pp_app_attr_set( $p, $key, $label, $value ) {
	$atts = $p->get_attributes();
	$vals = array_values( array_filter( array_map( 'trim', explode( ',', wp_strip_all_tags( $value ) ) ), 'strlen' ) );
	if ( '' !== $key && isset( $atts[ $key ] ) ) {
		$a  = clone $atts[ $key ];
		$nm = wc_attribute_label( $a->get_name(), $p );
		if ( $a->get_variation() ) { throw new Exception( 'זה מאפיין של גדלים – עורכים אותו בגדלים עצמם' ); }
		if ( ! $vals ) {
			unset( $atts[ $key ] );
			$p->set_attributes( $atts );
			$p->save();
			return 'הסיר מאפיין ' . $nm;
		}
		$a->set_options( $a->is_taxonomy() ? pp_app_term_ids( $a->get_name(), $vals ) : $vals );
		$atts[ $key ] = $a;
		$p->set_attributes( $atts );
		$p->save();
		return 'שינה ' . $nm . ': ' . implode( ', ', $vals );
	}
	$label = trim( wp_strip_all_tags( $label ) );
	if ( '' === $label || ! $vals ) { throw new Exception( 'יש למלא שם מאפיין וערך' ); }
	$a = new WC_Product_Attribute();
	$tax = '';
	foreach ( wc_get_attribute_taxonomies() as $tx ) {
		if ( $tx->attribute_label === $label ) {
			$tax = wc_attribute_taxonomy_name( $tx->attribute_name );
			$a->set_id( (int) $tx->attribute_id );
			break;
		}
	}
	if ( $tax ) {
		if ( isset( $atts[ $tax ] ) ) { throw new Exception( 'המאפיין כבר קיים במוצר' ); }
		$a->set_name( $tax );
		$a->set_options( pp_app_term_ids( $tax, $vals ) );
		$k = $tax;
	} else {
		$k = sanitize_title( $label );
		if ( isset( $atts[ $k ] ) ) { throw new Exception( 'המאפיין כבר קיים במוצר' ); }
		$a->set_id( 0 );
		$a->set_name( $label );
		$a->set_options( $vals );
	}
	$a->set_visible( true );
	$a->set_variation( false );
	$a->set_position( count( $atts ) );
	$atts[ $k ] = $a;
	$p->set_attributes( $atts );
	$p->save();
	return 'הוסיף מאפיין ' . $label . ': ' . implode( ', ', $vals );
}
function pp_attr_ensure( $p, $key, $value ) {
	$atts = $p->get_attributes();
	if ( ! isset( $atts[ $key ] ) ) { throw new Exception( 'מאפיין לא קיים' ); }
	$a     = clone $atts[ $key ];
	$value = trim( wp_strip_all_tags( (string) $value ) );
	if ( '' === $value ) { throw new Exception( 'ערך ריק' ); }
	if ( $a->is_taxonomy() ) {
		$tid  = pp_app_term_ids( $a->get_name(), array( $value ) );
		$tid  = $tid[0];
		$opts = array_map( 'intval', $a->get_options() );
		if ( ! in_array( $tid, $opts, true ) ) {
			$opts[] = $tid;
			$a->set_options( $opts );
			$atts[ $key ] = $a;
			$p->set_attributes( $atts );
			$p->save();
		}
		$t = get_term( $tid, $a->get_name() );
		return $t->slug;
	}
	$opts = $a->get_options();
	if ( ! in_array( $value, $opts, true ) ) {
		$opts[] = $value;
		$a->set_options( $opts );
		$atts[ $key ] = $a;
		$p->set_attributes( $atts );
		$p->save();
	}
	return $value;
}
function pp_attr_prune( $pid ) {
	$p = wc_get_product( $pid );
	if ( ! $p ) { return; }
	$used = array();
	foreach ( $p->get_children() as $cid ) {
		$c = wc_get_product( $cid );
		if ( ! $c ) { continue; }
		foreach ( $c->get_attributes() as $k => $val ) { $used[ $k ][] = (string) $val; }
	}
	$atts = $p->get_attributes();
	$ch   = false;
	foreach ( $atts as $k => $a ) {
		if ( ! $a->get_variation() ) { continue; }
		$u = isset( $used[ $k ] ) ? $used[ $k ] : array();
		if ( in_array( '', $u, true ) ) { continue; }
		$opts = $a->get_options();
		$keep = array();
		foreach ( $opts as $o ) {
			$cmp = (string) $o;
			if ( $a->is_taxonomy() ) {
				$t   = get_term( (int) $o, $a->get_name() );
				$cmp = ( $t && ! is_wp_error( $t ) ) ? $t->slug : '';
			}
			if ( in_array( $cmp, $u, true ) ) { $keep[] = $o; }
		}
		if ( $keep && count( $keep ) !== count( $opts ) ) {
			$a = clone $a;
			$a->set_options( $keep );
			$atts[ $k ] = $a;
			$ch = true;
		}
	}
	if ( $ch ) {
		$p->set_attributes( $atts );
		$p->save();
	}
}
function pp_var_dupe( $p, $set, $skip ) {
	foreach ( $p->get_children() as $cid ) {
		if ( (int) $cid === (int) $skip ) { continue; }
		$c = wc_get_product( $cid );
		if ( $c && $c->get_attributes() == $set ) { throw new Exception( 'כבר קיים גודל / סוג כזה' ); }
	}
}
function pp_var_label( $v ) {
	return html_entity_decode( wc_get_formatted_variation( $v, true, false, false ), ENT_QUOTES, 'UTF-8' );
}
function pp_app_var_add( $p, $vals ) {
	if ( ! $p->is_type( 'variable' ) ) { throw new Exception( 'למוצר הזה אין גדלים' ); }
	$set  = array();
	$disp = array();
	foreach ( $p->get_attributes() as $k => $a ) {
		if ( ! $a->get_variation() ) { continue; }
		$x = isset( $vals[ $k ] ) ? trim( (string) $vals[ $k ] ) : '';
		if ( '' === $x ) { throw new Exception( 'יש למלא ' . wc_attribute_label( $a->get_name(), $p ) ); }
		$set[ $k ] = pp_attr_ensure( $p, $k, $x );
		$disp[]    = $x;
	}
	if ( ! $set ) { throw new Exception( 'למוצר אין מאפיין גדלים' ); }
	pp_var_dupe( $p, $set, 0 );
	$v = new WC_Product_Variation();
	$v->set_parent_id( $p->get_id() );
	$v->set_attributes( $set );
	$v->set_status( 'publish' );
	$v->set_stock_status( 'instock' );
	$v->save();
	WC_Product_Variable::sync( $p->get_id() );
	return 'הוסיף גודל / סוג: ' . implode( ' · ', $disp );
}
function pp_app_var_set( $p, $vid, $f, $val ) {
	$v = wc_get_product( $vid );
	if ( ! $v || (int) $v->get_parent_id() !== (int) $p->get_id() ) { throw new Exception( 'הגודל לא נמצא' ); }
	$label = pp_var_label( $v );
	if ( 0 === strpos( $f, 'attr:' ) ) {
		$k    = substr( $f, 5 );
		$atts = $p->get_attributes();
		if ( ! isset( $atts[ $k ] ) || ! $atts[ $k ]->get_variation() ) { throw new Exception( 'מאפיין לא קיים' ); }
		$x = trim( (string) $val );
		if ( '' === $x ) { throw new Exception( 'הערך לא יכול להיות ריק' ); }
		$set       = $v->get_attributes();
		$set[ $k ] = pp_attr_ensure( $p, $k, $x );
		pp_var_dupe( $p, $set, $vid );
		$v->set_attributes( $set );
		$v->save();
		pp_attr_prune( $p->get_id() );
		WC_Product_Variable::sync( $p->get_id() );
		return 'שינה גודל / סוג "' . $label . '" ל-"' . $x . '"';
	}
	switch ( $f ) {
		case 'sku':
			$v->set_sku( wc_clean( (string) $val ) );
			$m = 'שינה מק"ט של "' . $label . '" ל-' . ( '' === (string) $val ? 'ריק' : $val );
			break;
		case 'gtin':
			if ( ! method_exists( $v, 'set_global_unique_id' ) ) { throw new Exception( 'לא נתמך' ); }
			$v->set_global_unique_id( wc_clean( (string) $val ) );
			$m = 'שינה ברקוד של "' . $label . '" ל-' . ( '' === (string) $val ? 'ריק' : $val );
			break;
		case 'weight':
			$v->set_weight( wc_format_decimal( (string) $val ) );
			$m = 'שינה משקל של "' . $label . '" ל-' . ( '' === (string) $val ? 'ריק' : $val . ' ק"ג' );
			break;
		case 'deal_q':
		case 'deal_p':
			$val = trim( (string) $val );
			if ( '' !== $val && ( ! is_numeric( $val ) || $val <= 0 || ( 'deal_q' === $f && (int) $val < 2 ) ) ) { throw new Exception( 'deal_q' === $f ? 'כמות במבצע – מספר מ-2 ומעלה' : 'יש להזין מחיר' ); }
			update_post_meta( $v->get_id(), 'deal_q' === $f ? '_pp_deal_q' : '_pp_deal_p', '' === $val ? '' : ( 'deal_q' === $f ? (int) $val : wc_format_decimal( $val ) ) );
			pp_deal_flush();
			return pp_deal_msg( $v->get_id(), $label );
		case 'min':
		case 'oq':
			$val = trim( (string) $val );
			if ( '' !== $val && ( ! is_numeric( $val ) || $val < 0 ) ) { throw new Exception( 'יש להזין מספר' ); }
			update_post_meta( $v->get_id(), 'min' === $f ? '_pp_min' : '_pp_oq', '' === $val ? '' : (int) $val );
			$m = ( 'min' === $f ? 'מלאי מינימום להזמנה של "' : 'כמות להזמנה של "' ) . $label . '": ' . ( '' === $val ? 'ריק' : (int) $val );
			return $m;
		case 'stock':
			$s = ( 'outofstock' === $val ) ? 'outofstock' : 'instock';
			$v->set_stock_status( $s );
			$m = ( 'outofstock' === $s ? 'סימן "אזל" ל-"' : 'סימן "במלאי" ל-"' ) . $label . '"';
			break;
		case 'qty':
			if ( '' === trim( (string) $val ) ) {
				$v->set_manage_stock( false );
				$m = 'הפסיק לספור מלאי של "' . $label . '"';
			} else {
				if ( ! is_numeric( $val ) ) { throw new Exception( 'יש להזין מספר' ); }
				$v->set_manage_stock( true );
				$v->set_stock_quantity( (int) $val );
				$m = 'עדכן כמות במלאי של "' . $label . '": ' . (int) $val;
			}
			break;
		case 'on':
			$on = ( true === $val || 1 === $val || '1' === $val || 'true' === $val );
			$v->set_status( $on ? 'publish' : 'private' );
			$m = ( $on ? 'הפעיל את "' : 'השבית את "' ) . $label . '"';
			break;
		case 'image':
			$v->set_image_id( (int) $val );
			$m = 'שינה תמונה של "' . $label . '"';
			break;
		default:
			throw new Exception( 'שדה לא מוכר' );
	}
	$v->save();
	WC_Product_Variable::sync( $p->get_id() );
	return $m;
}
function pp_app_var_del( $p, $vid ) {
	$v = wc_get_product( $vid );
	if ( ! $v || (int) $v->get_parent_id() !== (int) $p->get_id() ) { throw new Exception( 'הגודל לא נמצא' ); }
	$label = pp_var_label( $v );
	$v->delete( true );
	pp_attr_prune( $p->get_id() );
	WC_Product_Variable::sync( $p->get_id() );
	return 'מחק גודל / סוג "' . $label . '"';
}

/* ---- מותגים וקטגוריות עם ספירה (בחנות / הכל) ---- */
function pp_app_terms( $tax ) {
	global $wpdb;
	$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false ) );
	if ( is_wp_error( $terms ) ) { return array(); }
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT tt.term_id AS t, p.ID AS id, p.post_status AS s FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = 'product' AND p.post_status IN ('publish','draft','pending','private') WHERE tt.taxonomy = %s",
		$tax
	) );
	$sets = array();
	foreach ( $rows as $r ) { $sets[ (int) $r->t ][ (int) $r->id ] = $r->s; }
	$kids = array();
	foreach ( $terms as $t ) { $kids[ (int) $t->parent ][] = (int) $t->term_id; }
	$o = array();
	foreach ( $terms as $t ) {
		$all   = array();
		$stack = array( (int) $t->term_id );
		while ( $stack ) {
			$c = array_pop( $stack );
			if ( isset( $sets[ $c ] ) ) { $all = $all + $sets[ $c ]; }
			if ( isset( $kids[ $c ] ) ) { $stack = array_merge( $stack, $kids[ $c ] ); }
		}
		$pub = 0;
		foreach ( $all as $s ) { if ( 'publish' === $s ) { $pub++; } }
		$iid = (int) get_term_meta( $t->term_id, 'thumbnail_id', true );
		$o[] = array( (int) $t->term_id, html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ), (int) $t->parent, $pub, $iid ? (string) wp_get_attachment_image_url( $iid, 'medium' ) : '', count( $all ) );
	}
	return $o;
}

function pp_app_render() {
	$ga = array();
	foreach ( wc_get_attribute_taxonomies() as $tx ) { $ga[] = $tx->attribute_label; }
	$me  = wp_get_current_user();
	$cfg = array(
		'rest'    => esc_url_raw( rest_url( 'pp/v1/prices' ) ),
		'base'    => esc_url_raw( rest_url( 'pp/v1/' ) ),
		'edit'    => esc_url_raw( rest_url( 'pp/v1/edit' ) ),
		'media'   => esc_url_raw( rest_url( 'wp/v2/media' ) ),
		'nonce'   => wp_create_nonce( 'wp_rest' ),
		'canEdit' => pp_can_edit_products(),
		'club'    => wc_get_page_permalink( 'myaccount' ),
		'bl'      => pp_app_terms( 'product_brand' ),
		'cl'      => pp_app_terms( 'product_cat' ),
		'ga'      => $ga,
		'me'      => $me ? $me->display_name : '',
		'low'     => (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ),
		'login'   => $me ? $me->user_login : '',
		'logout'  => wp_logout_url( admin_url( 'admin.php?page=pp-app' ) ),
	);
	$icon = get_site_icon_url( 192 );
	?><!doctype html>
<html lang="he" dir="rtl"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#1f6b4f">
<meta name="robots" content="noindex,nofollow">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="מחירים">
<title>Pet Products - ניהול מוצרים ומחירים</title>
<link rel="manifest" href="<?php echo esc_url( rest_url( 'pp/v1/app-manifest' ) ); ?>">
<?php if ( $icon ) { ?><link rel="icon" href="<?php echo esc_url( $icon ); ?>"><link rel="apple-touch-icon" href="<?php echo esc_url( $icon ); ?>"><?php } ?>
<style>
*{box-sizing:border-box}
html,body{margin:0;background:#f4f6f5;color:#1d2b25;font:15px/1.45 system-ui,-apple-system,"Segoe UI",Arial,sans-serif;-webkit-text-size-adjust:100%}
a{color:#1f6b4f}
button,input,select,textarea{font:inherit}
.bar{background:#1f6b4f;color:#fff;padding:10px 12px;box-shadow:0 2px 6px rgba(0,0,0,.15)}
.on-det .bar{position:sticky;top:0;z-index:5}
.bar h1{font-size:17px;margin:0 0 8px;display:flex;justify-content:space-between;align-items:center;gap:8px;min-height:40px}
.bar h1 small{font-weight:400;font-size:13px;opacity:.85}
.on-det .bar h1{margin:0}
.hb{display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end;min-width:0}@media(max-width:430px){.hb{gap:4px}.hb .btn{padding:8px 9px;font-size:14px}}
.srow{display:flex;gap:6px}
.srow input{flex:1;min-width:0;border:0;border-radius:10px;padding:10px 12px;font-size:16px}
.btn{border:0;border-radius:10px;padding:10px 14px;min-height:42px;font-size:15px;background:#e7f1ec;color:#1f6b4f;cursor:pointer;font-weight:600;white-space:nowrap;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:4px}
.bar .btn{background:#fff}
.btn.pri{background:#1f6b4f;color:#fff}
.btn.red{background:#fde8e6;color:#b42318}
.btn.full{width:100%;margin-top:8px}
.btn:disabled{opacity:.4}
.sw{display:flex;align-items:center;gap:10px;cursor:pointer;min-height:42px}
.sw input{appearance:none;-webkit-appearance:none;width:46px;height:26px;border-radius:13px;background:#c9d3ce;position:relative;flex:none;margin:0;cursor:pointer;transition:background .15s}
.sw input:before{content:"";position:absolute;top:3px;right:3px;width:20px;height:20px;border-radius:50%;background:#fff;transition:right .15s}
.sw input:checked{background:#2e9e6b}
.sw input:checked:before{right:23px}
.bar .sw{font-size:14px;margin-top:6px}
.bar .sw input{background:rgba(255,255,255,.35)}
.bar .sw input:checked{background:#8fe0b6}
.flt{display:none;grid-template-columns:1fr 1fr;gap:6px;margin-top:8px}
.flt.on{display:grid}
.flt select{width:100%;border:0;border-radius:10px;padding:10px;font-size:15px;min-height:42px}
.flt .stw{display:none}
.all-on .flt .stw{display:block}
.flt label.ck{grid-column:1/-1;display:flex;gap:8px;align-items:center;font-size:14px;min-height:36px}
.flt label.ck input{width:20px;height:20px}
.tabs{display:grid;grid-template-columns:repeat(3,1fr);gap:5px;margin:0 0 8px}
.tabs button{border:0;border-radius:10px;padding:8px 2px;min-height:40px;background:rgba(255,255,255,.18);color:#fff;font-weight:600;font-size:12.5px;cursor:pointer}
.tabs button.on{background:#fff;color:#1f6b4f}
.on-det .tabs,.on-det .srow,.on-det .flt,.on-det #bt-f,.on-det #bt-help,.on-det .bar .sw{display:none!important}
.on-vw .lst{display:none}
.on-vw .vw{display:block!important}
.on-det .vw,.on-det .lst{display:none!important}
.vw-nosrch #srow,.vw-nosrch #bt-f,.vw-nosrch .flt,.vw-nosrch .bar .sw{display:none!important}
.on-vw #bt-f,.on-vw .flt{display:none!important}
.wrap{max-width:900px;margin:0 auto;padding:10px 12px}
.cnt{font-size:13px;color:#5b6b63;margin:2px 4px 8px}
.card{display:flex;gap:10px;align-items:center;background:#fff;border-radius:12px;padding:8px;margin-bottom:8px;box-shadow:0 1px 3px rgba(0,0,0,.07);cursor:pointer}
.card img,.card .ni{width:64px;height:64px;object-fit:contain;border-radius:8px;background:#f2f2f2;flex:none}
.card .t{flex:1;min-width:0}
.card .nm{font-weight:600;font-size:14px;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.card .mt{font-size:12px;color:#6b7a72;margin-top:2px}
.qpub{border:0;border-radius:8px;background:#e7f1ec;color:#1f6b4f;font-weight:600;font-size:12px;padding:6px 8px;min-height:34px;cursor:pointer;flex:none}
.pr{display:flex;flex-wrap:wrap;gap:4px;margin-top:4px}
.tg{font-size:12px;border-radius:6px;padding:1px 6px;background:#eef3f0}
.tg.no{background:#fde8e6;color:#b42318}
.tg.dr{background:#fff3d6;color:#8a5a00}
.tg.ok{background:#2e9e6b;color:#fff;font-weight:700}
.card.done{border-inline-start:6px solid #2e9e6b;background:#f1faf4}
.card.part{border-inline-start:6px solid #9bd3b4}
.flt #f-man,.flt #f-stk{grid-column:auto}
.more{display:block;width:100%;margin:6px 0 30px}
.det{display:none}
.on-det .det{display:block}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(105px,1fr));gap:8px}
.tile{background:#fff;border-radius:12px;padding:8px;text-align:center;box-shadow:0 1px 3px rgba(0,0,0,.07);cursor:pointer;font-size:13px;line-height:1.3}
.tile img,.tile .ni{display:block;width:100%;height:64px;object-fit:contain;margin-bottom:6px;background:#f6f8f7;border-radius:8px}
.tile b{display:block}
.tile small{color:#6b7a72}
.tile.dim{opacity:.6}.tile{position:relative}.mbox .btn.full{white-space:normal;line-height:1.35;height:auto;min-height:44px}.tdel{position:absolute;top:4px;left:4px;width:28px;height:28px;border:0;border-radius:8px;background:rgba(255,255,255,.92);box-shadow:0 1px 3px rgba(0,0,0,.15);font-size:14px;line-height:28px;padding:0;cursor:pointer}
.crumb{display:flex;gap:8px;margin-bottom:10px}
.crumb .btn{flex:1}
.box{background:#fff;border-radius:12px;padding:12px;margin-top:10px;box-shadow:0 1px 3px rgba(0,0,0,.07)}
.box h2{font-size:18px;margin:0 0 6px}
.box h3{font-size:15px;margin:0 0 8px;color:#1f6b4f}
.mut{font-size:13px;color:#6b7a72;margin-top:6px}
.stbox{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.stbox.pub{background:#e9f7ef}
.stbox.hid{background:#fff6e0}
.stbox .sw span{font-weight:700}
.warn{background:#fde8e6}
.gal{display:flex;gap:8px;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:4px}
.gi{position:relative;flex:none;width:min(70vw,260px);scroll-snap-align:start;background:#f6f8f7;border-radius:10px;padding:6px}
.gi img{display:block;width:100%;height:190px;object-fit:contain}
.mainb{position:absolute;top:8px;right:8px;background:#1f6b4f;color:#fff;font-size:12px;border-radius:6px;padding:1px 6px}
.gb{display:flex;gap:6px;margin-top:6px}
.gb button{flex:1;border:0;border-radius:8px;min-height:38px;background:#e7f1ec;color:#1f6b4f;font-weight:600;font-size:13px;cursor:pointer}
.gb button.red{background:#fde8e6;color:#b42318}
.up{margin-top:8px;width:100%}
textarea,.f input,.f select,.ar input{width:100%;border:1px solid #cfd8d3;border-radius:10px;padding:10px;font-size:16px;background:#fff;color:#1d2b25}
textarea{resize:vertical;line-height:1.5}
textarea.code{font-size:13px;font-family:monospace;direction:ltr;text-align:left}
.f{display:flex;flex-direction:column;gap:4px;font-size:13px;color:#5b6b63;margin-top:8px}
.f>span{font-weight:600}
.fg{display:grid;grid-template-columns:1fr 1fr;gap:0 10px}
.fg .f.w{grid-column:1/-1}
.ar{display:flex;gap:6px;align-items:center}
.x{border:0;border-radius:10px;background:#fde8e6;color:#b42318;min-width:42px;min-height:42px;font-size:16px;cursor:pointer;flex:none}
.chips{display:flex;flex-wrap:wrap;gap:4px;margin:2px 0 6px}
.prg{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.prg .f{margin-top:0}
.prg input{font-size:18px;padding:10px;border:1px solid #cfd8d3;border-radius:10px;width:100%;text-align:center}
.prg input:focus,textarea:focus,.f input:focus,.f select:focus{outline:2px solid #1f6b4f;border-color:#1f6b4f}
.res{grid-column:1/-1;display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;font-size:14px;background:#f4f8f6;border-radius:8px;padding:6px 10px}
.res .neg{color:#b42318;font-weight:700}
.mn{grid-column:1/-1;font-size:12px;color:#8a5a00}
.vr{border-top:1px solid #e6ece9;padding-top:12px;margin-top:12px}
.vr:first-of-type{border-top:0;padding-top:0;margin-top:0}
.vr.off{opacity:.65}
.vh{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:6px}
.vh img{width:40px;height:40px;object-fit:contain;border-radius:6px;background:#f2f2f2}
details.vmore{margin-top:8px;background:#f7faf8;border-radius:10px;padding:0 10px}
details.vmore summary{min-height:42px;display:flex;align-items:center}
details.vmore[open]{padding-bottom:10px}
details summary{cursor:pointer;font-weight:600;color:#1f6b4f;min-height:36px;display:flex;align-items:center}
.addv .fg{grid-template-columns:repeat(auto-fit,minmax(140px,1fr))}
.addv{margin-top:14px;background:#f2f7f4;border-radius:10px;padding:10px}
.catl{max-height:50vh;overflow:auto;border:1px solid #e1e8e4;border-radius:10px;padding:4px 8px;margin-top:6px}
.catl label{display:flex;align-items:center;gap:8px;min-height:40px;font-size:15px}
.simp .catl label{align-items:flex-start;padding:6px 0}
.simp .catl small{font-size:12px}
.catl input{width:20px;height:20px;flex:none}
.catb{display:flex;gap:8px;margin-top:8px}
.catb .btn{flex:1}
table.inf{width:100%;border-collapse:collapse;font-size:14px}
table.inf td{border-bottom:1px solid #eef2f0;padding:6px 4px;vertical-align:top}
table.inf td:first-child{color:#6b7a72;width:38%}
.txt{font-size:14px;overflow-x:auto}
.txt table{border-collapse:collapse;font-size:13px}
.txt td,.txt th{border:1px solid #ddd;padding:4px 6px}
.txt img{max-width:100%;height:auto}
.hr{border-bottom:1px solid #eef2f0;padding:8px 0;font-size:14px}
.hr:last-child{border-bottom:0}
.nx{white-space:pre-wrap;margin:2px 0}
.nbt{min-height:36px;padding:6px 12px;font-size:13px;margin-top:4px}
.ndone{opacity:.6}
.nopen{color:#b42318}
#note-x{margin-top:8px}
.hm{font-size:12px;color:#6b7a72}
.hr a{font-weight:600}
.help h3{margin-top:14px}
.help p,.help li{font-size:14.5px}
.help ul{padding-right:18px;margin:4px 0}
.ld{padding:30px;text-align:center;color:#6b7a72}
.foot{height:90px}
.fx{position:fixed;bottom:0;left:0;right:0;background:#fff;box-shadow:0 -2px 8px rgba(0,0,0,.1);padding:8px 12px calc(8px + env(safe-area-inset-bottom));display:none;gap:8px;z-index:6}
.on-det .fx{display:flex}
.fx .btn{flex:1;padding:12px}
.toast{position:fixed;left:50%;bottom:calc(80px + env(safe-area-inset-bottom));transform:translateX(-50%) translateY(20px);background:#1d2b25;color:#fff;border-radius:10px;padding:10px 16px;font-size:14px;opacity:0;pointer-events:none;transition:all .2s;z-index:20;max-width:calc(100% - 32px);text-align:center}
.toast.on{opacity:1;transform:translateX(-50%) translateY(0)}
.toast.bad{background:#b42318}
.modal{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;align-items:center;justify-content:center;padding:20px;z-index:30}
.modal.on{display:flex}
.rol{display:flex;gap:10px;align-items:center;justify-content:space-between;border-top:1px solid #eef2ef;padding:8px 0}.rol>div{flex:1;min-width:0}.rol label{width:84px;flex:none}.sbtn{display:flex;flex-direction:column;gap:6px;flex:none}.bch button{border:0;background:none;color:#b42318;font-size:13px;padding:0 2px;cursor:pointer}.scbox .srow input{width:100%}.rol label span{display:block;font-size:12px;color:#667}.rol input{width:100%;border:1px solid #cfd8d3;border-radius:8px;padding:8px;font-size:16px;text-align:center}.scbox .fg input,.scbox .fg textarea{width:100%}
.billtop .srow input,.scbox .srow input{flex:1;min-width:0;border:1px solid #cfd8d3;border-radius:10px;padding:10px;font-size:16px;background:#fff}.billtop h3{margin:0 0 6px}.blf{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:6px;margin-top:6px}.blf select{width:100%;min-width:0;max-width:100%;border:1px solid #cfd8d3;border-radius:10px;padding:10px 6px;font-size:15px;background:#fff}.blp{display:flex;align-items:center;gap:8px;white-space:normal;text-align:start;max-width:100%}.blp span{flex:1;min-width:0}.billtop{overflow:hidden}.blp img{width:40px;height:40px;object-fit:contain;background:#fff;border-radius:6px;flex:none}.blok{outline:2px solid #1f6b4f}.bhd{display:flex;justify-content:space-between;align-items:center;gap:8px}.bhd h3{margin:0}.bhd .btn{flex:none;padding:8px 10px}.bcust input,.bcust textarea{display:block;width:100%;box-sizing:border-box;border:1px solid #cfd8d3;border-radius:8px;padding:9px;font-size:16px;margin-top:8px;font-family:inherit}.bcrow{text-align:start;white-space:normal;margin-top:6px}.bcrow small{display:block;color:#667;font-weight:400}.bseg{display:grid;grid-template-columns:1fr 1fr;gap:4px;margin-bottom:10px;background:#eef2f0;padding:4px;border-radius:10px}.bseg button{border:0;background:transparent;padding:9px;border-radius:8px;font-weight:600;color:#445}.bseg button.on{background:#1f6b4f;color:#fff}.stg{display:grid;grid-template-columns:repeat(4,1fr);gap:4px;margin:8px 0 4px}.stg button{border:1px solid #cfd8d3;background:#fff;border-radius:8px;padding:8px 2px;font-size:12px;font-weight:600;line-height:1.3;color:#445}.stg button.on{background:#1f6b4f;color:#fff;border-color:#1f6b4f}.stg small{display:block;font-weight:400;font-size:10px;opacity:.85}.bclink{margin-top:8px;padding:8px 10px;border-radius:8px;background:#e7f4ec;color:#1f6b4f;font-size:14px;font-weight:600}.bcship{display:flex;align-items:center;gap:8px;margin-top:10px;font-weight:600}.bcship input{width:22px;height:22px;margin:0}.bact{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px}.bact .btn{text-align:center;text-decoration:none}.bsst{width:100%;margin-top:8px;border:1px solid #cfd8d3;border-radius:10px;padding:10px;font-size:15px;background:#fff}.brow{cursor:pointer}.bdet{max-height:85vh;overflow:auto;text-align:right}.blines{margin:8px 0;font-size:14px;line-height:1.6;border-top:1px solid #e3e8e5;border-bottom:1px solid #e3e8e5;padding:6px 0}.bsts{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 4px}.bsts .btn{padding:7px 10px;font-size:14px}.blclose{background:#fdecea;color:#b42318;font-weight:700;margin:6px 0}.bldr{display:flex;gap:8px;align-items:center;margin-top:8px}.bldr input{flex:1;min-width:0;border:1px solid #cfd8d3;border-radius:8px;padding:8px;font-size:16px;text-align:center}.bldt{display:flex;gap:4px}.bldt button{width:44px;height:40px;border:1px solid #cfd8d3;border-radius:8px;background:#fff;font-size:17px;font-weight:700}.bldt button.on{background:#1f6b4f;color:#fff;border-color:#1f6b4f}.bldr .x{border:0;background:#f3e3e3;color:#b42318;border-radius:8px;width:36px;height:40px;flex:none}.billsum{display:flex;justify-content:space-between;align-items:baseline;font-size:18px}.billsum b{font-size:30px;color:#1f6b4f}.bl{padding:10px 12px}.bln{display:flex;justify-content:space-between;gap:8px;align-items:flex-start}.bln .x{border:0;background:#f3e3e3;color:#b42318;border-radius:8px;width:32px;height:32px;flex:none;font-size:16px}.blr{display:grid;grid-template-columns:1fr 1.2fr auto;gap:8px;align-items:end;margin-top:8px}.blr label span{display:block;font-size:12px;color:#667}.blr input{width:100%;border:1px solid #cfd8d3;border-radius:8px;padding:8px;font-size:16px;text-align:center}.qbox{display:flex;gap:4px}.qbox button{width:38px;border:0;border-radius:8px;background:#e7efe9;font-size:20px;font-weight:700}.qbox input{min-width:0}.blt{font-weight:700;font-size:17px;padding-bottom:8px;white-space:nowrap}
.scbox{max-height:85vh;overflow:auto}.scbox .scr{margin-top:6px;text-align:start;font-size:15px}.scanhit{outline:3px solid #f0b400;border-radius:10px}.scon{display:flex;gap:10px;align-items:center;background:#f4f8f6;border-radius:10px;padding:8px;margin:6px 0}.scon img{width:56px;height:56px;object-fit:contain;background:#fff;border-radius:8px}.scadd{color:#9a6400;font-weight:600}.sqh{margin:14px 4px 8px;color:#1f6b4f}.card.sq .cb{flex:1;min-width:0}.card.sq .tg{display:inline-block;white-space:nowrap;margin:2px 0}.sqn{display:inline-block;min-width:20px;padding:0 6px;border-radius:10px;background:#e53935;color:#fff;font-size:12px;line-height:20px}.card.sq{display:flex;gap:10px;align-items:flex-start;cursor:default}.card.sq>img,.card.sq>.ni{width:64px;height:64px;object-fit:contain;flex:none;background:#fff;border-radius:8px}.card.sq .cb{flex:1;min-width:0}.sqb{display:flex;gap:6px;margin-top:8px;flex-wrap:wrap}
.mbox{background:#fff;border-radius:14px;padding:18px;width:100%;max-width:380px}
.mbox p{margin:0 0 14px;font-size:16px}
.mbtn{display:flex;gap:8px}
.mbtn .btn{flex:1}
@media(min-width:700px){.gi img{height:260px}.card img,.card .ni{width:80px;height:80px}}
</style>
</head>
<body>
<div class="bar" id="bar">
	<h1><span><span data-t="ניהול מוצרים">ניהול מוצרים</span> <small id="ttl"></small></span><span class="hb"><button class="btn" id="bt-bill" type="button" data-t="🧾 חשבון / הזמנה">🧾 חשבון / הזמנה</button><button class="btn" id="bt-help" type="button" data-t="☰ תפריט">☰ תפריט</button><button class="btn" id="bt-f" type="button" data-t="סינון">סינון</button><button class="btn" id="bt-back" type="button" style="display:none" data-t="→ חזרה">→ חזרה</button></span></h1>
	<div class="tabs" id="tabs"><button type="button" data-v="list" class="on" data-t="מוצרים">מוצרים</button><button type="button" data-v="brands" data-t="מותגים">מותגים</button><button type="button" data-v="cats" data-t="קטגוריות">קטגוריות</button><button type="button" data-v="scans" data-t="סריקות">סריקות</button><button type="button" data-v="sup" data-t="ספקים">ספקים</button><button type="button" data-v="hist" data-t="היסטוריה">היסטוריה</button></div>
	<div class="srow" id="srow"><input id="s" type="search" placeholder="חיפוש לפי שם, מק״ט או ברקוד..." data-tp="חיפוש לפי שם, מק״ט או ברקוד..." enterkeyhint="search"><button class="btn" id="bt-s" type="button" data-t="חפש">חפש</button><button class="btn pri" id="bt-scan" type="button" data-t="📷 סריקה">📷 סריקה</button><input type="file" id="scanf" accept="image/*" capture="environment" hidden></div>
	<label class="sw"><input type="checkbox" id="f-all"><span data-t="הצג גם מוצרים שבמחסן (לא מוצגים באתר)">הצג גם מוצרים שבמחסן (לא מוצגים באתר)</span></label>
	<div class="flt" id="flt">
		<select id="f-brand"></select>
		<select id="f-cat"></select>
		<select id="f-st" class="stw"><option value="" data-t="חנות + מחסן">חנות + מחסן</option><option value="publish" data-t="רק בחנות">רק בחנות</option><option value="draft" data-t="רק במחסן">רק במחסן</option></select>
		<select id="f-stk"><option value="" data-t="מלאי: הכל">מלאי: הכל</option><option value="out" data-t="אזל מהמלאי">אזל מהמלאי</option><option value="low" data-t="מלאי נמוך">מלאי נמוך</option><option value="counted" data-t="עם כמות במלאי">עם כמות במלאי</option><option value="uncounted" data-t="בלי ספירת מלאי">בלי ספירת מלאי</option></select>
		<select id="f-man"><option value="" data-t="עדכון מחיר: הכל">עדכון מחיר: הכל</option><option value="done" data-t="רק מה שעודכן לו מחיר">רק מה שעודכן לו מחיר</option><option value="todo" data-t="רק מה שעוד לא עודכן">רק מה שעוד לא עודכן</option></select>
		<label class="ck"><input type="checkbox" id="f-miss"> <span data-t="רק מוצרים בלי מחיר מכירה">רק מוצרים בלי מחיר מכירה</span></label>
	</div>
</div>
<datalist id="ga"><?php foreach ( $ga as $l ) { echo '<option value="' . esc_attr( $l ) . '">'; } ?></datalist>
<div class="wrap">
	<div class="lst"><div class="cnt" id="cnt"></div><div id="list"></div><button class="btn more" id="more" type="button" style="display:none" data-t="טען עוד">טען עוד</button></div>
	<div class="vw" id="vw" style="display:none"></div>
	<div class="det" id="det"></div>
	<div class="foot"></div>
</div>
<div class="fx"><button class="btn" id="bt-prev" type="button" data-t="→ הקודם">→ הקודם</button><button class="btn pri" id="bt-next" type="button" data-t="הבא ←">הבא ←</button></div>
<div class="toast" id="toast"></div>
<div class="modal" id="modal"></div>
<script>
(function(){
var C=<?php echo wp_json_encode( $cfg ); ?>;
var L='he';try{L=localStorage.getItem('pp_lang')||'he'}catch(e){}
var AR={"רווח: —": "الربح: —", "רווח: <b class=\"": "الربح: <b class=\"", "מחיר קנייה הוזן ידנית: ": "سعر الشراء أُدخل يدويًا: ", "מחיר מכירה הוזן ידנית: ": "سعر البيع أُدخل يدويًا: ", "שגיאה ": "خطأ ", "</p><div class=\"mbtn\"><button type=\"button\" class=\"btn\" data-a=\"0\">ביטול</button><button type=\"button\" class=\"btn ": "</p><div class=\"mbtn\"><button type=\"button\" class=\"btn\" data-a=\"0\">إلغاء</button><button type=\"button\" class=\"btn ", "אישור": "تأكيد", "<option value=\"\">כל המותגים</option>": "<option value=\"\">كل الماركات</option>", "<option value=\"\">כל הקטגוריות</option>": "<option value=\"\">كل الفئات</option>", "<span class=\"tg no\">נמחק</span>": "<span class=\"tg no\">محذوف</span>", "<span class=\"tg dr\">במחסן</span>": "<span class=\"tg dr\">في المخزن</span>", "<span class=\"tg\">מכירה ": "<span class=\"tg\">بيع ", "<span class=\"tg no\">אין מחיר מכירה</span>": "<span class=\"tg no\">لا يوجد سعر بيع</span>", "<span class=\"tg\">קנייה ": "<span class=\"tg\">شراء ", "<span class=\"tg no\">אין מחיר קנייה</span>": "<span class=\"tg no\">لا يوجد سعر شراء</span>", " גדלים</span>": " أحجام</span>", " בלי מחיר מכירה</span>": " بدون سعر بيع</span>", " בלי מחיר קנייה</span>": " بدون سعر شراء</span>", "<span class=\"tg\">כל המחירים מולאו</span>": "<span class=\"tg\">كل الأسعار مُدخلة</span>", "\">החזר לחנות</button>": "\">أرجع إلى المتجر</button>", "טוען...": "جارٍ التحميل...", " מוצרים": " منتجات", " בחנות": " في المتجر", " · מוצגים ": " · معروض ", "<div class=\"ld\">לא נמצאו מוצרים</div>": "<div class=\"ld\">لم يتم العثور على منتجات</div>", "טען עוד": "تحميل المزيد", "שגיאה: ": "خطأ: ", " · נסה שוב": " · حاول مرة أخرى", "<div class=\"ld\">טוען...</div>": "<div class=\"ld\">جارٍ التحميل...</div>", "להחזיר לחנות את \"": "إرجاع \"", "\"? הוא יוצג באתר ללקוחות.": "\" إلى المتجر؟ سيظهر في الموقع للزبائن.", "החזר לחנות": "أرجع إلى المتجر", "הוחזר לחנות ✓": "أُعيد إلى المتجر ✓", "חיפוש מותג...": "ابحث عن ماركة...", "חיפוש קטגוריה...": "ابحث عن فئة...", "חיפוש לפי שם, מק״ט או ברקוד...": "ابحث بالاسم أو رقم الصنف أو الباركود...", " מותגים": " ماركات", " עם מוצרים בחנות · להצגת כל המותגים הדלק את המתג למעלה": " لها منتجات في المتجر · لعرض كل الماركات شغّل المفتاح في الأعلى", "<div class=\"ld\">לא נמצא</div>": "<div class=\"ld\">لم يتم العثور</div>", "\">→ חזרה</button><button type=\"button\" class=\"btn pri\" data-c=\"": "\">→ رجوع</button><button type=\"button\" class=\"btn pri\" data-c=\"", "\">כל המוצרים ב": "\">كل المنتجات في ", "<div class=\"box\"><h3>כל השינויים במוצרים (האחרונים למעלה)</h3>": "<div class=\"box\"><h3>كل التغييرات في المنتجات (الأحدث في الأعلى)</h3>", "מוצר ": "منتج ", "<div class=\"mut\">אין עדיין שינויים</div>": "<div class=\"mut\">لا توجد تغييرات بعد</div>", "<div class=\"box\"><h3>משתמש</h3><div>מחובר כ: <b>": "<div class=\"box\"><h3>المستخدم</h3><div>متصل باسم: <b>", "</div><button type=\"button\" class=\"btn full\" id=\"bt-out\">החלפת משתמש / התנתקות</button></div>": "</div><button type=\"button\" class=\"btn full\" id=\"bt-out\">تبديل المستخدم / تسجيل الخروج</button></div>", "<div class=\"box\"><h3>עדכוני אפליקציה</h3>": "<div class=\"box\"><h3>تحديثات التطبيق</h3>", "<div>גרסה מותקנת: <b>": "<div>الإصدار المثبّت: <b>", "</b></div><button type=\"button\" class=\"btn pri full\" id=\"bt-upd\">בדיקת עדכונים</button><div class=\"mut\">האפליקציה בודקת עדכון גם בכל פתיחה, ושואלת לפני התקנה.</div>": "</b></div><button type=\"button\" class=\"btn pri full\" id=\"bt-upd\">التحقق من التحديثات</button><div class=\"mut\">التطبيق يتحقق من التحديثات أيضًا عند كل فتح، ويسأل قبل التثبيت.</div>", "<div class=\"mut\">בדיקת עדכונים זמינה באפליקציה לאנדרואיד.</div>": "<div class=\"mut\">التحقق من التحديثات متاح في تطبيق أندرويد.</div>", "<div class=\"box\" id=\"nall\"><h3>הערות לעדכון שפתוחות</h3><div class=\"nl\"><div class=\"mut\">טוען...</div></div></div>": "<div class=\"box\" id=\"nall\"><h3>ملاحظات للتحديث مفتوحة</h3><div class=\"nl\"><div class=\"mut\">جارٍ التحميل...</div></div></div>", "<div class=\"box help\"><h3 style=\"margin-top:0\">עזרה</h3>": "<div class=\"box help\"><h3 style=\"margin-top:0\">مساعدة</h3>", "<h3>מה יש באפליקציה</h3><ul><li><b>מוצרים</b> – כל המוצרים, עם חיפוש וסינון.</li><li><b>מותגים / קטגוריות</b> – כניסה לפי מותג או לפי קטגוריה.</li><li><b>היסטוריה</b> – כל שינוי שנעשה: מה, מתי ומי. לחיצה על שם מוצר פותחת אותו.</li></ul>": "<h3>ماذا يوجد في التطبيق</h3><ul><li><b>المنتجات</b> – كل المنتجات، مع بحث وتصفية.</li><li><b>الماركات / الفئات</b> – الدخول حسب الماركة أو حسب الفئة.</li><li><b>السجل</b> – كل تغيير تم: ماذا، متى ومن. الضغط على اسم المنتج يفتحه.</li></ul><p>أسماء المنتجات تبقى بالعبرية لأنها للزبائن في إسرائيل.</p>", "<h3>חנות ומחסן</h3><p><b>בחנות</b> = המוצר מוצג באתר ללקוחות. <b>במחסן</b> = המוצר שמור אבל לא מוצג באתר.</p><p>כברירת מחדל רואים רק מוצרים ומותגים שבחנות. כדי לראות גם את מה שבמחסן – הדלק את המתג <b>\"הצג גם מוצרים שבמחסן\"</b>. ליד כל מוצר שבמחסן יש כפתור <b>\"החזר לחנות\"</b>.</p><p>בתוך מוצר, המתג למעלה מעביר בין <b>בחנות</b> ל<b>במחסן</b>.</p>": "<h3>المتجر والمخزن</h3><p><b>في المتجر</b> = المنتج معروض في الموقع للزبائن. <b>في المخزن</b> = المنتج محفوظ لكنه غير معروض في الموقع.</p><p>بشكل افتراضي تظهر فقط المنتجات والماركات الموجودة في المتجر. لرؤية ما في المخزن أيضًا – شغّل المفتاح <b>\"اعرض أيضًا المنتجات في المخزن\"</b>. بجانب كل منتج في المخزن يوجد زر <b>\"أرجع إلى المتجر\"</b>.</p><p>داخل المنتج، المفتاح في الأعلى ينقل بين <b>في المتجر</b> و<b>في المخزن</b>.</p>", "<h3>מחירים</h3><p>מזינים <b>מחיר קנייה</b> ו<b>מחיר מכירה באתר</b> לכל מוצר, ובמוצר עם גדלים – לכל גודל. הרווח מחושב מיד. כל מחיר נשמר באתר ברגע שיוצאים מהשדה, ונרשם כ\"הוזן ידנית\" עם השם והשעה.</p>": "<h3>الأسعار</h3><p>تُدخل <b>سعر الشراء</b> و<b>سعر البيع في الموقع</b> لكل منتج، وفي المنتج ذي الأحجام – لكل حجم. الربح يُحسب فورًا. كل سعر يُحفظ في الموقع لحظة الخروج من الحقل، ويُسجَّل كـ\"أُدخل يدويًا\" مع الاسم والوقت.</p>", "<h3>עריכת מוצר</h3><ul><li><b>תמונות</b> – \"הוספת תמונה\" מהטלפון או מהמצלמה, \"קבע כראשית\", \"הסר\".</li><li><b>שם, מותג, קטגוריות, מק״ט, ברקוד, משקל, מלאי</b>.</li><li><b>גדלים / סוגים</b> (משקל, מידה, צבע) – \"עריכת הגודל\" בכל גודל: שינוי השם (למשל 2 ק״ג), מק״ט, משקל, מלאי, תמונה, השבתה או מחיקה. למטה – \"הוספת גודל / סוג\". אחרי הוספה מזינים לו מחיר.</li><li><b>מאפיינים</b> – טעם, צבע, גיל וכו׳. כמה ערכים מפרידים בפסיק.</li><li><b>תיאור קצר ותיאור מלא</b>.</li><li><b>מחיקת מוצר</b> – מעבירה לפח. אפשר לשחזר מתוך המוצר. כדי רק להסתיר – מעבירים למחסן.</li></ul>": "<h3>تعديل المنتج</h3><ul><li><b>الصور</b> – \"إضافة صورة\" من الهاتف، \"اجعلها رئيسية\"، \"إزالة\".</li><li><b>الاسم، الماركة، الفئات، رقم الصنف، الباركود، الوزن، المخزون</b>.</li><li><b>الأحجام / الأنواع</b> (وزن، مقاس، لون) – \"تعديل الحجم\" في كل حجم: تغيير الاسم (مثلًا 2 كغ)، رقم الصنف، الوزن، المخزون، الصورة، التعطيل أو الحذف. في الأسفل – \"إضافة حجم / نوع\". بعد الإضافة أدخل له سعرًا.</li><li><b>الخصائص</b> – نكهة، لون، عمر وغيرها. عدة قيم تُفصل بفاصلة.</li><li><b>وصف قصير ووصف كامل</b>.</li><li><b>حذف المنتج</b> – ينقله إلى سلة المحذوفات. يمكن استعادته من داخل المنتج. لإخفائه فقط – انقله إلى المخزن.</li></ul>", "<h3>הערות לעדכון</h3><p>בכל מוצר יש תיבת <b>\"הערות לעדכון\"</b>. כותבים שם כל דבר שצריך לתקן או להוסיף – במלל חופשי, אפשר גם בערבית – ולוחצים \"שליחת הערה\". ההערות מגיעות אלינו, וכל ההערות הפתוחות מופיעות כאן בתפריט. כשהטיפול הסתיים מסמנים \"טופל ✓\".</p>": "<h3>ملاحظات للتحديث</h3><p>في كل منتج يوجد مربع <b>\"ملاحظات للتحديث\"</b>. اكتب هناك أي شيء يجب تصحيحه أو إضافته – بنص حر، بالعربية أو بالعبرية – واضغط \"إرسال ملاحظة\". الملاحظات تصلنا، وكل الملاحظات المفتوحة تظهر هنا في القائمة. عند الانتهاء من المعالجة اضغط \"تمت المعالجة ✓\".</p>", "<h3>שמירה</h3><p>כל שינוי נשמר מיד כשיוצאים מהשדה – מופיע \"נשמר ✓\". אין כפתור שמירה ואין מה לאבד. אם מופיעה הודעה אדומה – השינוי לא נשמר, ונסה שוב.</p>": "<h3>الحفظ</h3><p>كل تغيير يُحفظ فورًا عند الخروج من الحقل – تظهر \"تم الحفظ ✓\". لا يوجد زر حفظ ولا شيء يضيع. إذا ظهرت رسالة حمراء – التغيير لم يُحفظ، حاول مرة أخرى.</p>", "<h3>עדכוני אפליקציה</h3><p>כשיש גרסה חדשה האפליקציה שואלת אם להתקין. לפני ההתקנה כל מה שהוזן כבר שמור באתר, כך ששום דבר לא נמחק.</p>": "<h3>تحديثات التطبيق</h3><p>عند وجود إصدار جديد يسأل التطبيق إن كنت تريد التثبيت. قبل التثبيت كل ما أُدخل محفوظ في الموقع، لذلك لا يُحذف أي شيء.</p>", "<div class=\"mut\">אין הערות פתוחות</div>": "<div class=\"mut\">لا توجد ملاحظات مفتوحة</div>", "להתנתק? אחרי ההתנתקות יופיע מסך כניסה, ושם אפשר להיכנס עם משתמש אחר.": "تسجيل الخروج؟ بعد الخروج ستظهر شاشة الدخول، ويمكن الدخول هناك بمستخدم آخر.", "התנתק": "خروج", "בודק עדכונים...": "جارٍ التحقق من التحديثات...", "לא ניתן לבדוק עדכונים": "لا يمكن التحقق من التحديثات", " מתוך ": " من ", ">במלאי</option><option value=\"outofstock\"": ">متوفر</option><option value=\"outofstock\"", ">אזל מהמלאי</option></select>": ">نفد من المخزون</option></select>", "<option value=\"0\">ללא מותג</option>": "<option value=\"0\">بدون ماركة</option>", "<label class=\"f\"><span>מחיר קנייה ₪</span><input data-f=\"cost\" inputmode=\"decimal\" value=\"": "<label class=\"f\"><span>سعر الشراء ₪</span><input data-f=\"cost\" inputmode=\"decimal\" value=\"", "<label class=\"f\"><span>מחיר מכירה באתר ₪</span><input data-f=\"price\" inputmode=\"decimal\" value=\"": "<label class=\"f\"><span>سعر البيع في الموقع ₪</span><input data-f=\"price\" inputmode=\"decimal\" value=\"", "במבצע: ": "في التخفيض: ", "<div class=\"box warn\"><b>המוצר נמחק (נמצא בפח) ולא מוצג באתר.</b>": "<div class=\"box warn\"><b>المنتج محذوف (في سلة المحذوفات) وغير معروض في الموقع.</b>", "<button type=\"button\" class=\"btn full\" data-do=\"restore\">שחזור המוצר (למחסן)</button>": "<button type=\"button\" class=\"btn full\" data-do=\"restore\">استعادة المنتج (إلى المخزن)</button>", "בחנות – מוצג באתר": "في المتجر – معروض في الموقع", "במחסן – לא מוצג באתר": "في المخزن – غير معروض في الموقع", "\" target=\"_blank\" class=\"btn\">פתח באתר ↗</a></div>": "\" target=\"_blank\" class=\"btn\">افتح في الموقع ↗</a></div>", "<div class=\"box\"><h3>תמונות</h3><div class=\"gal\">": "<div class=\"box\"><h3>الصور</h3><div class=\"gal\">", "<span class=\"mainb\">תמונה ראשית</span>": "<span class=\"mainb\">الصورة الرئيسية</span>", "\">קבע כראשית</button>": "\">اجعلها رئيسية</button>", "\">הסר</button></div>": "\">إزالة</button></div>", "<div class=\"mut\">אין תמונה</div>": "<div class=\"mut\">لا توجد صورة</div>", "<label class=\"btn up\">+ הוספת תמונה<input type=\"file\" accept=\"image/*\" id=\"up\" multiple hidden></label>": "<label class=\"btn up\">+ إضافة صورة<input type=\"file\" accept=\"image/*\" id=\"up\" multiple hidden></label>", "<div class=\"box\"><h3>שם המוצר</h3>": "<div class=\"box\"><h3>اسم المنتج (بالعبرية)</h3>", "גדלים / סוגים ומחירים": "الأحجام / الأنواع والأسعار", "מחירים": "الأسعار", "<div class=\"mut\">אין עדיין גדלים</div>": "<div class=\"mut\">لا توجد أحجام بعد</div>", "<span class=\"tg dr\">מושבת</span>": "<span class=\"tg dr\">معطّل</span>", "<span class=\"tg no\">אזל</span>": "<span class=\"tg no\">نفد</span>", "\"><summary>עריכת הגודל / הסוג</summary><div class=\"fg\">": "\"><summary>تعديل الحجم / النوع</summary><div class=\"fg\">", "מק\"ט": "رقم الصنف", "משקל (ק\"ג)": "الوزن (كغ)", "מלאי": "المخزون", "תמונה לגודל הזה": "صورة لهذا الحجم", "\" data-vf=\"image\"><option value=\"0\">תמונת המוצר</option>": "\" data-vf=\"image\"><option value=\"0\">صورة المنتج</option>", ">תמונה ": ">صورة ", "><span>פעיל – אפשר לבחור אותו באתר</span></label><button type=\"button\" class=\"btn red full\" data-vdel=\"": "><span>فعّال – يمكن اختياره في الموقع</span></label><button type=\"button\" class=\"btn red full\" data-vdel=\"", "\">מחיקת הגודל / הסוג</button></details>": "\">حذف الحجم / النوع</button></details>", "<div class=\"addv\"><b>הוספת גודל / סוג</b><div class=\"fg\">": "<div class=\"addv\"><b>إضافة حجم / نوع</b><div class=\"fg\">", "למשל: ": "مثلًا: ", "</div><button type=\"button\" class=\"btn pri full\" data-do=\"var-add\">+ הוסף גודל / סוג</button></div>": "</div><button type=\"button\" class=\"btn pri full\" data-do=\"var-add\">+ أضف حجمًا / نوعًا</button></div>", "<div class=\"box\"><h3>מותג וקטגוריות</h3>": "<div class=\"box\"><h3>الماركة والفئات</h3>", "מותג": "الماركة", "ללא מותג": "بدون ماركة", "<div class=\"f\"><span>קטגוריות</span><div class=\"chips\">": "<div class=\"f\"><span>الفئات</span><div class=\"chips\">", "<span class=\"mut\">ללא</span>": "<span class=\"mut\">بدون</span>", "<button type=\"button\" class=\"btn\" data-do=\"cats\">שינוי קטגוריות</button><div id=\"catp\"></div>": "<button type=\"button\" class=\"btn\" data-do=\"cats\">تغيير الفئات</button><div id=\"catp\"></div>", "<div class=\"box\"><h3>פרטים</h3>": "<div class=\"box\"><h3>تفاصيل</h3>", "ברקוד": "الباركود", "מזהה באתר": "رقم المنتج في الموقع", "עודכן לאחרונה": "آخر تحديث", "<div class=\"box\"><h3>מאפיינים (טעם, צבע, גיל ועוד)</h3>": "<div class=\"box\"><h3>الخصائص (نكهة، لون، عمر وغيرها)</h3>", "\" aria-label=\"הסר\">✕</button></div>": "\" aria-label=\"إزالة\">✕</button></div>", " – נערכים בגדלים למעלה.</div>": " – تُعدَّل في الأحجام في الأعلى.</div>", "<div class=\"mut\">אין מאפיינים</div>": "<div class=\"mut\">لا توجد خصائص</div>", "<div class=\"addv\"><b>הוספת מאפיין</b><div class=\"fg\">": "<div class=\"addv\"><b>إضافة خاصية</b><div class=\"fg\">", "שם המאפיין": "اسم الخاصية", "<input id=\"na-n\" list=\"ga\" placeholder=\"למשל: צבע\">": "<input id=\"na-n\" list=\"ga\" placeholder=\"مثلًا: צבע (لون)\">", "ערך": "القيمة", "<input id=\"na-v\" placeholder=\"למשל: אדום, כחול\">": "<input id=\"na-v\" placeholder=\"مثلًا: אדום, כחול\">", "</div><button type=\"button\" class=\"btn full\" data-do=\"attr-add\">+ הוסף מאפיין</button></div>": "</div><button type=\"button\" class=\"btn full\" data-do=\"attr-add\">+ أضف خاصية</button></div>", "<div class=\"box\"><h3>תיאור קצר</h3>": "<div class=\"box\"><h3>وصف قصير</h3>", "<div class=\"box\"><details data-k=\"desc\"><summary>תיאור מלא</summary>": "<div class=\"box\"><details data-k=\"desc\"><summary>الوصف الكامل</summary>", "<div class=\"mut\">עריכה מתקדמת (קוד HTML). מתחת – איך שזה נראה באתר.</div><textarea data-pf=\"desc\" rows=\"14\" class=\"code\">": "<div class=\"mut\">تعديل متقدم (كود HTML). في الأسفل – كيف يظهر في الموقع.</div><textarea data-pf=\"desc\" rows=\"14\" class=\"code\">", "<div class=\"box\" id=\"nbox\"><h3>הערות לעדכון</h3><div class=\"mut\" style=\"margin-top:0\">כאן כותבים כל מה שצריך לעדכן או להוסיף למוצר, במלל חופשי (אפשר גם בערבית). ההערה מגיעה אלינו לטיפול.<br><span dir=\"rtl\" lang=\"ar\"><b>يمكنك الكتابة بالعربية</b> – اكتب هنا أي ملاحظة أو تحديث للمنتج.</span></div><textarea id=\"note-x\" rows=\"3\" dir=\"auto\" placeholder=\"למשל: יש גם גודל 15 ק״ג / التعبئة الجديدة 2 كغ\"></textarea><button type=\"button\" class=\"btn pri full\" data-do=\"note\">שליחת הערה</button><div class=\"nl\"></div></div>": "<div class=\"box\" id=\"nbox\"><h3>ملاحظات للتحديث</h3><div class=\"mut\" style=\"margin-top:0\"><b>يمكنك الكتابة بالعربية</b> – اكتب هنا أي شيء يجب تحديثه أو إضافته للمنتج، بنص حر. الملاحظة تصلنا للمعالجة.</div><textarea id=\"note-x\" rows=\"3\" dir=\"auto\" placeholder=\"مثلًا: يوجد أيضًا حجم 15 كغ\"></textarea><button type=\"button\" class=\"btn pri full\" data-do=\"note\">إرسال ملاحظة</button><div class=\"nl\"></div></div>", "<div class=\"box\"><details id=\"phist\" data-k=\"hist\"><summary>היסטוריית שינויים במוצר</summary><div class=\"hl\"><div class=\"mut\">טוען...</div></div></details></div>": "<div class=\"box\"><details id=\"phist\" data-k=\"hist\"><summary>سجل التغييرات في المنتج</summary><div class=\"hl\"><div class=\"mut\">جارٍ التحميل...</div></div></details></div>", "<div class=\"box\"><button type=\"button\" class=\"btn red full\" data-do=\"trash\">מחיקת המוצר</button><div class=\"mut\">המוצר יעבור לפח, ואפשר לשחזר אותו. כדי רק להסתיר אותו מהאתר – העבר אותו למחסן במתג למעלה.</div></div>": "<div class=\"box\"><button type=\"button\" class=\"btn red full\" data-do=\"trash\">حذف المنتج</button><div class=\"mut\">سينتقل المنتج إلى سلة المحذوفات، ويمكن استعادته. لإخفائه فقط من الموقع – انقله إلى المخزن بالمفتاح في الأعلى.</div></div>", " · <b>טופל</b>": " · <b>تمت المعالجة</b>", " · <b class=\"nopen\">פתוח</b>": " · <b class=\"nopen\">مفتوحة</b>", "פתח מחדש": "أعد فتحها", "טופל ✓": "تمت المعالجة ✓", "סומן כטופל ✓": "عُلّمت كمعالَجة ✓", "נפתח מחדש": "أُعيد فتحها", "נשמר ✓": "تم الحفظ ✓", "לא נשמר: ": "لم يُحفظ: ", "התמונות נוספו ✓": "تمت إضافة الصور ✓", "מעלה תמונה ": "جارٍ رفع الصورة ", "<input id=\"cps\" type=\"search\" placeholder=\"חיפוש קטגוריה...\" style=\"width:100%;border:1px solid #cfd8d3;border-radius:10px;padding:10px;font-size:16px;margin-top:8px\"><div class=\"catl\">": "<input id=\"cps\" type=\"search\" placeholder=\"ابحث عن فئة...\" style=\"width:100%;border:1px solid #cfd8d3;border-radius:10px;padding:10px;font-size:16px;margin-top:8px\"><div class=\"catl\">", "</div><div class=\"catb\"><button type=\"button\" class=\"btn\" data-do=\"cats-cancel\">ביטול</button><button type=\"button\" class=\"btn pri\" data-do=\"cats-save\">שמירת קטגוריות</button></div>": "</div><div class=\"catb\"><button type=\"button\" class=\"btn\" data-do=\"cats-cancel\">إلغاء</button><button type=\"button\" class=\"btn pri\" data-do=\"cats-save\">حفظ الفئات</button></div>", "שומר...": "جارٍ الحفظ...", "עכשיו (": "الآن (", "לא נשמר": "لم يُحفظ", "להחזיר את המוצר לחנות? הוא יוצג באתר ללקוחות.": "إرجاع المنتج إلى المتجر؟ سيظهر في الموقع للزبائن.", "להעביר את המוצר למחסן? הוא יוסר מהאתר, אבל יישאר שמור עם כל הפרטים והמחירים.": "نقل المنتج إلى المخزن؟ سيُزال من الموقع، لكنه يبقى محفوظًا مع كل التفاصيل والأسعار.", "העבר למחסן": "انقل إلى المخزن", "הועבר למחסן ✓": "نُقل إلى المخزن ✓", "להסיר את התמונה מהמוצר?": "إزالة الصورة من المنتج؟", "הסר": "إزالة", "למחוק את הגודל / הסוג הזה? גם המחירים שלו יימחקו.": "حذف هذا الحجم / النوع؟ ستُحذف أسعاره أيضًا.", "מחק": "حذف", "נמחק ✓": "تم الحذف ✓", "להסיר את המאפיין מהמוצר?": "إزالة الخاصية من المنتج؟", "יש למלא את כל השדות": "يجب تعبئة كل الحقول", "נוסף ✓ – עכשיו הזן לו מחיר": "تمت الإضافة ✓ – الآن أدخل له سعرًا", "יש למלא שם וערך": "يجب تعبئة الاسم والقيمة", "למחוק את המוצר? הוא יוסר מהאתר ויעבור לפח. אפשר לשחזר אותו.": "حذف المنتج؟ سيُزال من الموقع وينتقل إلى سلة المحذوفات. يمكن استعادته.", "מחק מוצר": "احذف المنتج", "המוצר נמחק": "تم حذف المنتج", "המוצר שוחזר למחסן ✓": "تمت استعادة المنتج إلى المخزن ✓", "יש לכתוב הערה": "يجب كتابة ملاحظة", "ההערה נשלחה ✓": "تم إرسال الملاحظة ✓", "<div class=\"mut\">אין עדיין שינויים במוצר הזה</div>": "<div class=\"mut\">لا توجد تغييرات في هذا المنتج بعد</div>", "אין תוצאות לסינון": "لا توجد نتائج", "דגים ואקווריום": "أسماك وأحواض", "זוחלים": "زواحف", "חיות משק": "حيوانات المزرعة", "חמוסים": "نموس", "כללי": "عام", "מכרסמים": "قوارض", "כלבים": "كلاب", "מזון יבש": "طعام جاف", "חתולים": "قطط", "מזון רטוב ושימורים": "طعام رطب ومعلبات", "חטיפים": "وجبات خفيفة ومكافآت", "חטיפים ועצמות לעיסה": "وجبات خفيفة وعظام للمضغ", "ציפורים": "طيور", "מזון רפואי": "طعام علاجي", "צעצועים ומשחקי חשיבה": "ألعاب وألعاب ذكاء", "צעצועים ומתקני גירוד": "ألعاب وأعمدة خدش", "חול ושירותים": "رمل ومراحيض", "קולרים, רצועות ורתמות": "أطواق ومقاود وأحزمة", "מיטות": "أسرّة", "מיטות ובגדים": "أسرّة وملابس", "קערות והאכלה": "أوعية وتغذية", "טיפוח והיגיינה": "عناية ونظافة", "נסיעות וטיולים": "سفر ونزهات", "הדברה": "مكافحة الحشرات", "בריאות ותוספים": "صحة ومكملات", "שלב חיים": "مرحلة العمر", "מידה": "المقاس", "טעם עיקרי": "النكهة الرئيسية", "משקל": "الوزن", "תכולה": "السعة", "צבע": "اللون", "טעם": "النكهة", "גיל": "العمر", "גודל": "الحجم", "ריח": "الرائحة", "סוג": "النوع", "חומר": "المادة", "ניהול מוצרים": "إدارة المنتجات", "מוצרים": "المنتجات", "מותגים": "الماركات", "קטגוריות": "الفئات", "היסטוריה": "السجل", "חפש": "بحث", "☰ תפריט": "☰ القائمة", "סינון": "تصفية", "→ חזרה": "→ رجوع", "הצג גם מוצרים שבמחסן (לא מוצגים באתר)": "اعرض أيضًا المنتجات في المخزن (غير المعروضة في الموقع)", "חנות + מחסן": "المتجر + المخزن", "רק בחנות": "في المتجر فقط", "רק במחסן": "في المخزن فقط", "רק מוצרים בלי מחיר מכירה": "فقط منتجات بدون سعر بيع", "→ הקודם": "→ السابق", "הבא ←": "التالي ←", "שפה": "اللغة / שפה", "החל את המחירים על טעמים / סוגים נוספים": "طبّق الأسعار على نكهات / أنواع أخرى", "יש עוד מוצרים זהים בטעם / ניחוח אחר. להחיל עליהם את אותו מחיר?": "توجد منتجات مطابقة بنكهة / رائحة أخرى. هل تطبّق عليها نفس السعر؟", "החלת המחירים על מוצרים זהים בטעם / ניחוח אחר": "تطبيق الأسعار على منتجات مطابقة بنكهة / رائحة أخرى", "מסומנים כל המוצרים של אותו מותג עם אותו שם ומשקל. אפשר להוריד סימון.": "تم تحديد كل منتجات نفس الماركة بنفس الاسم والوزن. يمكن إلغاء التحديد.", "מכירה": "بيع", "קנייה": "شراء", "במחסן": "في المخزن", "לא עכשיו": "ليس الآن", "החל על המסומנים": "طبّق على المحدد", "לא סומנו מוצרים": "لم يتم تحديد منتجات", "קודם הזן מחיר במוצר הזה": "أدخل سعرًا لهذا المنتج أولًا", "להחיל על": "تطبيق على", "מחיר קנייה": "سعر الشراء", "מחיר מכירה": "سعر البيع", "החל": "طبّق", "חלק מהמחירים לא נשמרו": "بعض الأسعار لم تُحفظ", "המחירים הוחלו על": "تم تطبيق الأسعار على", "גדלים עודכנו": "أحجام حُدّثت", "מחיר עודכן": "تم تحديث السعر", "עדכון מחיר: הכל": "تحديث السعر: الكل", "רק מה שעודכן לו מחיר": "فقط ما تم تحديث سعره", "רק מה שעוד לא עודכן": "فقط ما لم يُحدَّث بعد", "כמות במלאי": "الكمية في المخزون", "לא נספר": "غير محسوب", "במלאי": "في المخزون", "מלאי: הכל": "المخزون: الكل", "אזל מהמלאי": "نفد من المخزون", "מלאי נמוך": "مخزون منخفض", "עם כמות במלאי": "مع كمية في المخزون", "בלי ספירת מלאי": "بدون عدّ المخزون", "אזל": "نفد", "גדלים אזלו": "أحجام نفدت"};
function T(s){return L==='ar'&&AR[s]!=null?AR[s]:s}
document.documentElement.lang=L==='ar'?'ar':'he';
[].forEach.call(document.querySelectorAll('[data-t]'),function(e){e.textContent=T(e.dataset.t)});[].forEach.call(document.querySelectorAll('[data-tp]'),function(e){e.placeholder=T(e.dataset.tp)});
var $=function(s){return document.querySelector(s)};
var gen=0,items=[],page=0,pages=1,total=0,busy=false,cur=-1,view='list',catPar=0,D=null,seq=0,pend=0;
function esc(s){return String(s==null?'':s).split('&').join('&amp;').split('<').join('&lt;').split('>').join('&gt;').split('"').join('&quot;')}
function n(v){return v===''||v==null?null:+v}
function snorm(s){s=String(s||'').toLowerCase().replace(/[\u0591-\u05C7]/g,'').replace(/[ךםןףץ]/g,function(c){return {'ך':'כ','ם':'מ','ן':'נ','ף':'פ','ץ':'צ'}[c]}).replace(/[״"׳'`]/g,'').replace(/[^\p{L}\p{N}.]+/gu,' ');return s.trim()}
function smatch(hay,q){q=snorm(q);if(!q)return true;hay=snorm(hay);return q.split(' ').every(function(t){if(hay.indexOf(t)>=0)return true;if(t.length>=4&&'והבלמשכ'.indexOf(t[0])>=0&&hay.indexOf(t.slice(1))>=0)return true;if(t.length>=5&&/(ימ|ות)$/.test(t)&&hay.indexOf(t.slice(0,-2))>=0)return true;return false})}
function money(v){return v===''||v==null?'':(+v).toFixed(2).replace('.00','')}
function prof(cost,price){cost=n(cost);price=n(price);if(cost==null||price==null)return null;var d=price-cost;return{d:d,p:price?Math.round(d/price*100):null}}
function resTxt(r){if(!r)return T('רווח: —');return T('רווח: <b class="')+(r.d<0?'neg':'')+'">'+r.d.toFixed(2)+' ₪</b>'+(r.p!=null?' · <b class="'+(r.d<0?'neg':'')+'">'+r.p+'%</b>':'')}
function mnTxt(m){var a=[];if(m&&m.cost)a.push(T('מחיר קנייה הוזן ידנית: ')+esc(m.cost));if(m&&m.price)a.push(T('מחיר מכירה הוזן ידנית: ')+esc(m.price));return a.join('<br>')}
function api(u,o){o=o||{};o.headers=Object.assign({'X-WP-Nonce':C.nonce},o.headers||{});o.credentials='same-origin';pend++;return fetch(u,o).then(function(r){return r.json().catch(function(){return{}}).then(function(j){if(!r.ok)throw new Error(j&&j.message?j.message:T('שגיאה ')+r.status);return j})}).then(function(j){pend--;return j},function(e){pend--;throw e})}
function post(op,data,id){data=data||{};data.op=op;data.id=id||D.id;return api(C.edit,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)})}
function toast(t,bad){var e=$('#toast');e.textContent=t;e.className='toast on'+(bad?' bad':'');clearTimeout(e._t);e._t=setTimeout(function(){e.className='toast'+(bad?' bad':'')},bad?4000:1800)}
function ask(msg,okTxt,red){return new Promise(function(res){var m=$('#modal');m.innerHTML='<div class="mbox"><p>'+esc(msg)+T('</p><div class="mbtn"><button type="button" class="btn" data-a="0">ביטול</button><button type="button" class="btn ')+(red?'red':'pri')+'" data-a="1">'+esc(okTxt||T('אישור'))+'</button></div></div>';m.className='modal on';m.onclick=function(e){var b=e.target.closest('[data-a]');if(!b&&e.target!==m)return;m.className='modal';res(!!(b&&b.dataset.a==='1'))}})}
function fmtT(t){var a=String(t||'').split(' ');var d=(a[0]||'').split('-');return d.length===3?d[2]+'.'+d[1]+'.'+d[0]+' '+(a[1]||'').slice(0,5):t}
/* שמירה לפני יציאה / עדכון */
function flush(){var a=document.activeElement;if(a&&a.blur&&(a.tagName==='INPUT'||a.tagName==='TEXTAREA'||a.tagName==='SELECT'))a.blur()}
window.ppFlush=function(){flush();return pend};
document.addEventListener('visibilitychange',function(){if(document.hidden)flush()});
window.addEventListener('pagehide',flush);
window.addEventListener('beforeunload',function(e){flush();if(pend>0){e.preventDefault();e.returnValue=''}});
try{if(localStorage.getItem('pp_all')==='1'){$('#f-all').checked=true;document.body.classList.add('all-on')}}catch(e){}
function allOn(){return $('#f-all').checked}
function cnt(t){return allOn()?t[5]:t[3]}
function catName(id){for(var i=0;i<C.cl.length;i++)if(C.cl[i][0]===id)return T(C.cl[i][1]);return ''}
var kids={};C.cl.forEach(function(c){(kids[c[2]]=kids[c[2]]||[]).push(c)});
function byName(a,b){return a[1].localeCompare(b[1])}
function fillSelects(){var b=$('#f-brand'),c=$('#f-cat'),bv=b.value,cv=c.value;
	b.innerHTML=T('<option value="">כל המותגים</option>')+C.bl.filter(function(x){return cnt(x)>0||String(x[0])===bv}).sort(byName).map(function(x){return '<option value="'+x[0]+'">'+esc(x[1])+'</option>'}).join('');
	var h=T('<option value="">כל הקטגוריות</option>');(function add(par,dep){(kids[par]||[]).slice().sort(byName).forEach(function(x){if(cnt(x)>0||String(x[0])===cv)h+='<option value="'+x[0]+'">'+new Array(dep+1).join('— ')+esc(T(x[1]))+'</option>';add(x[0],dep+1)})})(0,0);c.innerHTML=h;
	b.value=bv;c.value=cv}
fillSelects();
function stParam(){return allOn()?$('#f-st').value:'publish'}
function qs(p){var q=new URLSearchParams({page:p,per_page:50});if($('#s').value.trim())q.set('s',$('#s').value.trim());if($('#f-brand').value)q.set('brand',$('#f-brand').value);if($('#f-cat').value)q.set('cat',$('#f-cat').value);if(stParam())q.set('status',stParam());if($('#f-miss').checked)q.set('missing','noprice');if($('#f-man').value)q.set('man',$('#f-man').value);if($('#f-stk').value)q.set('stk',$('#f-stk').value);return q}
function flabel(){var a=[];var b=$('#f-brand'),c=$('#f-cat');if(b.value&&b.selectedIndex>=0)a.push(b.options[b.selectedIndex].text);if(c.value&&c.selectedIndex>=0)a.push(c.options[c.selectedIndex].text.split('— ').join(''));return a.length?a.join(' · ')+' · ':''}
function tags(p){var h='';if(p.nofood){if(AR['חסר פירוט מזון']==null)Object.assign(AR,{'חסר פירוט מזון':'تنقص تفاصيل الغذاء','רכיבים':'المكونات','ערכים':'القيم الغذائية','כמה לתת':'الكمية اليومية'});var FM={i:'רכיבים',a:'ערכים',f:'כמה לתת'};h+='<span class="tg" style="background:#fff3e0;color:#e65100">🍽 '+T('חסר פירוט מזון')+': '+p.nofood.split(',').map(function(k){return T(FM[k]||k)}).join(', ')+'</span>'}if(p.scan)h+='<span class="tg" style="background:#e3f2fd;color:#0d47a1" title="'+esc(p.scan)+'">📦 '+T('נסרק מהמלאי')+'</span>';var vs=p.type==='variable'?p.vars:[p];var np=0,nc=0;vs.forEach(function(v){if(v.price===''||v.price==null)np++;if(v.cost===''||v.cost==null)nc++});
	if(p.trash)h+=T('<span class="tg no">נמחק</span>');else if(p.status!=='publish')h+=T('<span class="tg dr">במחסן</span>');
	if(p.type!=='variable'){h+=p.price!==''&&p.price!=null?T('<span class="tg">מכירה ')+money(p.price)+' ₪</span>':T('<span class="tg no">אין מחיר מכירה</span>');h+=p.cost!==''&&p.cost!=null?T('<span class="tg">קנייה ')+money(p.cost)+' ₪</span>':T('<span class="tg no">אין מחיר קנייה</span>')}
	else{h+='<span class="tg">'+vs.length+T(' גדלים</span>');if(np)h+='<span class="tg no">'+np+T(' בלי מחיר מכירה</span>');if(nc)h+='<span class="tg no">'+nc+T(' בלי מחיר קנייה</span>');if(!np&&!nc&&vs.length)h+=T('<span class="tg">כל המחירים מולאו</span>')}
	return h}
function manInfo(p){var hm=function(m){return !!(m&&(m.price||m.cost))};if(p.type==='variable'){var n=0;(p.vars||[]).forEach(function(v){if(hm(v.man))n++});return{done:n>0,all:!!(p.vars&&p.vars.length&&n===p.vars.length),txt:n?'✓ '+n+'/'+p.vars.length+' '+T('גדלים עודכנו'):''}}var d=hm(p.man);return{done:d,all:d,txt:d?'✓ '+T('מחיר עודכן'):''}}
function stkTag(x){if(x.stk==='outofstock')return '<span class="tg no">'+T('אזל')+'</span>';if(x.qty!=null)return x.qty<=C.low?'<span class="tg dr">'+T('מלאי נמוך')+': '+x.qty+'</span>':'<span class="tg">'+T('במלאי')+': '+x.qty+'</span>';return ''}
function card(p,i){var q=C.canEdit&&!p.trash&&p.status!=='publish'?'<button type="button" class="qpub" data-qpub="'+i+T('">החזר לחנות</button>'):'';var mi=manInfo(p);return '<div class="card'+(mi.done?(mi.all?' done':' part'):'')+'" data-i="'+i+'">'+(p.img?'<img loading="lazy" src="'+esc(p.img)+'" alt="">':'<div class="ni"></div>')+'<div class="t"><div class="nm">'+esc(p.name)+'</div><div class="mt">'+esc(p.brand)+(p.brand&&p.cats?' · ':'')+esc(String(p.cats||'').split(', ').map(T).join(', '))+'</div><div class="pr">'+(mi.txt?'<span class="tg ok">'+mi.txt+'</span>':'')+tags(p)+(p.type==='variable'?(function(){var o=(p.vars||[]).filter(function(v){return v.stk==='outofstock'}).length;return o?'<span class="tg no">'+o+' '+T('גדלים אזלו')+'</span>':''})():stkTag(p))+'</div></div>'+q+'</div>'}
function loadPage(){if(busy||page>=pages)return Promise.resolve();busy=true;$('#more').textContent=T('טוען...');var start=items.length,g=gen;
	return api(C.rest+'?'+qs(page+1)).then(function(d){if(g!==gen)return;page++;pages=d.pages||1;total=d.total;var h='';d.items.forEach(function(p,k){items.push(p);h+=card(p,start+k)});var l=$('#list .ld');if(l)l.remove();$('#list').insertAdjacentHTML('beforeend',h);$('#cnt').textContent=flabel()+total+T(' מוצרים')+(allOn()?'':T(' בחנות'))+(total?T(' · מוצגים ')+items.length:'');if(!total)$('#list').innerHTML=T('<div class="ld">לא נמצאו מוצרים</div>');$('#more').style.display=page<pages?'block':'none';$('#more').textContent=T('טען עוד');busy=false})
	.catch(function(e){if(g!==gen)return;busy=false;$('#more').style.display='block';$('#more').textContent=T('שגיאה: ')+e.message+T(' · נסה שוב')})}
function reset(){gen++;busy=false;items=[];page=0;pages=1;$('#list').innerHTML=T('<div class="ld">טוען...</div>');loadPage()}
$('#bt-f').onclick=function(){$('#flt').classList.toggle('on')};
$('#bt-s').onclick=function(){if(view==='list')reset()};
$('#s').addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();$('#s').blur();if(view==='list')reset()}});
['#f-brand','#f-cat','#f-st','#f-miss','#f-man','#f-stk'].forEach(function(s){$(s).onchange=reset});
$('#f-all').onchange=function(){document.body.classList.toggle('all-on',allOn());try{localStorage.setItem('pp_all',allOn()?'1':'0')}catch(e){}if(!allOn())$('#f-st').value='';fillSelects();if(view==='list')reset();else if(view==='brands')showBrands();else if(view==='cats')showCats(catPar)};
$('#more').onclick=loadPage;
if('IntersectionObserver' in window){new IntersectionObserver(function(en){if(en[0].isIntersecting&&view==='list'&&!document.body.classList.contains('on-det'))loadPage()},{rootMargin:'400px'}).observe($('#more'))}
$('#list').onclick=function(e){var q=e.target.closest('[data-qpub]');if(q){e.stopPropagation();var i=+q.dataset.qpub,p=items[i];ask(T('להחזיר לחנות את "')+p.name+T('"? הוא יוצג באתר ללקוחות.'),T('החזר לחנות')).then(function(ok){if(!ok)return;q.disabled=true;post('field',{f:'status',v:'publish'},p.id).then(function(d){items[i]=d;var c=document.querySelector('.card[data-i="'+i+'"]');if(c)c.outerHTML=card(d,i);toast(T('הוחזר לחנות ✓'))}).catch(function(er){q.disabled=false;toast(er.message,true)})});return}
	var c=e.target.closest('.card');if(c)open(+c.dataset.i,true)};
/* תצוגות */
function setView(v){view=v;[].forEach.call(document.querySelectorAll('#tabs button'),function(b){b.classList.toggle('on',b.dataset.v===v)});document.body.classList.toggle('on-vw',v!=='list');document.body.classList.toggle('vw-nosrch',v==='hist'||v==='help'||v==='scans'||v==='bill'||v==='bills'||v==='sup');$('#s').value='';$('#s').placeholder=v==='brands'?T('חיפוש מותג...'):(v==='cats'?T('חיפוש קטגוריה...'):T('חיפוש לפי שם, מק״ט או ברקוד...'));
	if(v==='brands')showBrands();else if(v==='cats')showCats(0);else if(v==='hist')loadHist();else if(v==='scans')loadScans();else if(v==='bill')showBill();else if(v==='bills')loadBills();else if(v==='sup')loadSup();else if(v==='help')showHelp();window.scrollTo(0,0)}
function tile(attr,t,name){var c=allOn()?t[5]+T(' מוצרים')+(t[5]!==t[3]?' · '+t[3]+T(' בחנות'):''):t[3]+T(' מוצרים');return '<div class="tile'+(t[3]?'':' dim')+'" '+attr+'>'+(t[4]?'<img loading="lazy" src="'+esc(t[4])+'" alt="">':'<div class="ni"></div>')+'<b>'+esc(name)+'</b><small>'+c+'</small></div>'}
function brandDel(id){var b=C.bl.filter(function(x){return x[0]===id})[0];if(!b)return;var n=allOn()?b[5]:b[3];var m=$('#modal');m.innerHTML='<div class="mbox"><h3>'+T('מחיקת המותג')+' '+esc(b[1])+'</h3><p class="mut">'+T('למותג יש')+' '+(b[5]||0)+' '+T('מוצרים')+' ('+(b[3]||0)+' '+T('בחנות')+'). '+T('מה לעשות?')+'</p><button type="button" class="btn full" data-bdm="keep">'+T('למחוק רק את המותג – המוצרים נשארים, בלי מותג')+'</button><button type="button" class="btn red full" data-bdm="trash" style="margin-top:8px">'+T('למחוק את המותג וכל המוצרים שלו (לפח – אפשר לשחזר מוצרים)')+'</button><button type="button" class="btn full" data-bdm="" style="margin-top:8px">'+T('ביטול')+'</button></div>';m.className='modal on';m.onclick=function(e){var x=e.target.closest('[data-bdm]');if(!x&&e.target!==m)return;m.className='modal';if(!x||!x.dataset.bdm)return;var mode=x.dataset.bdm;var msg=mode==='trash'?T('בטוח? המותג יימחק ו-')+(b[5]||0)+T(' המוצרים שלו יעברו לפח ויוסרו מהאתר.'):T('בטוח? המותג יימחק, והמוצרים שלו יישארו באתר בלי מותג.');ask(msg,T('מחק'),1).then(function(ok){if(!ok)return;toast(T('מוחק...'));api(C.base+'brand-delete',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id:id,mode:mode})}).then(function(r){C.bl=C.bl.filter(function(x){return x[0]!==id});toast(T('המותג נמחק')+(mode==='trash'?' · '+r.trashed+T(' מוצרים עברו לפח'):' · '+r.unlinked+T(' מוצרים נשארו בלי מותג')));showBrands()}).catch(function(e){toast(e.message,1)})})}}
function showBrands(){var q=$('#s').value.trim().toLowerCase();var h='',k=0;C.bl.slice().sort(byName).forEach(function(b){if(!cnt(b)||(q&&!smatch(b[1],q)))return;k++;h+=tile('data-b="'+b[0]+'"',b,b[1]).replace(/<\/div>$/,(C.canEdit?'<button type="button" class="tdel" data-bdel="'+b[0]+'" aria-label="'+T('מחיקת מותג')+'">🗑</button>':'')+'</div>')});
	$('#vw').innerHTML='<div class="cnt">'+k+T(' מותגים')+(allOn()?'':T(' עם מוצרים בחנות · להצגת כל המותגים הדלק את המתג למעלה'))+'</div><div class="grid">'+(h||T('<div class="ld">לא נמצא</div>'))+'</div>'}
function showCats(par){catPar=par;var q=$('#s').value.trim().toLowerCase();var h='',top='';
	var list=(q?C.cl.filter(function(c){return smatch(c[1]+' '+T(c[1]),q)}):(kids[par]||[]).slice()).filter(function(c){return cnt(c)>0}).sort(byName);
	if(par&&!q){var pc=C.cl.filter(function(c){return c[0]===par})[0];top='<div class="crumb"><button type="button" class="btn" data-up="'+(pc?pc[2]:0)+T('">→ חזרה</button><button type="button" class="btn pri" data-c="')+par+T('">כל המוצרים ב')+esc(pc?T(pc[1]):'')+'</button></div>'}
	list.forEach(function(c){var hk=!q&&(kids[c[0]]||[]).some(function(k){return cnt(k)>0});h+=tile((hk?'data-ck':'data-c')+'="'+c[0]+'"',c,T(c[1])+(hk?' ›':''))});
	$('#vw').innerHTML=top+'<div class="grid">'+(h||T('<div class="ld">לא נמצא</div>'))+'</div>'}
function loadHist(){$('#vw').innerHTML=T('<div class="ld">טוען...</div>');api(C.base+'activity').then(function(l){if(view!=='hist')return;$('#vw').innerHTML=T('<div class="box"><h3>כל השינויים במוצרים (האחרונים למעלה)</h3>')+(l.length?l.map(function(e){return '<div class="hr"><div class="hm">'+esc(fmtT(e.t))+(e.u?' · '+esc(e.u):'')+'</div>'+(e.id?'<a href="#" data-open="'+e.id+'">'+esc(e.n||(T('מוצר ')+e.id))+'</a>':'<b>'+esc(e.n||'')+'</b>')+'<div>'+esc(e.x)+'</div></div>'}).join(''):T('<div class="mut">אין עדיין שינויים</div>'))+'</div>'}).catch(function(e){$('#vw').innerHTML='<div class="ld">'+esc(e.message)+'</div>'})}
function showHelp(){var app=window.PPApp&&PPApp.version?PPApp.version():'';$('#vw').innerHTML='<div class="box"><h3>'+T('שפה')+'</h3><div class="catb"><button type="button" class="btn'+(L==='he'?' pri':'')+'" data-lang="he">עברית</button><button type="button" class="btn'+(L==='ar'?' pri':'')+'" data-lang="ar">العربية</button></div></div>'+T('<div class="box"><h3>משתמש</h3><div>מחובר כ: <b>')+esc(C.me)+'</b>'+(C.login&&C.login!==C.me?' ('+esc(C.login)+')':'')+T('</div><button type="button" class="btn full" id="bt-out">החלפת משתמש / התנתקות</button></div>')+T('<div class="box"><h3>עדכוני אפליקציה</h3>')+(app?T('<div>גרסה מותקנת: <b>')+esc(app)+T('</b></div><button type="button" class="btn pri full" id="bt-upd">בדיקת עדכונים</button><div class="mut">האפליקציה בודקת עדכון גם בכל פתיחה, ושואלת לפני התקנה.</div>'):T('<div class="mut">בדיקת עדכונים זמינה באפליקציה לאנדרואיד.</div>'))+'</div>'+T('<div class="box" id="nall"><h3>הערות לעדכון שפתוחות</h3><div class="nl"><div class="mut">טוען...</div></div></div>')+
	T('<div class="box help"><h3 style="margin-top:0">עזרה</h3>')+
	T('<h3>מה יש באפליקציה</h3><ul><li><b>מוצרים</b> – כל המוצרים, עם חיפוש וסינון.</li><li><b>מותגים / קטגוריות</b> – כניסה לפי מותג או לפי קטגוריה.</li><li><b>היסטוריה</b> – כל שינוי שנעשה: מה, מתי ומי. לחיצה על שם מוצר פותחת אותו.</li></ul>')+
	T('<h3>חנות ומחסן</h3><p><b>בחנות</b> = המוצר מוצג באתר ללקוחות. <b>במחסן</b> = המוצר שמור אבל לא מוצג באתר.</p><p>כברירת מחדל רואים רק מוצרים ומותגים שבחנות. כדי לראות גם את מה שבמחסן – הדלק את המתג <b>"הצג גם מוצרים שבמחסן"</b>. ליד כל מוצר שבמחסן יש כפתור <b>"החזר לחנות"</b>.</p><p>בתוך מוצר, המתג למעלה מעביר בין <b>בחנות</b> ל<b>במחסן</b>.</p>')+
	T('<h3>סריקת ברקוד</h3><p>לוחצים <b>📷 סריקה</b> ליד החיפוש ומכוונים את המצלמה לברקוד שעל המוצר. אם יש מוצר עם הברקוד או המק״ט – הוא נפתח ישר, ואפשר להזין מחיר וכמות במלאי. אם לא נמצא – מחפשים את המוצר בשם ולוחצים עליו כדי לשייך לו את הברקוד, ומהפעם הבאה הוא ייפתח ישר בסריקה.</p>')+T('<h3>מחירים</h3><p>מזינים <b>מחיר קנייה</b> ו<b>מחיר מכירה באתר</b> לכל מוצר, ובמוצר עם גדלים – לכל גודל. הרווח מחושב מיד. כל מחיר נשמר באתר ברגע שיוצאים מהשדה, ונרשם כ"הוזן ידנית" עם השם והשעה.</p>')+
	T('<h3>עריכת מוצר</h3><ul><li><b>תמונות</b> – "הוספת תמונה" מהטלפון או מהמצלמה, "קבע כראשית", "הסר".</li><li><b>שם, מותג, קטגוריות, מק״ט, ברקוד, משקל, מלאי</b>.</li><li><b>גדלים / סוגים</b> (משקל, מידה, צבע) – "עריכת הגודל" בכל גודל: שינוי השם (למשל 2 ק״ג), מק״ט, משקל, מלאי, תמונה, השבתה או מחיקה. למטה – "הוספת גודל / סוג". אחרי הוספה מזינים לו מחיר.</li><li><b>מאפיינים</b> – טעם, צבע, גיל וכו׳. כמה ערכים מפרידים בפסיק.</li><li><b>תיאור קצר ותיאור מלא</b>.</li><li><b>מחיקת מוצר</b> – מעבירה לפח. אפשר לשחזר מתוך המוצר. כדי רק להסתיר – מעבירים למחסן.</li></ul>')+
	T('<h3>הערות לעדכון</h3><p>בכל מוצר יש תיבת <b>"הערות לעדכון"</b>. כותבים שם כל דבר שצריך לתקן או להוסיף – במלל חופשי, אפשר גם בערבית – ולוחצים "שליחת הערה". ההערות מגיעות אלינו, וכל ההערות הפתוחות מופיעות כאן בתפריט. כשהטיפול הסתיים מסמנים "טופל ✓".</p>')+
	T('<h3>שמירה</h3><p>כל שינוי נשמר מיד כשיוצאים מהשדה – מופיע "נשמר ✓". אין כפתור שמירה ואין מה לאבד. אם מופיעה הודעה אדומה – השינוי לא נשמר, ונסה שוב.</p>')+
	T('<h3>עדכוני אפליקציה</h3><p>כשיש גרסה חדשה האפליקציה שואלת אם להתקין. לפני ההתקנה כל מה שהוזן כבר שמור באתר, כך ששום דבר לא נמחק.</p>')+
	'</div>';api(C.base+'notes?open=1').then(function(l){var b=document.querySelector('#nall .nl');if(b)b.innerHTML=l.length?l.map(function(x){return noteRow(x,true)}).join(''):T('<div class="mut">אין הערות פתוחות</div>')}).catch(function(){})}
$('#tabs').onclick=function(e){var b=e.target.closest('button');if(!b)return;var v=b.dataset.v;if(v==='list'){$('#f-brand').value='';$('#f-cat').value='';if(view!=='list')setView('list');reset()}else{if(view==='list')history.pushState({v:1},'',location.pathname+location.search+'#'+v);setView(v)}};
$('#bt-help').onclick=function(){if(view==='list')history.pushState({v:1},'',location.pathname+location.search+'#help');setView('help')};
$('#vw').onclick=function(e){var lg=e.target.closest('[data-lang]');if(lg){try{localStorage.setItem('pp_lang',lg.dataset.lang)}catch(er){}flush();location.reload();return}var nb=e.target.closest('[data-nid]');if(nb){noteDone(nb);return}if(e.target.closest('#bt-out')){ask(T('להתנתק? אחרי ההתנתקות יופיע מסך כניסה, ושם אפשר להיכנס עם משתמש אחר.'),T('התנתק')).then(function(ok){if(ok){flush();setTimeout(function(){location.href=C.logout},300)}});return}if(e.target.closest('#bt-upd')){try{PPApp.checkUpdate();toast(T('בודק עדכונים...'))}catch(er){toast(T('לא ניתן לבדוק עדכונים'),true)}return}var o=e.target.closest('[data-open]');if(o){e.preventDefault();openId(+o.dataset.open);return}
	var bd=e.target.closest('[data-bdel]');if(bd){e.stopPropagation();brandDel(+bd.dataset.bdel);return}
	var t=e.target.closest('[data-b],[data-c],[data-ck],[data-up]');if(!t)return;
	if(t.dataset.up!=null){showCats(+t.dataset.up);window.scrollTo(0,0);return}
	if(t.dataset.ck){$('#s').value='';showCats(+t.dataset.ck);window.scrollTo(0,0);return}
	$('#f-brand').value=t.dataset.b||'';$('#f-cat').value=t.dataset.c||'';$('#f-miss').checked=false;setView('list');reset()};
$('#s').addEventListener('input',function(){if(view==='brands')showBrands();else if(view==='cats')showCats(catPar)});
/* מוצר */
function open(i,push){if(i<0||i>=items.length)return;cur=i;showItem(items[i].id,push)}
function openId(id){var i=-1;for(var k=0;k<items.length;k++)if(items[k].id===id){i=k;break}cur=i;showItem(id,true)}
function showItem(id,push){flush();var tok=++seq;D=null;document.body.classList.add('on-det');$('#bt-back').style.display='';$('#ttl').textContent=cur>=0?(cur+1)+T(' מתוך ')+total:'';
	$('#det').innerHTML=T('<div class="ld">טוען...</div>');window.scrollTo(0,0);
	if(push)history.pushState({d:1},'','#p'+id);else history.replaceState({d:1},'','#p'+id);
	upNav();
	api(C.base+'prices/item?id='+id).then(function(d){if(tok!==seq)return;D=d;renderDet()}).catch(function(e){if(tok===seq)$('#det').innerHTML='<div class="ld">'+esc(e.message)+'</div>'})}
function upNav(){$('#bt-prev').disabled=cur<=0;$('#bt-next').disabled=cur<0||cur>=total-1}
function back(){flush();document.body.classList.remove('on-det');$('#bt-back').style.display='none';$('#ttl').textContent='';if(view==='hist')loadHist();if(view==='scans')loadScans();if(view==='sup')loadSup();var c=cur>=0&&document.querySelector('.card[data-i="'+cur+'"]');if(c){c.outerHTML=card(items[cur],cur);c=document.querySelector('.card[data-i="'+cur+'"]');if(view==='list')c.scrollIntoView({block:'center'})}}
$('#bt-back').onclick=function(){history.back()};
window.addEventListener('popstate',function(){if(document.body.classList.contains('on-det'))back();else if(view!=='list')setView('list')});
$('#bt-prev').onclick=function(){if(cur>0)open(cur-1,false)};
$('#bt-next').onclick=function(){if(cur<0)return;if(cur+1<items.length)open(cur+1,false);else if(page<pages){$('#bt-next').disabled=true;loadPage().then(function(){open(cur+1,false)})}};
function syncList(){if(D&&cur>=0&&items[cur]&&items[cur].id===D.id)items[cur]=D}
function fld(label,input,wide){return '<label class="f'+(wide?' w':'')+'"><span>'+esc(label)+'</span>'+input+'</label>'}
function stockSel(attr,v){return '<select '+attr+'><option value="instock"'+(v!=='outofstock'?' selected':'')+T('>במלאי</option><option value="outofstock"')+(v==='outofstock'?' selected':'')+T('>אזל מהמלאי</option></select>')}
function brandOpts(sel){return T('<option value="0">ללא מותג</option>')+C.bl.slice().sort(byName).map(function(b){return '<option value="'+b[0]+'"'+(b[0]===sel?' selected':'')+'>'+esc(b[1])+'</option>'}).join('')}
function priceBlock(id,cost,price,sale,man){var r=prof(cost,price);man=man||{};return '<div class="prg" data-id="'+id+'" data-man="'+esc(JSON.stringify(man))+'">'+
	T('<label class="f"><span>מחיר קנייה ₪</span><input data-f="cost" inputmode="decimal" value="')+esc(money(cost))+'" placeholder="—"></label>'+
	T('<label class="f"><span>מחיר מכירה באתר ₪</span><input data-f="price" inputmode="decimal" value="')+esc(money(price))+'" placeholder="—"></label>'+
	'<div class="res"><span class="rv">'+resTxt(r)+'</span><span class="sv">'+(sale!==''&&sale!=null?T('במבצע: ')+money(sale)+' ₪':'')+'</span></div><div class="mn">'+mnTxt(man)+'</div></div>'}
function renderDet(){var d=D,E=C.canEdit&&!d.trash,vs=d.type==='variable',h='';
	if(d.trash)h+=T('<div class="box warn"><b>המוצר נמחק (נמצא בפח) ולא מוצג באתר.</b>')+(C.canEdit?T('<button type="button" class="btn full" data-do="restore">שחזור המוצר (למחסן)</button>'):'')+'</div>';
	else{var pub=d.status==='publish';h+='<div class="box stbox '+(pub?'pub':'hid')+'"><label class="sw"><input type="checkbox" data-do="pub"'+(pub?' checked':'')+(E?'':' disabled')+'><span>'+(pub?T('בחנות – מוצג באתר'):T('במחסן – לא מוצג באתר'))+'</span></label><a href="'+esc(d.url)+T('" target="_blank" class="btn">פתח באתר ↗</a></div>')}
	h+=T('<div class="box"><h3>תמונות</h3><div class="gal">');
	d.imgs.forEach(function(im,k){h+='<div class="gi"><img src="'+esc(im.u)+'" alt="" loading="lazy">'+(k===0?T('<span class="mainb">תמונה ראשית</span>'):'')+(E?'<div class="gb">'+(k?'<button type="button" data-img-main="'+im.id+T('">קבע כראשית</button>'):'')+'<button type="button" class="red" data-img-del="'+im.id+T('">הסר</button></div>'):'')+'</div>'});
	if(!d.imgs.length)h+=T('<div class="mut">אין תמונה</div>');
	h+='</div>'+(E?T('<label class="btn up">+ הוספת תמונה<input type="file" accept="image/*" id="up" multiple hidden></label>'):'')+'</div>';
	h+=T('<div class="box"><h3>שם המוצר</h3>')+(E?'<textarea data-pf="name" rows="2">'+esc(d.name)+'</textarea>':'<h2>'+esc(d.name)+'</h2>')+'</div>';
	var va=d.atts.filter(function(a){return a.var});
	h+='<div class="box"><h3>'+(vs?T('גדלים / סוגים ומחירים'):T('מחירים'))+'</h3>';
	if(!vs)h+=priceBlock(d.id,d.cost,d.price,d.sale,d.man)+(E?'<div class="fg">'+fld(T('כמות במלאי'),'<input data-pf="qty" inputmode="numeric" value="'+(d.qty!=null?d.qty:'')+'" placeholder="'+T('לא נספר')+'">')+fld(T('מלאי'),stockSel('data-pf="stock"',d.stock))+fld(T('מבצע כמות: כמה יחידות'),'<input data-pf="deal_q" inputmode="numeric" value="'+esc(d.deal_q==null?'':d.deal_q)+'" placeholder="'+T('למשל 3')+'">')+fld(T('מבצע כמות: מחיר לכולן ₪'),'<input data-pf="deal_p" inputmode="decimal" value="'+esc(d.deal_p==null?'':d.deal_p)+'" placeholder="'+T('למשל 10')+'">')+fld(T('מלאי מינימום (להזמנה)'),'<input data-pf="min" inputmode="numeric" value="'+esc(d.min==null?'':d.min)+'" placeholder="'+T('לא הוגדר')+'">')+fld(T('כמות להזמנה מהספק'),'<input data-pf="oq" inputmode="numeric" value="'+esc(d.oq==null?'':d.oq)+'" placeholder="'+T('אוטומטי')+'">')+'</div>':'')+'<div id="simw"></div>';
	else{if(!d.vars.length)h+=T('<div class="mut">אין עדיין גדלים</div>');
		d.vars.forEach(function(v){h+='<div class="vr'+(v.on?'':' off')+'"><div class="vh">'+(v.img?'<img src="'+esc(v.img)+'" alt="">':'')+'<b>'+esc(v.name||'—')+'</b>'+(v.on?'':T('<span class="tg dr">מושבת</span>'))+(v.stock==='outofstock'?T('<span class="tg no">אזל</span>'):'')+(v.qty!=null?'<span class="tg">'+T('במלאי')+': '+v.qty+'</span>':'')+'</div>'+priceBlock(v.id,v.cost,v.price,v.sale,v.man)+(E?'<div class="fg">'+fld(T('כמות במלאי'),'<input data-vid="'+v.id+'" data-vf="qty" inputmode="numeric" value="'+(v.qty!=null?v.qty:'')+'" placeholder="'+T('לא נספר')+'">')+fld(T('מלאי'),stockSel('data-vid="'+v.id+'" data-vf="stock"',v.stock))+fld(T('מבצע כמות: כמה יחידות'),'<input data-vid="'+v.id+'" data-vf="deal_q" inputmode="numeric" value="'+esc(v.deal_q==null?'':v.deal_q)+'" placeholder="'+T('למשל 3')+'">')+fld(T('מבצע כמות: מחיר לכולן ₪'),'<input data-vid="'+v.id+'" data-vf="deal_p" inputmode="decimal" value="'+esc(v.deal_p==null?'':v.deal_p)+'" placeholder="'+T('למשל 10')+'">')+fld(T('מלאי מינימום (להזמנה)'),'<input data-vid="'+v.id+'" data-vf="min" inputmode="numeric" value="'+esc(v.min==null?'':v.min)+'" placeholder="'+T('לא הוגדר')+'">')+fld(T('כמות להזמנה מהספק'),'<input data-vid="'+v.id+'" data-vf="oq" inputmode="numeric" value="'+esc(v.oq==null?'':v.oq)+'" placeholder="'+T('אוטומטי')+'">')+'</div>':'');
			if(E){h+='<details class="vmore" data-k="v'+v.id+T('"><summary>עריכת הגודל / הסוג</summary><div class="fg">');
				va.forEach(function(a){h+=fld(T(a.name),'<input data-vid="'+v.id+'" data-vf="attr:'+esc(a.key)+'" value="'+esc(v.av[a.key]||'')+'">')});
				h+=fld(T('מק"ט'),'<input data-vid="'+v.id+'" data-vf="sku" value="'+esc(v.sku)+'">')+fld(T('ברקוד'),'<input data-vid="'+v.id+'" data-vf="gtin" inputmode="numeric" value="'+esc(v.gtin||'')+'">')+fld(T('משקל (ק"ג)'),'<input data-vid="'+v.id+'" data-vf="weight" inputmode="decimal" value="'+esc(v.weight)+'">');
				if(d.imgs.length)h+=fld(T('תמונה לגודל הזה'),'<select data-vid="'+v.id+T('" data-vf="image"><option value="0">תמונת המוצר</option>')+d.imgs.map(function(im,k){return '<option value="'+im.id+'"'+(v.img_id===im.id?' selected':'')+T('>תמונה ')+(k+1)+'</option>'}).join('')+'</select>');
				h+='</div><label class="sw"><input type="checkbox" data-vid="'+v.id+'" data-vf="on"'+(v.on?' checked':'')+T('><span>פעיל – אפשר לבחור אותו באתר</span></label><button type="button" class="btn red full" data-vdel="')+v.id+T('">מחיקת הגודל / הסוג</button></details>')}
			h+='</div>'});
		if(E&&va.length)h+=T('<div class="addv"><b>הוספת גודל / סוג</b><div class="fg">')+va.map(function(a){return fld(T(a.name),'<input data-newattr="'+esc(a.key)+'" placeholder="'+esc(a.values[0]?T('למשל: ')+a.values[0]:'')+'">')}).join('')+T('</div><button type="button" class="btn pri full" data-do="var-add">+ הוסף גודל / סוג</button></div>')}
	h+='</div>';
	h+=T('<div class="box"><h3>מותג וקטגוריות</h3>')+(E?fld(T('מותג'),'<select data-pf="brand">'+brandOpts(d.brand_id)+'</select>',1):'<div>'+esc(d.brand||T('ללא מותג'))+'</div>')+
		T('<div class="f"><span>קטגוריות</span><div class="chips">')+(d.cat_ids.map(function(id){return '<span class="tg">'+esc(catName(id))+'</span>'}).join('')||T('<span class="mut">ללא</span>'))+'</div></div>'+(E?T('<button type="button" class="btn" data-do="cats">שינוי קטגוריות</button><div id="catp"></div>'):'')+'</div>';
	if(E){var so='<option value="">'+(d.sup_auto?T('לפי המותג'):T('בלי ספק'))+'</option>'+(SUPS||[]).map(function(x){return '<option value="'+esc(x.id)+'"'+(x.id===d.sup?' selected':'')+'>'+esc(x.name)+'</option>'}).join('');h+='<div class="box"><h3>'+T('ספק')+'</h3>'+fld(T('מי מספק את המוצר'),'<select data-pf="sup">'+so+'</select>',1)+(d.sup_auto&&!d.sup?'<div class="mut" style="margin:0 0 6px">'+T('לפי המותג – הספק הוא: ')+'<b>'+esc(supName(d.sup_auto))+'</b>'+T(' (אפשר לבחור ספק אחר למוצר הזה)')+'</div>':'')+'<button type="button" class="btn" data-do="sup-new">+ '+T('ספק חדש')+'</button><div class="mut">'+T('כשהמלאי יגיע ל"מלאי מינימום" (בתיבת המחירים), המוצר יופיע בלשונית "ספקים" להזמנה מהספק הזה.')+'</div></div>'}
	h+=T('<div class="box"><h3>פרטים</h3>');
	if(E){h+='<div class="fg">'+fld(T('מק"ט'),'<input data-pf="sku" value="'+esc(d.sku)+'">')+fld(T('ברקוד'),'<input data-pf="gtin" inputmode="numeric" value="'+esc(d.gtin)+'">');if(!vs)h+=fld(T('משקל (ק"ג)'),'<input data-pf="weight" inputmode="decimal" value="'+esc(d.weight)+'">');h+='</div>'}
	var inf=E?[[T('מזהה באתר'),d.id],[T('עודכן לאחרונה'),d.modified]]:[[T('מק"ט'),d.sku],[T('ברקוד'),d.gtin],[T('משקל (ק"ג)'),d.weight],[T('מזהה באתר'),d.id],[T('עודכן לאחרונה'),d.modified]];
	h+='<table class="inf" style="margin-top:8px">'+inf.filter(function(x){return x[1]!==''&&x[1]!=null}).map(function(x){return '<tr><td>'+esc(x[0])+'</td><td>'+esc(x[1])+'</td></tr>'}).join('')+'</table></div>';
	var na=d.atts.filter(function(a){return !a.var});
	h+=T('<div class="box"><h3>מאפיינים (טעם, צבע, גיל ועוד)</h3>');
	na.forEach(function(a){h+=E?fld(T(a.name),'<div class="ar"><input data-attr="'+esc(a.key)+'" value="'+esc(a.values.join(', '))+'"><button type="button" class="x" data-attr-del="'+esc(a.key)+T('" aria-label="הסר">✕</button></div>'),1):'<div><b>'+esc(T(a.name))+':</b> '+esc(a.values.join(', '))+'</div>'});
	if(va.length)h+='<div class="mut">'+va.map(function(a){return esc(T(a.name))}).join(', ')+T(' – נערכים בגדלים למעלה.</div>');
	if(!na.length&&!va.length)h+=T('<div class="mut">אין מאפיינים</div>');
	if(E)h+=T('<div class="addv"><b>הוספת מאפיין</b><div class="fg">')+fld(T('שם המאפיין'),T('<input id="na-n" list="ga" placeholder="למשל: צבע">'))+fld(T('ערך'),T('<input id="na-v" placeholder="למשל: אדום, כחול">'))+T('</div><button type="button" class="btn full" data-do="attr-add">+ הוסף מאפיין</button></div>');
	h+='</div>';
	h+=T('<div class="box"><h3>תיאור קצר</h3>')+(E?'<textarea data-pf="short" rows="5">'+esc(d.short_raw)+'</textarea>':'<div class="txt">'+d.short+'</div>')+'</div>';
	h+=T('<div class="box"><details data-k="desc"><summary>תיאור מלא</summary>')+(E?T('<div class="mut">עריכה מתקדמת (קוד HTML). מתחת – איך שזה נראה באתר.</div><textarea data-pf="desc" rows="14" class="code">')+esc(d.desc_raw)+'</textarea>':'')+'<div class="txt">'+d.desc+'</div></details></div>';
	h+=T('<div class="box" id="nbox"><h3>הערות לעדכון</h3><div class="mut" style="margin-top:0">כאן כותבים כל מה שצריך לעדכן או להוסיף למוצר, במלל חופשי (אפשר גם בערבית). ההערה מגיעה אלינו לטיפול.<br><span dir="rtl" lang="ar"><b>يمكنك الكتابة بالعربية</b> – اكتب هنا أي ملاحظة أو تحديث للمنتج.</span></div><textarea id="note-x" rows="3" dir="auto" placeholder="למשל: יש גם גודל 15 ק״ג / التعبئة الجديدة 2 كغ"></textarea><button type="button" class="btn pri full" data-do="note">שליחת הערה</button><div class="nl"></div></div>');
	h+=T('<div class="box"><details id="phist" data-k="hist"><summary>היסטוריית שינויים במוצר</summary><div class="hl"><div class="mut">טוען...</div></div></details></div>');
	if(E)h+=T('<div class="box"><button type="button" class="btn red full" data-do="trash">מחיקת המוצר</button><div class="mut">המוצר יעבור לפח, ואפשר לשחזר אותו. כדי רק להסתיר אותו מהאתר – העבר אותו למחסן במתג למעלה.</div></div>');
	$('#det').innerHTML=h;loadNotes();loadSim()}
var SIM=null,simAsked=false;
function loadSim(){var w=$('#simw');if(!w||!D)return;var id=D.id;if(SIM&&SIM.id===id){simBtn();return}SIM=null;simAsked=false;api(C.base+'similar?id='+id).then(function(l){if(!D||D.id!==id)return;SIM={id:id,list:l};simBtn()}).catch(function(){})}
function simBtn(){var w=$('#simw');if(!w||!SIM||!SIM.list.length){if(w)w.innerHTML='';return}if(w.querySelector('.simp'))return;w.innerHTML='<button type="button" class="btn full" data-do="sim">'+T('החל את המחירים על טעמים / סוגים נוספים')+' ('+SIM.list.length+')</button>'}
function simPanel(auto){var w=$('#simw');if(!w||!SIM||!SIM.list.length)return;var h='<div class="addv simp"><b>'+(auto?T('יש עוד מוצרים זהים בטעם / ניחוח אחר. להחיל עליהם את אותו מחיר?'):T('החלת המחירים על מוצרים זהים בטעם / ניחוח אחר'))+'</b><div class="mut">'+T('מסומנים כל המוצרים של אותו מותג עם אותו שם ומשקל. אפשר להוריד סימון.')+'</div><div class="catl">';
	SIM.list.forEach(function(x){h+='<label><input type="checkbox" value="'+x.id+'" checked><span>'+esc(x.name)+'<br><small class="mut">'+T('מכירה')+' '+(x.price!==''&&x.price!=null?money(x.price)+' ₪':'—')+' · '+T('קנייה')+' '+(x.cost!==''&&x.cost!=null?money(x.cost)+' ₪':'—')+(x.status!=='publish'?' · '+T('במחסן'):'')+'</small></span></label>'});
	h+='</div><div class="catb"><button type="button" class="btn" data-do="sim-cancel">'+T('לא עכשיו')+'</button><button type="button" class="btn pri" data-do="sim-apply">'+T('החל על המסומנים')+'</button></div></div>';w.innerHTML=h}
function simApply(){var g=document.querySelector('#det .prg');if(!g)return;var cost=g.querySelector('[data-f=cost]').value.trim().split(',').join('.'),price=g.querySelector('[data-f=price]').value.trim().split(',').join('.');
	var ids=[].map.call(document.querySelectorAll('#simw input:checked'),function(i){return +i.value});if(!ids.length){toast(T('לא סומנו מוצרים'),true);return}
	if(cost===''&&price===''){toast(T('קודם הזן מחיר במוצר הזה'),true);return}
	ask(T('להחיל על')+' '+ids.length+' '+T('מוצרים')+': '+T('מחיר קנייה')+' '+(cost===''?'—':cost+' ₪')+', '+T('מחיר מכירה')+' '+(price===''?'—':price+' ₪')+'?',T('החל')).then(function(ok){if(!ok)return;var jobs=[];ids.forEach(function(id){if(cost!=='')jobs.push([id,'cost',cost]);if(price!=='')jobs.push([id,'price',price])});var k=0,bad=0;
		(function nx(){if(k>=jobs.length){toast(bad?T('חלק מהמחירים לא נשמרו')+' ('+bad+')':T('המחירים הוחלו על')+' '+ids.length+' '+T('מוצרים')+' ✓',!!bad);SIM.list.forEach(function(x){if(ids.indexOf(x.id)>=0){if(cost!=='')x.cost=+cost;if(price!=='')x.price=+price}});items.forEach(function(it){if(ids.indexOf(it.id)>=0){if(cost!=='')it.cost=+cost;if(price!=='')it.price=+price}});$('#simw').innerHTML='';simBtn();return}
			var j=jobs[k++];toast(T('שומר...')+' '+k+'/'+jobs.length);api(C.rest,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id:j[0],field:j[1],value:j[2]})}).catch(function(){bad++}).then(nx)})()})}
function noteRow(x,withLink){return '<div class="hr'+(x.done?' ndone':'')+'"><div class="hm">'+esc(fmtT(x.t))+(x.u?' · '+esc(x.u):'')+(x.done?T(' · <b>טופל</b>')+(x.by?' ('+esc(x.by)+')':''):T(' · <b class="nopen">פתוח</b>'))+'</div>'+(withLink?'<a href="#" data-open="'+x.id+'">'+esc(x.n)+'</a>':'')+'<div dir="auto" class="nx">'+esc(x.x)+'</div><button type="button" class="btn nbt" data-nid="'+x.nid+'" data-done="'+(x.done?0:1)+'">'+(x.done?T('פתח מחדש'):T('טופל ✓'))+'</button></div>'}
function loadNotes(){if(!D)return;var id=D.id,box=document.querySelector('#nbox .nl');if(!box)return;api(C.base+'notes?id='+id).then(function(l){if(!D||D.id!==id)return;box.innerHTML=l.map(function(x){return noteRow(x,false)}).join('')}).catch(function(){})}
function noteDone(b){api(C.base+'notes',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({nid:+b.dataset.nid,done:b.dataset.done==='1'})}).then(function(){toast(b.dataset.done==='1'?T('סומן כטופל ✓'):T('נפתח מחדש'));if(document.body.classList.contains('on-det'))loadNotes();else if(view==='help')showHelp()}).catch(fail)}
function rerender(){var open=[].map.call(document.querySelectorAll('#det details[open]'),function(x){return x.dataset.k});var y=window.scrollY;renderDet();open.forEach(function(k){var x=document.querySelector('#det details[data-k="'+k+'"]');if(x)x.open=true});window.scrollTo(0,y)}
function done(d,msg,re){D=d;syncList();toast(msg||T('נשמר ✓'));if(re)rerender()}
function fail(e){toast(T('לא נשמר: ')+e.message,true);if(D)rerender()}
function setField(f,v,re,msg){return post('field',{f:f,v:v}).then(function(d){done(d,msg,re)}).catch(fail)}
function doPost(op,data,msg){return post(op,data).then(function(d){done(d,msg,true)}).catch(fail)}
function shrink(file){return new Promise(function(ok){var u=URL.createObjectURL(file);var img=new Image();img.onload=function(){var w=img.naturalWidth,h=img.naturalHeight,s=Math.min(1,1600/Math.max(w,h));var cv=document.createElement('canvas');cv.width=Math.round(w*s);cv.height=Math.round(h*s);var cx=cv.getContext('2d');cx.fillStyle='#fff';cx.fillRect(0,0,cv.width,cv.height);cx.drawImage(img,0,0,cv.width,cv.height);cv.toBlob(function(b){URL.revokeObjectURL(u);ok(b||file)},'image/jpeg',0.9)};img.onerror=function(){URL.revokeObjectURL(u);ok(file)};img.src=u})}
function upload(file){return shrink(file).then(function(b){return api(C.media,{method:'POST',headers:{'Content-Disposition':'attachment; filename="pp-'+D.id+'-'+Date.now()+'.jpg"','Content-Type':'image/jpeg'},body:b})})}
function upFiles(fl){var files=[].slice.call(fl||[]);if(!files.length||!D)return;var ids=D.imgs.map(function(i){return i.id}),k=0;
	(function nx(){if(k>=files.length){setField('images',ids,true,T('התמונות נוספו ✓'));return}toast(T('מעלה תמונה ')+(k+1)+T(' מתוך ')+files.length+'...');upload(files[k++]).then(function(m){ids.push(m.id);nx()}).catch(fail)})()}
function showCatPanel(){var sel={};D.cat_ids.forEach(function(i){sel[i]=1});var h=T('<input id="cps" type="search" placeholder="חיפוש קטגוריה..." style="width:100%;border:1px solid #cfd8d3;border-radius:10px;padding:10px;font-size:16px;margin-top:8px"><div class="catl">');
	(function add(par,dep){(kids[par]||[]).slice().sort(byName).forEach(function(c){if(c[5]>0||sel[c[0]])h+='<label data-t="'+esc((c[1]+' '+T(c[1])).toLowerCase())+'" style="padding-right:'+(dep*18)+'px"><input type="checkbox" value="'+c[0]+'"'+(sel[c[0]]?' checked':'')+'>'+esc(T(c[1]))+'</label>';add(c[0],dep+1)})})(0,0);
	h+=T('</div><div class="catb"><button type="button" class="btn" data-do="cats-cancel">ביטול</button><button type="button" class="btn pri" data-do="cats-save">שמירת קטגוריות</button></div>');$('#catp').innerHTML=h}
$('#det').addEventListener('input',function(e){var t=e.target;if(t.id==='cps'){var q=t.value.trim().toLowerCase();[].forEach.call(document.querySelectorAll('#catp label'),function(l){l.style.display=!q||l.dataset.t.indexOf(q)>=0?'':'none'});return}
	var i=t.closest('.prg input');if(!i)return;var g=i.closest('.prg');var c=g.querySelector('[data-f=cost]').value.split(',').join('.'),p=g.querySelector('[data-f=price]').value.split(',').join('.');g.querySelector('.rv').innerHTML=resTxt(prof(c,p))});
$('#det').addEventListener('keydown',function(e){if(e.key==='Enter'&&e.target.tagName==='INPUT'&&e.target.id!=='cps')e.target.blur()});
$('#det').addEventListener('change',function(e){var t=e.target;
	if(t.closest('.prg')){var g=t.closest('.prg'),id=+g.dataset.id,f=t.dataset.f;var val=t.value.trim().split(',').join('.').split('₪').join('').trim();var sv=g.querySelector('.sv');sv.textContent=T('שומר...');
		api(C.rest,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id:id,field:f,value:val})}).then(function(){t.value=money(val);var nv=val===''?'':+val;if(D){if(D.id===id)D[f]=nv;D.vars.forEach(function(v){if(v.id===id)v[f]=nv})}syncList();
			var mm=JSON.parse(g.dataset.man||'{}');var nw=new Date();mm[f]=val===''?'':T('עכשיו (')+nw.toLocaleTimeString('he-IL',{hour:'2-digit',minute:'2-digit'})+')';g.dataset.man=JSON.stringify(mm);g.querySelector('.mn').innerHTML=mnTxt(mm);
			sv.textContent=T('נשמר ✓');toast(T('נשמר ✓'));if(D&&D.id===id&&D.type!=='variable'&&SIM&&SIM.id===id&&SIM.list.length&&!simAsked){simAsked=true;simPanel(true)}g.querySelector('.rv').innerHTML=resTxt(prof(g.querySelector('[data-f=cost]').value,g.querySelector('[data-f=price]').value))})
		.catch(function(er){sv.textContent=T('לא נשמר');toast(T('לא נשמר: ')+er.message,true)});return}
	if(t.id==='up'){upFiles(t.files);return}
	if(t.id==='cps'||t.closest('#catp')||t.id==='na-n'||t.id==='na-v'||t.dataset.newattr)return;
	if(t.dataset.do==='pub'){var on=t.checked;t.checked=!on;ask(on?T('להחזיר את המוצר לחנות? הוא יוצג באתר ללקוחות.'):T('להעביר את המוצר למחסן? הוא יוסר מהאתר, אבל יישאר שמור עם כל הפרטים והמחירים.'),on?T('החזר לחנות'):T('העבר למחסן')).then(function(ok){if(ok)setField('status',on?'publish':'draft',true,on?T('הוחזר לחנות ✓'):T('הועבר למחסן ✓'))});return}
	if(t.dataset.pf){var v=t.value;if(t.dataset.pf==='brand')v=+v;setField(t.dataset.pf,v,t.dataset.pf==='brand'||t.dataset.pf==='qty'||t.dataset.pf==='min'||t.dataset.pf==='oq'||t.dataset.pf==='deal_q'||t.dataset.pf==='deal_p');return}
	if(t.dataset.attr){setField('attr_set',{key:t.dataset.attr,value:t.value},true);return}
	if(t.dataset.vf){var vv=t.type==='checkbox'?t.checked:t.value;var f2=t.dataset.vf;post('var_set',{vid:+t.dataset.vid,f:f2,v:vv}).then(function(d){done(d,null,f2!=='sku'&&f2!=='weight'&&f2!=='gtin')}).catch(fail)}});
$('#det').addEventListener('click',function(e){var b=e.target.closest('button');if(!b)return;
	if(b.dataset.imgMain){var x=+b.dataset.imgMain;setField('images',[x].concat(D.imgs.map(function(i){return i.id}).filter(function(i){return i!==x})),true);return}
	if(b.dataset.imgDel){ask(T('להסיר את התמונה מהמוצר?'),T('הסר'),1).then(function(ok){if(ok)setField('images',D.imgs.map(function(i){return i.id}).filter(function(i){return i!==+b.dataset.imgDel}),true)});return}
	if(b.dataset.vdel){ask(T('למחוק את הגודל / הסוג הזה? גם המחירים שלו יימחקו.'),T('מחק'),1).then(function(ok){if(ok)doPost('var_del',{vid:+b.dataset.vdel},T('נמחק ✓'))});return}
	if(b.dataset.attrDel){ask(T('להסיר את המאפיין מהמוצר?'),T('הסר'),1).then(function(ok){if(ok)setField('attr_set',{key:b.dataset.attrDel,value:''},true)});return}
	var a=b.dataset.do;
	if(a==='var-add'){var vals={},miss=false;[].forEach.call(document.querySelectorAll('[data-newattr]'),function(i){vals[i.dataset.newattr]=i.value.trim();if(!i.value.trim())miss=true});if(miss){toast(T('יש למלא את כל השדות'),true);return}doPost('var_add',{vals:vals},T('נוסף ✓ – עכשיו הזן לו מחיר'));return}
	if(a==='attr-add'){if(!$('#na-n').value.trim()||!$('#na-v').value.trim()){toast(T('יש למלא שם וערך'),true);return}setField('attr_set',{key:'',name:$('#na-n').value,value:$('#na-v').value},true);return}
	if(a==='trash'){ask(T('למחוק את המוצר? הוא יוסר מהאתר ויעבור לפח. אפשר לשחזר אותו.'),T('מחק מוצר'),1).then(function(ok){if(ok)doPost('trash',{},T('המוצר נמחק'))});return}
	if(a==='restore'){doPost('restore',{},T('המוצר שוחזר למחסן ✓'));return}
	if(b.dataset.nid){noteDone(b);return}
	if(a==='note'){var tx=$('#note-x').value.trim();if(!tx){toast(T('יש לכתוב הערה'),true);return}b.disabled=true;api(C.base+'notes',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id:D.id,x:tx})}).then(function(){$('#note-x').value='';b.disabled=false;toast(T('ההערה נשלחה ✓'));loadNotes()}).catch(function(er){b.disabled=false;fail(er)});return}
	if(a==='sim'){simPanel(false);return}
	if(a==='sim-cancel'){$('#simw').innerHTML='';simBtn();return}
	if(a==='sim-apply'){simApply();return}
	if(a==='sup-new'){supForm();return}
	if(a==='cats'){showCatPanel();return}
	if(a==='cats-cancel'){$('#catp').innerHTML='';return}
	if(a==='cats-save'){var ids=[].map.call(document.querySelectorAll('#catp input[type=checkbox]:checked'),function(i){return +i.value});setField('cats',ids,true);return}});
$('#det').addEventListener('toggle',function(e){if(e.target.id==='phist'&&e.target.open&&D){var box=e.target.querySelector('.hl');api(C.base+'activity?id='+D.id).then(function(l){box.innerHTML=l.length?l.map(function(x){return '<div class="hr"><div class="hm">'+esc(fmtT(x.t))+(x.u?' · '+esc(x.u):'')+'</div><div>'+esc(x.x)+'</div></div>'}).join(''):T('<div class="mut">אין עדיין שינויים במוצר הזה</div>')}).catch(function(er){box.innerHTML='<div class="mut">'+esc(er.message)+'</div>'})}},true);
if(location.hash)history.replaceState(null,'',location.pathname+location.search);
/* ---- סריקת ברקוד ---- */
Object.assign(AR,{"📷 סריקה":"📷 مسح","מזהה ברקוד...":"جارٍ قراءة الباركود...","לא זוהה ברקוד בתמונה. נסה שוב – קרוב, ישר ובאור טוב":"لم تتم قراءة الباركود. حاول مرة أخرى – قريبًا وبإضاءة جيدة","מחפש ברקוד ":"جارٍ البحث عن الباركود ","נמצא: ":"وُجد: ","נמצאו כמה מוצרים עם הברקוד":"وُجدت عدة منتجات بهذا الباركود","לא נמצא מוצר עם הברקוד":"لم يُعثر على منتج بهذا الباركود","חפש את המוצר ושייך לו את הברקוד. בסריקה הבאה הוא ייפתח ישר.":"ابحث عن المنتج واربط به الباركود. في المسح القادم سيفتح مباشرة.","שם המוצר...":"اسم المنتج...","סגור":"إغلاق","הברקוד שויך ✓":"تم ربط الباركود ✓","למוצר כבר יש ברקוד ":"للمنتج باركود ","להחליף?":"استبدال؟","החלף":"استبدل"});
function scanStart(){flush();if(window.PPApp&&PPApp.scan){try{PPApp.scan();return}catch(e){}}var f=$('#scanf');f.value='';f.click()}
window.ppScanned=function(code){code=String(code||'').replace(/\s+/g,'');if(!code)return;if(view==='bill')billScan(code);else scanFind(code)};
window.ppScanFail=function(m){if(m)toast(m,true)};
$('#bt-scan').onclick=scanStart;$('#bt-scan').textContent=T('📷 סריקה');
var NOREAD='לא זוהה ברקוד בתמונה. נסה שוב – קרוב, ישר ובאור טוב';
$('#scanf').onchange=function(){var f=this.files&&this.files[0];if(!f)return;toast(T('מזהה ברקוד...'));decodeImg(f).then(function(c){if(c)window.ppScanned(c);else toast(T(NOREAD),true)}).catch(function(){toast(T(NOREAD),true)})};
function loadZX(){if(window.ZXing)return Promise.resolve();return new Promise(function(ok,ko){var s=document.createElement('script');s.src='https://cdn.jsdelivr.net/npm/@zxing/library@0.21.3/umd/index.min.js';s.onload=ok;s.onerror=ko;document.head.appendChild(s)})}
function decodeImg(f){var bd=('BarcodeDetector' in window)?createImageBitmap(f).then(function(b){return new BarcodeDetector().detect(b)}).then(function(r){return r&&r[0]?r[0].rawValue:null}).catch(function(){return null}):Promise.resolve(null);
	return bd.then(function(c){if(c)return c;return loadZX().then(function(){return new Promise(function(ok){var img=new Image();img.onload=function(){var cv=document.createElement('canvas'),k=Math.min(1,1600/Math.max(img.width,img.height));cv.width=Math.round(img.width*k);cv.height=Math.round(img.height*k);cv.getContext('2d').drawImage(img,0,0,cv.width,cv.height);var im2=new Image();im2.onload=function(){try{new ZXing.BrowserMultiFormatReader().decodeFromImageElement(im2).then(function(x){ok(x.getText())}).catch(function(){ok(null)})}catch(e){ok(null)}};im2.src=cv.toDataURL('image/jpeg',.9)};img.onerror=function(){ok(null)};img.src=URL.createObjectURL(f)})})})}
function scanOpen(x){$('#modal').className='modal';openId(x.id);if(x.vid){var t=0;(function w(){var g=document.querySelector('#det .prg[data-id="'+x.vid+'"]');if(g){g.scrollIntoView({block:'center'});g.classList.add('scanhit');return}if(++t<30)setTimeout(w,150)})();toast(T('נמצא: ')+x.vname)}}
function scanFind(code){toast(T('מחפש ברקוד ')+code+'...');api(C.base+'barcode?scan=1&code='+encodeURIComponent(code)).then(function(l){if(l.length===1)return scanOpen(l[0]);if(l.length>1)return scanPick(code,l);scanLink(code)}).catch(function(e){toast(e.message,true)})}
function scanBox(html){var m=$('#modal');m.innerHTML='<div class="mbox scbox">'+html+'<div class="mbtn"><button type="button" class="btn" data-x="1">'+T('סגור')+'</button></div></div>';m.className='modal on';return m}
function scanPick(code,l){var m=scanBox('<p><b>'+T('נמצאו כמה מוצרים עם הברקוד')+'</b> <span dir="ltr">'+esc(code)+'</span></p>'+l.map(function(x,i){return '<button type="button" class="btn full scr" data-sp="'+i+'">'+esc(x.name)+(x.vname?' – '+esc(x.vname):'')+(x.status!=='publish'?' ('+T('במחסן')+')':'')+'</button>'}).join(''));
	m.onclick=function(e){var b=e.target.closest('[data-sp]');if(b)return scanOpen(l[+b.dataset.sp]);if(e.target.closest('[data-x]')||e.target===m)m.className='modal'}}
function scanLink(code){var R=[];var lk=function(x){R.push(x);return R.length-1};
	var m=scanBox('<p><b>'+T('לא נמצא מוצר עם הברקוד')+'</b> <span dir="ltr">'+esc(code)+'</span></p><div id="scinfo"><div class="mut">'+T('מחפש את הברקוד ברשת...')+'</div></div><div class="mut" style="margin:10px 0 6px">'+T('או חפש את המוצר אצלנו ושייך לו את הברקוד. בסריקה הבאה הוא ייפתח ישר.')+'</div><div class="srow"><input id="scq" type="search" enterkeyhint="search" placeholder="'+T('שם המוצר...')+'"><button type="button" class="btn" id="scgo">'+T('חפש')+'</button></div><div id="scl"></div>');
	api(C.base+'barcode-info?code='+encodeURIComponent(code)).then(function(d){var h='';(d.online||[]).forEach(function(o){h+='<div class="scon">'+(o.img?'<img src="'+esc(o.img)+'" alt="">':'')+'<div><b>'+esc(o.name)+'</b><div class="mut">'+T('נמצא ב-')+esc(o.src)+(o.price!==''?' · ₪'+esc(o.price):'')+(o.url?' · <a href="'+esc(o.url)+'" target="_blank">'+T('פתח')+' ↗</a>':'')+'</div></div></div>';
			if(o.created)h+='<div class="scadd" style="color:#1f6b4f">✓ '+T('המוצר נוסף לאתר (במחסן) עם הברקוד, התמונות והמחיר. עכשיו הזן מלאי ומחיר ובדוק את הפרטים.')+'</div><button type="button" class="btn pri full scr" data-go="'+o.ours+'">'+T('פתח את המוצר')+'</button>';
			else if(o.ours)h+='<button type="button" class="btn pri full scr" data-lk="'+lk({id:o.ours,vid:0,name:o.ours_name,vname:''})+'">'+T('זה המוצר שלנו: ')+esc(o.ours_name)+' – '+T('שייך ברקוד')+'</button>';
			else h+='<div class="mut scadd">'+T('המוצר קיים ברשת אבל עוד לא באתר שלנו – מוצר להוספה.')+'</div>'});
		if(!(d.online||[]).length)h+='<div class="mut">'+T('הברקוד לא נמצא במאגרים ברשת. הוא נשמר בלשונית "סריקות" כדי שנמצא ונוסיף את המוצר.')+'</div>';h+='<a class="btn full scr" target="_blank" rel="noopener" href="https://www.google.com/search?q='+encodeURIComponent(code)+'">🔎 '+T('חפש את הברקוד בגוגל')+' ↗</a>';
		if((d.near||[]).length){h+='<div class="mut" style="margin-top:10px"><b>'+T('מוצרים שלנו מאותו יצרן וסדרה – בחר את הטעם הנכון:')+'</b></div>';d.near.forEach(function(x){h+='<button type="button" class="btn full scr" data-lk="'+lk(x)+'">'+esc(x.name)+(x.vname?' – '+esc(x.vname):'')+(x.gtin?' <span class="mut">✓</span>':(x.nob?' <span class="tg dr">'+T('בלי ברקוד – אולי זה')+'</span>':''))+'</button>'})}
		var bx=$('#scinfo');if(bx)bx.innerHTML=h;var o1=(d.online||[])[0];if(o1&&!$('#scq').value)$('#scq').value=o1.name.replace(/[–\-].*$/,'').trim().split(' ').slice(0,3).join(' ')}).catch(function(e){var bx=$('#scinfo');if(bx)bx.innerHTML='<div class="mut">'+esc(e.message)+'</div>'});
	var go=function(){var q=$('#scq').value.trim();if(!q)return;$('#scl').innerHTML='<div class="mut">'+T('טוען...')+'</div>';api(C.rest+'?'+new URLSearchParams({page:1,per_page:20,s:q})).then(function(d){var h='';d.items.forEach(function(p){if(p.type==='variable'){(p.vars||[]).forEach(function(v){h+='<button type="button" class="btn full scr" data-lk="'+lk({id:p.id,vid:v.id,name:p.name,vname:v.name})+'">'+esc(p.name)+' – '+esc(v.name||'')+'</button>'})}else{h+='<button type="button" class="btn full scr" data-lk="'+lk({id:p.id,vid:0,name:p.name,vname:''})+'">'+esc(p.name)+'</button>'}});$('#scl').innerHTML=h||T('<div class="ld">לא נמצאו מוצרים</div>')}).catch(function(e){$('#scl').innerHTML='<div class="mut">'+esc(e.message)+'</div>'})};
	$('#scgo').onclick=go;$('#scq').onkeydown=function(e){if(e.key==='Enter')go()};
	m.onclick=function(e){var g=e.target.closest('[data-go]');if(g){scanOpen({id:+g.dataset.go,vid:0});return}var b=e.target.closest('[data-lk]');if(b){scanAssign(code,R[+b.dataset.lk]);return}if(e.target.closest('[data-x]')||e.target===m)m.className='modal'}}
function scanAssign(code,x){api(C.base+'prices/item?id='+x.id).then(function(d){
	if(!x.vid&&d.type==='variable'&&(d.vars||[]).length){var R2=d.vars;var m=scanBox('<p><b>'+esc(d.name)+'</b></p><div class="mut">'+T('לאיזה גודל / סוג שייך הברקוד?')+'</div>'+R2.map(function(v,i){return '<button type="button" class="btn full scr" data-vv="'+i+'">'+esc(v.name||'—')+(v.gtin?' <span class="mut" dir="ltr">('+esc(v.gtin)+')</span>':'')+'</button>'}).join(''));m.onclick=function(e){var b=e.target.closest('[data-vv]');if(b){var v=R2[+b.dataset.vv];scanAssign(code,{id:x.id,vid:v.id,name:d.name,vname:v.name});return}if(e.target.closest('[data-x]')||e.target===m)m.className='modal'};return}
	var old=x.vid?((d.vars||[]).filter(function(v){return v.id===x.vid})[0]||{}).gtin:d.gtin;var pr=old&&old!==code?ask(T('למוצר כבר יש ברקוד ')+old+'. '+T('להחליף?'),T('החלף')):Promise.resolve(true);return pr.then(function(ok){if(!ok)return;var body=x.vid?{op:'var_set',id:x.id,vid:x.vid,f:'gtin',v:code}:{op:'field',id:x.id,f:'gtin',v:code};return api(C.edit,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)}).then(function(){toast(T('הברקוד שויך ✓'));scanOpen(x)})})}).catch(function(e){toast(e.message,true)})}
/* ---- לשונית "סריקות": ברקודים שנסרקו ולא היו באתר ---- */
Object.assign(AR,{"סריקות":"المسح","נסרק מהמלאי":"تم مسحه من المخزون","חסר: ":"ينقص: ","מחיר":"السعر","תמונה":"صورة","תיאור":"الوصف","המוצר מלא ✓":"المنتج مكتمل ✓","מוצרים שנפתחו מסריקה והושלמו":"منتجات فُتحت من المسح واكتملت","נוסף לאתר מסריקה":"أُضيف للموقع من المسح","חפש את הברקוד בגוגל":"ابحث عن الباركود في جوجل","בלי ברקוד – אולי זה":"بدون باركود – ربما هذا"});
var SQST={'new':'ממתין לבדיקה','notfound':'לא נמצא ברשת – צריך לברר','online':'נמצא ברשת – מוצר להוספה','ours':'קיים אצלנו – צריך לשייך ברקוד','added':'נוסף לאתר מסריקה','linked':'הברקוד שויך ✓'};
function loadScans(){scanBadge();$('#vw').innerHTML=T('<div class="ld">טוען...</div>');api(C.base+'scan-queue').then(function(l){if(view!=='scans')return;var h='<div class="box"><h3>'+T('מוצרים שסרקת ולא היו באתר')+'</h3><div class="mut" style="margin-top:0">'+T('כל ברקוד שלא נמצא בסריקה נשמר כאן. מוצר שקיים ב-Home Pet Center נוסף לאתר אוטומטית (במחסן) – נכנסים, מזינים מלאי ומחיר, ומעבירים לחנות. את השאר אנחנו מחפשים ומוסיפים.')+'</div></div>';
	if(!l.length)h+=T('<div class="ld">עוד לא נסרקו מוצרים שלא היו באתר</div>');
	var row=function(e){var img=e.thumb||e.img;return '<div class="card sq">'+(img?'<img src="'+esc(img)+'" alt="" loading="lazy">':'<div class="ni"></div>')+'<div class="cb"><b>'+esc(e.name||e.on||T('מוצר לא מזוהה'))+'</b><div class="mut" dir="ltr" style="text-align:right">'+esc(e.c)+'</div><div class="mut">'+esc(fmtT(e.t))+(e.u?' · '+esc(e.u):'')+'</div><span class="tg'+(e.st==='linked'||e.st==='added'?'':' dr')+'">'+T(SQST[e.st]||e.st)+'</span>'+(e.status&&e.status!=='publish'?' <span class="tg dr">'+T('במחסן')+'</span>':(e.status==='publish'?' <span class="tg">'+T('בחנות')+'</span>':''))+(e.pid&&e.st==='added'?((e.miss||[]).length?' <span class="tg dr">'+T('חסר: ')+e.miss.map(T).join(', ')+'</span>':' <span class="tg">'+T('המוצר מלא ✓')+'</span>'):'')+'<div class="sqb">'+(e.pid?'<button type="button" class="btn pri" data-open="'+e.pid+'">'+T('פתח')+'</button>':'<button type="button" class="btn pri" data-rescan="'+esc(e.c)+'">'+T('חפש שוב / שייך')+'</button>')+'<button type="button" class="btn" data-sqdel="'+esc(e.c)+'">'+T('הסר מהרשימה')+'</button></div></div></div>'};
	var A=l.filter(function(e){return e.st==='added'&&(e.miss||[]).length}),Dn=l.filter(function(e){return e.st==='added'&&!(e.miss||[]).length}),P=l.filter(function(e){return e.st!=='added'&&e.st!=='linked'}),L=l.filter(function(e){return e.st==='linked'});
	if(A.length)h+='<h3 class="sqh">'+T('מוצרים חדשים שנפתחו מסריקה')+' ('+A.length+')</h3><div class="mut" style="margin:-4px 0 8px">'+T('נכנסים, מזינים מחיר ומלאי ומעבירים לחנות.')+'</div>'+A.map(row).join('');
	if(P.length)h+='<h3 class="sqh">'+T('ברקודים שעוד לא טופלו')+' ('+P.length+')</h3>'+P.map(row).join('');
	if(Dn.length)h+='<details class="box"><summary><b>'+T('מוצרים שנפתחו מסריקה והושלמו')+' ('+Dn.length+')</b></summary>'+Dn.map(row).join('')+'</details>';if(L.length)h+='<details class="box"><summary><b>'+T('ברקודים ששויכו למוצרים קיימים')+' ('+L.length+')</b></summary>'+L.map(row).join('')+'</details>';
	$('#vw').innerHTML=h}).catch(function(e){$('#vw').innerHTML='<div class="ld">'+esc(e.message)+'</div>'})}
document.addEventListener('click',function(e){var r=e.target.closest('[data-rescan]');if(r){scanLink(r.dataset.rescan);return}var d=e.target.closest('[data-sqdel]');if(d){ask(T('להסיר את הברקוד מהרשימה?'),T('הסר')).then(function(ok){if(!ok)return;api(C.base+'scan-queue',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({op:'del',code:d.dataset.sqdel})}).then(function(){loadScans()})})}});

/* ---- חשבון ללקוח: סריקה מוסיפה כמות, סיכום לתשלום ---- */
Object.assign(AR,{"🧾 חשבון":"🧾 فاتورة","חשבון ללקוח":"فاتورة للزبون","סה״כ לתשלום":"المجموع للدفع","📷 סרוק מוצר":"📷 امسح منتجًا","הוספה לפי שם...":"إضافة بالاسم...","נקה חשבון":"مسح الفاتورة","החשבון ריק – סרוק מוצר או חפש לפי שם":"الفاتورة فارغة – امسح منتجًا أو ابحث بالاسم","פריטים":"أصناف","יחידות":"وحدات","מחיר ליחידה":"سعر الوحدة","כמות":"الكمية","לנקות את כל החשבון?":"مسح كل الفاتورة؟","נקה":"امسح","נוסף לחשבון: ":"أُضيف إلى الفاتورة: ","לא נמצא מוצר עם הברקוד ":"لم يُعثر على منتج بالباركود ","אין מחיר":"لا يوجد سعر"});
var BILL=[];try{BILL=JSON.parse(localStorage.getItem('pp_bill')||'[]')||[]}catch(e){BILL=[]}
function billSave(){try{localStorage.setItem('pp_bill',JSON.stringify(BILL))}catch(e){}}
function billPrice(d,vid){var o=d;if(vid){o=(d.vars||[]).filter(function(v){return v.id===vid})[0]||{}}var s=o.sale;return n(s!==''&&s!=null?s:o.price)}
function billRefresh(keep){if(view!=='bill')return;if(!keep)return showBill();var r=$('#bl-res'),sv=r?r.innerHTML:'',q=$('#bl-q').value,b=$('#bl-b').value,c=$('#bl-c').value,y=window.scrollY;showBill();$('#bl-res').innerHTML=sv;$('#bl-q').value=q;$('#bl-b').value=b;$('#bl-c').value=c;window.scrollTo(0,y)}
function billAdd(x,qty,keep){qty=qty||1;var k=x.id+'-'+(x.vid||0);for(var i=0;i<BILL.length;i++)if(BILL[i].k===k){BILL[i].q+=qty;billSave();toast(T('נוסף לחשבון: ')+BILL[i].n+' ×'+BILL[i].q);billRefresh(keep);return Promise.resolve()}
	return api(C.base+'prices/item?id='+x.id).then(function(d){var nm=d.name+(x.vid&&x.vname?' – '+x.vname:'');if(x.vid&&!x.vname){var v=(d.vars||[]).filter(function(v){return v.id===x.vid})[0];if(v)nm=d.name+' – '+v.name}
		var dq=x.vid?((d.vars||[]).filter(function(v){return v.id===x.vid})[0]||{}):d;BILL.unshift({k:k,id:x.id,vid:x.vid||0,n:nm,p:billPrice(d,x.vid),q:qty,dq:+dq.deal_q||0,dp:+dq.deal_p||0});billSave();toast(T('נוסף לחשבון: ')+nm);billRefresh(keep)}).catch(function(e){toast(e.message,true)})}
function billScan(code){api(C.base+'barcode?scan=1&code='+encodeURIComponent(code)).then(function(l){if(l.length===1)return billAdd(l[0]);if(l.length>1){var m=scanBox('<p><b>'+T('נמצאו כמה מוצרים עם הברקוד')+'</b></p>'+l.map(function(x,i){return '<button type="button" class="btn full scr" data-bp="'+i+'">'+esc(x.name)+(x.vname?' – '+esc(x.vname):'')+'</button>'}).join(''));m.onclick=function(e){var b=e.target.closest('[data-bp]');if(b){m.className='modal';billAdd(l[+b.dataset.bp]);return}if(e.target.closest('[data-x]')||e.target===m)m.className='modal'};return}
	toast(T('לא נמצא מוצר עם הברקוד ')+code,true)}).catch(function(e){toast(e.message,true)})}
function lineTot(x){if(x.p==null)return null;if(x.dq>=2&&x.dp>0&&x.q>=x.dq)return Math.floor(x.q/x.dq)*x.dp+(x.q%x.dq)*x.p;return x.p*x.q}
var BDISC={v:0,t:'%'};try{BDISC=JSON.parse(localStorage.getItem('pp_bill_disc')||'null')||BDISC}catch(e){}
var BCUST={},BCUR={};try{BCUST=JSON.parse(localStorage.getItem('pp_bill_cust')||'{}')||{};BCUR=JSON.parse(localStorage.getItem('pp_bill_cur')||'{}')||{}}catch(e){}
var BPH=BCUST.phone||'';try{if(!BPH)BPH=localStorage.getItem('pp_bill_phone')||''}catch(e){}
function bcSave(){try{localStorage.setItem('pp_bill_cust',JSON.stringify(BCUST));localStorage.setItem('pp_bill_cur',JSON.stringify(BCUR))}catch(e){}}
function bcRead(){var g=function(i){var e=$(i);return e?e.value.trim():''};if(!$('#bc-name'))return;var pu=(BCUST&&BCUST.uid&&BCUST.phone===g('#bl-ph'))?BCUST.uid:0;BCUST={uid:pu,name:g('#bc-name'),phone:g('#bl-ph'),ship:$('#bc-ship').checked,addr:g('#bc-addr'),city:g('#bc-city'),notes:g('#bc-notes'),email:g('#bc-email')};BPH=BCUST.phone;bcSave()}
function billPayload(){bcRead();return JSON.stringify({lines:BILL,disc:BDISC,cust:BCUST})}
function shipCheck(){var a=$('#bc-addr'),c=$('#bc-city');if(!a)return true;if(!a.value.trim()||!c.value.trim()){$('#bc-adr').hidden=false;(a.value.trim()?c:a).focus();toast(T('משלוח הביתה – חסרה כתובת, צריך להשלים רחוב ויישוב'),1);return false}var m=$('#modal');m.innerHTML='<div class="mbox"><p>'+T('לשלוח לכתובת:')+'<br><b>'+esc(a.value.trim()+', '+c.value.trim())+'</b>?</p><div class="mbtn"><button type="button" class="btn" data-sa="edit">'+T('עדכון כתובת')+'</button><button type="button" class="btn pri" data-sa="ok">'+T('כן, נכון')+'</button></div></div>';m.className='modal on';m.onclick=function(e){var b=e.target.closest('[data-sa]');if(!b&&e.target!==m)return;m.className='modal';if(b&&b.dataset.sa==='edit'){a.focus();a.select()}};return true}
function shipOk(){if(!BCUST.ship)return true;var a=$('#bc-addr'),c=$('#bc-city');if(a&&(!a.value.trim()||!c.value.trim())){$('#bc-adr').hidden=false;(a.value.trim()?c:a).focus();toast(T('משלוח הביתה – חסרה כתובת, צריך להשלים רחוב ויישוב'),1);return false}return true}
function billStore(){if(!BILL.length)return Promise.reject(new Error(T('החשבון ריק')));bcRead();if(!shipOk())return Promise.reject(new Error(T('חסרה כתובת למשלוח')));return api(C.base+'bills'+(BCUR.id?'/'+BCUR.id:''),{method:'POST',headers:{'Content-Type':'application/json'},body:billPayload()}).then(function(b){BCUR={id:b.id,no:b.no,url:b.url,status:b.status,earn:b.earn,earned:b.earned,pts:b.pts,stage:b.stage,stage_t:b.stage_t,np:b.np};if(b.cust)BCUST.uid=b.cust.uid||0;bcSave();return b})}
var BSTG=[['received','ההזמנה התקבלה','ההזמנה שלך התקבלה ואנחנו מתחילים לטפל בה.'],['packing','ההזמנה נארזת','ההזמנה שלך נארזת ברגעים אלה.'],['out','יצאה למשלוח','ההזמנה שלך יצאה למשלוח ובדרך אליך! זמן אספקה מהיר של 1-3 ימי עסקים.'],['done','ההזמנה סופקה','ההזמנה שלך סופקה. תודה שקנית אצלנו, שתהנו! 🐾']];
function stageBox(cur,tm,src){tm=tm||{};var ix=-1;BSTG.forEach(function(x,i){if(x[0]===cur)ix=i});return '<div class="box bl"><b>'+T('מצב המשלוח – עדכון ללקוח')+'</b><div class="stg">'+BSTG.map(function(x,i){return '<button type="button" class="'+(i<=ix?'on':'')+'" data-stg="'+x[0]+'" data-src="'+src+'">'+(i<=ix?'✓ ':'')+T(x[1])+(tm[x[0]]?'<small>'+esc(fmtT(tm[x[0]]).slice(0,11))+'</small>':'')+'</button>'}).join('')+'</div><div class="mut">'+T('לחיצה על תחנה מעדכנת אותה, שולחת מייל ללקוח (אם יש מייל) ופותחת וואטסאפ עם ההודעה.')+'</div></div>'}
function stageSet(id,k,ph,name,url,no,web,wa){var st=BSTG.filter(function(x){return x[0]===k})[0];return api(C.base+(web?'web-orders/':'bills/')+id+'/stage',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({stage:k,notify:1})}).then(function(b){toast(T(st[1])+(b.mailed?' · '+T('נשלח מייל ללקוח'):''));var np=b.np||{};if(wa===false||np.wa===false){toast(T('הלקוח ביקש לא לקבל וואטסאפ')+(b.mailed?' · '+T('נשלח מייל'):''));return b}if(ph&&ph.replace(/\D/g,'').length>=9){var t='שלום'+(name?' '+name:'')+'! עדכון על הזמנה מס׳ '+no+' מ-Pet Products:\n'+st[2]+(url?'\n\nלצפייה בהזמנה ובמצב המשלוח:\n'+url:'');location.href='https://wa.me/'+waNum(ph)+'?text='+encodeURIComponent(t)}return b})}
var BSTS={open:'פתוח',sent:'נשלח ללקוח',paid:'שולם',shipped:'נשלח משלוח',cancel:'בוטל'};
function bdSave(){try{localStorage.setItem('pp_bill_disc',JSON.stringify(BDISC))}catch(e){}}
function billTotal(){var t=0,u=0;BILL.forEach(function(x){u+=x.q;var l=lineTot(x);if(l!=null)t+=l});t=Math.round(t*100)/100;var v=+BDISC.v||0,d=v>0?(BDISC.t==='%'?t*Math.min(v,100)/100:Math.min(v,t)):0;d=Math.round(d*100)/100;return {sub:t,d:d,t:Math.round((t-d)*100)/100,u:u}}
function billText(){var s=billTotal(),L=['שלום'+(BCUST.name?' '+BCUST.name:'')+'! זה החשבון שלך מ-Pet Products'+(BCUR.no?' (חשבון מס׳ '+BCUR.no+')':'')+':',''];BILL.forEach(function(x){var l=lineTot(x);L.push('• '+x.n+' ×'+x.q+(l!=null?' – ₪'+money(Math.round(l*100)/100):''))});L.push('');if(s.d>0){L.push('סה״כ לפני הנחה: ₪'+money(s.sub));L.push('הנחה'+(BDISC.t==='%'?' ('+BDISC.v+'%)':'')+': ₪'+money(s.d))}L.push('סה״כ לתשלום: ₪'+money(s.t));if(BCUST.ship){L.push('');L.push('משלוח הביתה'+(BCUST.addr||BCUST.city?' ל: '+[BCUST.addr,BCUST.city].filter(Boolean).join(', '):'')+' – זמן אספקה מהיר של 1-3 ימי עסקים');}if(BCUR.url){L.push('');L.push('לצפייה ולהדפסה של החשבון:');L.push(BCUR.url)}if(BCUST.uid){L.push('');if(BCUR.earn!=null){L.push(BCUR.earned?'⭐ נצברו לך '+BCUR.earn+' נקודות על הרכישה. יתרת הנקודות שלך: '+BCUR.pts:'⭐ על הרכישה הזו ייצברו לך '+BCUR.earn+' נקודות. יתרת הנקודות שלך כרגע: '+BCUR.pts)}L.push('הרכישה נרשמה גם בחשבון שלך באתר. לצפייה בהזמנות ובנקודות:');L.push(C.club)}else if(C.club){L.push('');L.push('הצטרפו למועדון הלקוחות שלנו באתר – צוברים נקודות ומקבלים הטבות:');L.push(C.club)}L.push('');L.push('תודה ולהתראות! 🐾');return L.join('\n')}
function showBill(){var s=billTotal();var h='<div class="box billtop"><div class="bhd"><h3>'+T('חשבון / הזמנה')+(BCUR.no?' · '+T('מס׳')+' '+BCUR.no:'')+'</h3><button type="button" class="btn" id="bl-list">📋 '+T('חשבונות')+'</button></div>'+(BCUR.no?'<div class="mut">'+T('סטטוס')+': '+T(BSTS[BCUR.status]||'')+'</div>':'')+'<div class="billsum"><span>'+T('סה״כ לתשלום')+'</span><b>₪'+money(s.t)+'</b></div>'+(s.d>0?'<div class="mut">'+T('לפני הנחה')+' ₪'+money(s.sub)+' · '+T('הנחה')+' ₪'+money(s.d)+(BDISC.t==='%'?' ('+BDISC.v+'%)':'')+'</div>':'')+'<div class="mut">'+BILL.length+' '+T('פריטים')+' · '+s.u+' '+T('יחידות')+'</div><button type="button" class="btn pri full" id="bl-scan" style="margin-top:10px;font-size:18px;padding:14px">'+T('📷 סרוק מוצר')+'</button><div class="srow" style="margin-top:8px"><input id="bl-q" type="search" enterkeyhint="search" placeholder="'+T('הוספה לפי שם...')+'"><button type="button" class="btn" id="bl-go">'+T('חפש')+'</button></div><div class="blf"><select id="bl-b">'+billBrandOpts()+'</select><select id="bl-c">'+billCatOpts()+'</select></div><div id="bl-res"></div></div>';
	if(!BILL.length)h+='<div class="ld">'+T('החשבון ריק – סרוק מוצר או חפש לפי שם')+'</div>';
	BILL.forEach(function(x,i){h+='<div class="box bl"><div class="bln"><b>'+esc(x.n)+'</b><button type="button" class="x" data-bd="'+i+'" aria-label="'+T('הסר')+'">✕</button></div><div class="blr"><label><span>'+T('מחיר ליחידה')+'</span><input data-bpr="'+i+'" inputmode="decimal" value="'+(x.p!=null?money(x.p):'')+'" placeholder="'+T('אין מחיר')+'"></label><label><span>'+T('כמות')+'</span><div class="qbox"><button type="button" data-bm="'+i+'">−</button><input data-bq="'+i+'" inputmode="numeric" value="'+x.q+'"><button type="button" data-bpl="'+i+'">+</button></div></label><div class="blt">₪'+(x.p!=null?money(Math.round(lineTot(x)*100)/100):'—')+'</div></div>'+(x.dq>=2&&x.dp>0?'<div class="mut" style="color:#e53935;font-weight:600">'+T('מבצע ')+x.dq+T(' ב-')+money(x.dp)+' ₪'+(x.q>=x.dq?' ✓':'')+'</div>':'')+'</div>'});
	if(BILL.length)h+='<div class="box bl bldisc"><b>'+T('הנחה')+'</b><div class="bldr"><input id="bl-dv" inputmode="decimal" value="'+(+BDISC.v>0?BDISC.v:'')+'" placeholder="0"><div class="bldt"><button type="button" data-bdt="%" class="'+(BDISC.t==='%'?'on':'')+'">%</button><button type="button" data-bdt="₪" class="'+(BDISC.t!=='%'?'on':'')+'">₪</button></div>'+(s.d>0?'<button type="button" class="x" id="bl-dx" aria-label="'+T('בטל הנחה')+'">✕</button>':'')+'</div>'+(s.d>0?'<div class="mut">'+T('הנחה')+': ₪'+money(s.d)+' · '+T('לתשלום')+': ₪'+money(s.t)+'</div>':'')+'</div>';
	if(BILL.length){var cu=BCUST;h+='<div class="box bl bcust"><b>'+T('פרטי לקוח (לא חובה)')+'</b><div class="srow" style="margin-top:8px"><input id="bc-find" type="search" placeholder="'+T('🔎 לקוח קיים – חיפוש לפי שם או טלפון')+'" style="margin-top:0"><button type="button" class="btn" id="bc-go">'+T('חפש')+'</button></div><div id="bc-res"></div>'+(cu.uid?'<div class="bclink">✓ '+T('לקוח רשום באתר – הרכישה תירשם בחשבון שלו באתר. כשמסמנים "שולם" ייצברו לו נקודות ויישלח לו מייל עם ההזמנה ויתרת הנקודות (גם ב"נשלח משלוח")')+'</div>':'')+'<input id="bc-name" placeholder="'+T('שם הלקוח')+'" value="'+esc(cu.name||'')+'">'+'<input id="bl-ph" type="tel" inputmode="tel" dir="ltr" placeholder="'+T('טלפון הלקוח, למשל 050-1234567')+'" value="'+esc(BPH)+'">'+'<input id="bc-email" type="email" inputmode="email" dir="ltr" placeholder="'+T('מייל הלקוח (לא חובה – לעדכונים)')+'" value="'+esc(cu.email||'')+'">'+'<label class="bcship"><input type="checkbox" id="bc-ship"'+(cu.ship?' checked':'')+'> '+T('משלוח הביתה')+'</label>'+'<div id="bc-adr"'+(cu.ship||cu.addr||cu.city?'':' hidden')+'><input id="bc-addr" placeholder="'+T('רחוב ומספר בית')+'" value="'+esc(cu.addr||'')+'"><input id="bc-city" placeholder="'+T('יישוב')+'" value="'+esc(cu.city||'')+'"></div>'+'<textarea id="bc-notes" rows="2" placeholder="'+T('הערות (למשל: הזמנה טלפונית, שעת משלוח)')+'">'+esc(cu.notes||'')+'</textarea></div>';h+='<div class="box bl"><div class="bact"><button type="button" class="btn" id="bl-save">💾 '+T(BCUR.id?'שמור שינויים':'שמור חשבון')+'</button><button type="button" class="btn" id="bl-pdf">🖨️ '+T('הדפסה / PDF')+'</button></div><button type="button" class="btn pri full" id="bl-wa" style="margin-top:8px">'+T('שלח חשבון בוואטסאפ')+'</button><div class="bact"><button type="button" class="btn'+(BCUR.status==='paid'?' pri':'')+'" data-qst="paid">✓ '+T('שולם')+'</button><button type="button" class="btn'+(BCUR.status==='shipped'?' pri':'')+'" data-qst="shipped">🚚 '+T('נשלח משלוח')+'</button></div><div class="mut">'+T('בהודעה יופיעו מספר החשבון, המוצרים, הסה״כ, קישור לחשבון להדפסה וקישור להצטרפות למועדון הלקוחות.')+'</div></div>'}
	if(BILL.length&&BCUR.id&&BCUST.ship)h+=stageBox(BCUR.stage,BCUR.stage_t,'bl');
	if(BILL.length)h+='<button type="button" class="btn red full" id="bl-clear">'+T('נקה – חשבון חדש')+'</button>';
	$('#vw').innerHTML=h}
document.addEventListener('click',function(e){if(view!=='bill')return;var t=e.target;
	if(t.closest('#bl-scan')){scanStart();return}
	var dt=t.closest('[data-bdt]');if(dt){BDISC.t=dt.dataset.bdt;bdSave();showBill();return}
	if(t.closest('#bl-wa')){bcRead();var ph=BPH;if(BCUR.np&&BCUR.np.wa===false){toast(T('הלקוח ביקש לא לקבל הודעות בוואטסאפ – אפשר להדפיס או לשלוח במייל'),1);return}if(ph.replace(/\D/g,'').length<9){toast(T('צריך להזין מספר טלפון של הלקוח'));$('#bl-ph').focus();return}var w=window.open('about:blank','_blank');billStore().then(function(b){var go=function(){var u='https://wa.me/'+waNum(ph)+'?text='+encodeURIComponent(billText());if(w&&!window.PPApp)w.location.href=u;else{if(w)w.close();location.href=u}};if(b.status==='open')return api(C.base+'bills/'+b.id+'/status',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({status:'sent'})}).then(function(x){BCUR.status=x.status;bcSave();go()});go()}).catch(function(e){if(w)w.close();toast(e.message,1)});return}
	if(t.closest('#bc-go')){custFind();return}
	var cf=t.closest('[data-cust]');if(cf){var c=JSON.parse(cf.dataset.cust);BCUST.uid=c.uid||0;BCUST.phone=c.phone||'';$('#bc-name').value=c.name||'';$('#bl-ph').value=c.phone||'';if(c.email&&!$('#bc-email').value)$('#bc-email').value=c.email;$('#bc-addr').value=c.addr||'';$('#bc-city').value=c.city||'';if(c.addr||c.city)$('#bc-adr').hidden=false;$('#bc-res').innerHTML='';$('#bc-find').value='';bcRead();toast(T('פרטי הלקוח מולאו'));showBill();return}
	var sg=t.closest('[data-stg][data-src="bl"]');if(sg){var k=sg.dataset.stg;billStore().then(function(b){return stageSet(b.id,k,BCUST.phone,BCUST.name,b.url,b.no,false,b.np?b.np.wa:undefined)}).then(function(x){BCUR.stage=x.stage;BCUR.stage_t=x.stage_t;BCUR.status=x.status;bcSave();showBill()}).catch(function(e){toast(e.message,1)});return}
	var qs=t.closest('[data-qst]');if(qs){var stv=qs.dataset.qst;billStore().then(function(b){return api(C.base+'bills/'+b.id+'/status',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({status:stv})})}).then(function(x){BCUR.status=x.status;BCUR.earn=x.earn;BCUR.earned=x.earned;BCUR.pts=x.pts;bcSave();toast(T('חשבון מס׳ ')+x.no+' – '+T(BSTS[x.status]));showBill()}).catch(function(e){toast(e.message,1)});return}
	if(t.closest('#bl-save')){billStore().then(function(b){toast(T('נשמר – חשבון מס׳ ')+b.no);showBill()}).catch(function(e){toast(e.message,1)});return}
	if(t.closest('#bl-pdf')){billStore().then(function(b){location.href=b.url}).catch(function(e){toast(e.message,1)});return}
	if(t.closest('#bl-list')){bcRead();setView('bills');return}
	if(t.closest('#bl-dx')){BDISC.v=0;bdSave();showBill();return}
	if(t.closest('.blclose')){$('#bl-q').value='';$('#bl-b').value='';$('#bl-c').value='';$('#bl-res').innerHTML='';var fl=document.querySelector('#vw .bl');if(fl)fl.scrollIntoView({behavior:'smooth',block:'start'});return}
	if(t.closest('#bl-go')){billSearch();return}
	var r=t.closest('[data-bl]');if(r){var x=JSON.parse(r.dataset.bl);billAdd(x,1,true);r.classList.add('blok');return}
	var b;if((b=t.closest('[data-bpl]'))){BILL[+b.dataset.bpl].q++;billSave();showBill();return}
	if((b=t.closest('[data-bm]'))){var it=BILL[+b.dataset.bm];if(it.q>1){it.q--;billSave();showBill()}return}
	if((b=t.closest('[data-bd]'))){BILL.splice(+b.dataset.bd,1);billSave();showBill();return}
	if(t.closest('#bl-clear')){ask(T('לנקות ולהתחיל חשבון חדש? (חשבון שנשמר נשאר ברשימת החשבונות)'),T('חשבון חדש'),1).then(function(ok){if(ok){BILL=[];billSave();BDISC={v:0,t:'%'};bdSave();BPH='';BCUST={};BCUR={};bcSave();try{localStorage.removeItem('pp_bill_phone')}catch(e){}showBill()}})}});
document.addEventListener('change',function(e){if(view!=='bill')return;var t=e.target;
	if(t.dataset.bq!=null){var q=parseInt(t.value,10);BILL[+t.dataset.bq].q=q>0?q:1;billSave();showBill();return}
	if(t.dataset.bpr!=null){var p=t.value.trim();BILL[+t.dataset.bpr].p=p===''?null:+p;billSave();showBill();return}
	if(t.id==='bc-ship'){$('#bc-adr').hidden=!t.checked&&!$('#bc-addr').value&&!$('#bc-city').value;bcRead();if(t.checked)shipCheck();return}
	if(t.id==='bl-ph'&&t.value.replace(/\D/g,'').length>=9&&!$('#bc-name').value.trim()){bcRead();api(C.base+'bill-customers?s='+encodeURIComponent(t.value.replace(/\D/g,''))).then(function(l){if(l.length===1){var c=l[0];BCUST.uid=c.uid||0;BCUST.phone=$('#bl-ph').value.trim();$('#bc-name').value=c.name||'';if(!$('#bc-addr').value)$('#bc-addr').value=c.addr||'';if(!$('#bc-city').value)$('#bc-city').value=c.city||'';if(c.addr||c.city)$('#bc-adr').hidden=false;var keep=BCUST.uid;bcRead();if(c.uid&&keep){BCUST.uid=keep;bcSave()}toast(T('זוהה לקוח קיים: ')+(c.name||''));showBill()}}).catch(function(){});return}
	if(t.closest&&t.closest('.bcust')){bcRead();return}
	if(t.id==='bl-dv'){var v=parseFloat(t.value.replace(',','.'));BDISC.v=v>0?v:0;bdSave();showBill()}});
document.addEventListener('keydown',function(e){if(view==='bill'&&e.target.id==='bl-q'&&e.key==='Enter')billSearch();if(view==='bill'&&e.target.id==='bc-find'&&e.key==='Enter'){e.preventDefault();custFind()}});
function custFind(){var q=$('#bc-find').value.trim(),r=$('#bc-res');if(q.length<2){toast(T('צריך לפחות 2 תווים'));return}r.innerHTML='<div class="mut">'+T('מחפש...')+'</div>';api(C.base+'bill-customers?s='+encodeURIComponent(q)).then(function(l){r.innerHTML=l.length?l.map(function(c){return '<button type="button" class="btn full scr bcrow" data-cust=\''+esc(JSON.stringify(c))+'\'><b>'+esc(c.name||'—')+'</b>'+(c.phone?' · <span dir="ltr">'+esc(c.phone)+'</span>':'')+'<small>'+esc([c.addr,c.city].filter(Boolean).join(', '))+(c.src==='site'?' · '+T('רשום באתר'):' · '+T('מחשבון מס׳')+' '+c.no)+'</small></button>'}).join(''):'<div class="mut">'+T('לא נמצא לקוח – אפשר למלא את הפרטים ידנית')+'</div>'}).catch(function(e){r.innerHTML='<div class="mut">'+esc(e.message)+'</div>'})}

/* ---------- רשימת חשבונות: היסטוריה, סטטוס, הדפסה, אקסל לגיבוי ---------- */
var BLS={s:'',st:''};
function loadBills(){var h='<div class="box"><div class="bseg"><button type="button" class="'+(BLS.web?'':'on')+'" data-seg="0">'+T('חשבונות החנות')+'</button><button type="button" class="'+(BLS.web?'on':'')+'" data-seg="1">'+T('הזמנות מהאתר')+'</button></div><div class="bhd"><h3>'+T(BLS.web?'הזמנות מהאתר':'חשבונות')+'</h3><button type="button" class="btn" id="bs-back">🧾 '+T('לחשבון')+'</button></div><div class="srow" style="margin-top:6px"><input id="bs-q" type="search" placeholder="'+T('חיפוש לפי מספר, שם או טלפון')+'" value="'+esc(BLS.s)+'"><button type="button" class="btn" id="bs-go">'+T('חפש')+'</button></div><select id="bs-st" class="bsst"><option value="">'+T('כל הסטטוסים')+'</option>'+(BLS.web?Object.keys(WEBST).map(function(k){return '<option value="'+k+'"'+(BLS.wst===k?' selected':'')+'>'+T(WEBST[k])+'</option>'}).join(''):Object.keys(BSTS).map(function(k){return '<option value="'+k+'"'+(BLS.st===k?' selected':'')+'>'+T(BSTS[k])+'</option>'}).join(''))+'</select>'+(BLS.web?'':'<button type="button" class="btn full" id="bs-xls" style="margin-top:8px">⬇️ '+T('הורדת אקסל (גיבוי כל החשבונות)')+'</button>')+'</div><div id="bs-l"><div class="ld">'+T('טוען...')+'</div></div>';$('#vw').innerHTML=h;billsFetch(1)}
var WEBST={pending:'ממתין לתשלום',processing:'בטיפול','on-hold':'בהמתנה',completed:'הושלמה',cancelled:'בוטלה'};var WO={};
function webFetch(pg){var qp=new URLSearchParams({page:pg});if(BLS.s)qp.set('s',BLS.s);if(BLS.wst)qp.set('status',BLS.wst);api(C.base+'web-orders?'+qp).then(function(d){if(view!=='bills'||!BLS.web)return;var el=$('#bs-l');var h=d.items.map(function(o){WO[o.id]=o;var sg=(BSTG.filter(function(x){return x[0]===o.stage})[0]||[0,''])[1];return '<div class="box bl brow" data-wo="'+o.id+'"><div class="bln"><b>'+T('הזמנה')+' #'+esc(o.no)+'</b><b>₪'+money(o.total)+'</b></div><div class="mut">'+esc(fmtT(o.created))+(o.name?' · '+esc(o.name):'')+(o.phone?' · <span dir="ltr">'+esc(o.phone)+'</span>':'')+(o.city?' · '+esc(o.city):'')+'</div><span class="tg'+(o.status==='cancelled'?' dr':'')+'">'+esc(o.status_l)+'</span>'+(sg&&o.status!=='cancelled'?' <span class="tg">🚚 '+T(sg)+'</span>':'')+'</div>'}).join('');if(pg===1)el.innerHTML=h||'<div class="ld">'+T('אין הזמנות')+'</div>';else el.insertAdjacentHTML('beforeend',h);var mb=el.querySelector('.bsmore');if(mb)mb.remove();if(pg<(d.pages||1))el.insertAdjacentHTML('beforeend','<button type="button" class="btn full bsmore" data-pg="'+(pg+1)+'">'+T('טען עוד')+'</button>')}).catch(function(e){$('#bs-l').innerHTML='<div class="ld">'+esc(e.message)+'</div>'})}
function webOpen(id){var o=WO[id];if(!o)return;var m=$('#modal');m.innerHTML='<div class="mbox bdet"><h3>'+T('הזמנה')+' #'+esc(o.no)+' · ₪'+money(o.total)+'</h3><div class="mut">'+esc(fmtT(o.created))+' · '+esc(o.status_l)+(o.pay?' · '+esc(o.pay):'')+'</div><div class="mut">'+[o.name,o.phone,o.email,[o.addr,o.city].filter(Boolean).join(', ')].filter(Boolean).map(esc).join(' · ')+'</div>'+(o.note?'<div class="mut">'+esc(o.note)+'</div>':'')+(o.np&&(!o.np.wa||!o.np.email)?'<div class="mut" style="color:#b42318">'+T('הלקוח ביקש לא לקבל:')+' '+[!o.np.wa?T('וואטסאפ'):'',!o.np.email?T('מייל'):''].filter(Boolean).join(', ')+'</div>':'')+'<div class="blines">'+o.items.map(function(x){return '<div>'+esc(x)+'</div>'}).join('')+'</div>'+(o.status!=='cancelled'?stageBox(o.stage,o.stage_t,'wo'):'')+'<button type="button" class="btn full" data-a="0" style="margin-top:8px">'+T('סגור')+'</button></div>';m.className='modal on';m.onclick=function(e){var t=e.target;if(t===m||t.closest('[data-a]')){m.className='modal';return}var sg=t.closest('[data-stg][data-src="wo"]');if(sg){stageSet(o.id,sg.dataset.stg,o.phone,o.name,'',o.no,true,o.np&&o.np.wa).then(function(x){WO[x.id]=x;webOpen(x.id);webFetch(1)}).catch(function(e){toast(e.message,1)})}}}
function billsFetch(pg){if(BLS.web)return webFetch(pg);var qp=new URLSearchParams({page:pg,per_page:30});if(BLS.s)qp.set('s',BLS.s);if(BLS.st)qp.set('status',BLS.st);api(C.base+'bills?'+qp).then(function(d){if(view!=='bills')return;var el=$('#bs-l');var h=d.items.map(function(b){var c=b.cust||{};return '<div class="box bl brow" data-bo="'+b.id+'"><div class="bln"><b>'+T('חשבון מס׳')+' '+b.no+'</b><b>₪'+money(b.t)+'</b></div><div class="mut">'+esc(fmtT(b.created))+(c.name?' · '+esc(c.name):'')+(c.phone?' · <span dir="ltr">'+esc(c.phone)+'</span>':'')+(c.ship?' · 🚚'+(b.stage?' '+T((BSTG.filter(function(x){return x[0]===b.stage})[0]||[0,''])[1]):''):'')+'</div><div class="mut">'+T('נפתח ע״י')+' '+esc(b.user||'—')+(b.luser&&b.luser!==b.user?' · '+T('עודכן לאחרונה ע״י')+' '+esc(b.luser):'')+'</div><span class="tg'+(b.status==='cancel'?' dr':'')+'">'+T(BSTS[b.status]||b.status)+'</span></div>'}).join('');if(pg===1)el.innerHTML=h||'<div class="ld">'+T('אין חשבונות שמורים עדיין')+'</div>';else el.insertAdjacentHTML('beforeend',h);var mb=el.querySelector('.bsmore');if(mb)mb.remove();if(pg<(d.pages||1))el.insertAdjacentHTML('beforeend','<button type="button" class="btn full bsmore" data-pg="'+(pg+1)+'">'+T('טען עוד')+' ('+d.total+')</button>')}).catch(function(e){$('#bs-l').innerHTML='<div class="ld">'+esc(e.message)+'</div>'})}
function billOpen(id){var m=$('#modal');api(C.base+'bills/'+id).then(function(b){var c=b.cust||{};var h='<div class="mbox bdet"><h3>'+T('חשבון מס׳')+' '+b.no+' · ₪'+money(b.t)+'</h3><div class="mut">'+esc(fmtT(b.created))+' · '+T('נפתח ע״י')+' '+esc(b.user||'—')+(b.luser&&b.luser!==b.user?' · '+T('עודכן לאחרונה ע״י')+' '+esc(b.luser):'')+'</div>'+(c.name||c.phone||c.addr?'<div class="mut">'+[c.name,c.phone,[c.addr,c.city].filter(Boolean).join(', ')].filter(Boolean).map(esc).join(' · ')+(c.ship?' · 🚚 '+T('משלוח'):'')+'</div>':'')+(c.notes?'<div class="mut">'+esc(c.notes)+'</div>':'')+'<div class="blines">'+(b.lines||[]).map(function(l){return '<div>'+esc(l.n)+' ×'+l.q+(l.p!=null?' · ₪'+money(l.p):'')+'</div>'}).join('')+'</div>'+(b.d>0?'<div class="mut">'+T('הנחה')+' ₪'+money(b.d)+'</div>':'')+(c.ship?stageBox(b.stage,b.stage_t,'md'):'')+'<b>'+T('סטטוס')+'</b><div class="bsts">'+Object.keys(BSTS).map(function(k){return '<button type="button" class="btn'+(b.status===k?' pri':'')+'" data-bst="'+k+'" data-bid="'+b.id+'">'+T(BSTS[k])+'</button>'}).join('')+'</div><div class="bact"><button type="button" class="btn" data-bedit="'+b.id+'">✏️ '+T('פתח בחשבון')+'</button><a class="btn" href="'+esc(b.url)+'">🖨️ '+T('הדפסה / PDF')+'</a></div><details><summary>'+T('היסטוריה')+'</summary>'+(b.hist||[]).slice().reverse().map(function(x){return '<div class="mut">'+esc(fmtT(x.t))+' · '+esc(x.u||'')+' · '+esc(x.x)+'</div>'}).join('')+'</details><button type="button" class="btn full" data-a="0" style="margin-top:8px">'+T('סגור')+'</button></div>';m.innerHTML=h;m.className='modal on';m.onclick=function(e){var t=e.target;if(t===m||t.closest('[data-a]')){m.className='modal';return}var sm=t.closest('[data-stg][data-src="md"]');if(sm){stageSet(b.id,sm.dataset.stg,c.phone,c.name,b.url,b.no,false,b.np?b.np.wa:undefined).then(function(x){if(BCUR.id===x.id){BCUR.stage=x.stage;BCUR.stage_t=x.stage_t;BCUR.status=x.status;bcSave()}billOpen(x.id);billsFetch(1)}).catch(function(e){toast(e.message,1)});return}var s=t.closest('[data-bst]');if(s){api(C.base+'bills/'+s.dataset.bid+'/status',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({status:s.dataset.bst})}).then(function(x){if(BCUR.id===x.id){BCUR.status=x.status;bcSave()}toast(T('סטטוס עודכן'));billOpen(x.id);billsFetch(1)}).catch(function(e){toast(e.message,1)});return}var ed=t.closest('[data-bedit]');if(ed){var go=function(){BILL=b.lines||[];BDISC=b.disc||{v:0,t:'%'};BCUST=b.cust||{};BPH=BCUST.phone||'';BCUR={id:b.id,no:b.no,url:b.url,status:b.status,earn:b.earn,earned:b.earned,pts:b.pts,stage:b.stage,stage_t:b.stage_t};billSave();bdSave();bcSave();m.className='modal';setView('bill')};if(BILL.length&&BCUR.id!==b.id)ask(T('בחשבון הפתוח יש מוצרים שלא נשמרו כחשבון זה. להחליף?'),T('החלף'),1).then(function(ok){if(ok)go()});else go()}}}).catch(function(e){toast(e.message,1)})}
document.addEventListener('click',function(e){if(view!=='bills')return;var t=e.target;
	if(t.closest('#bs-back')){setView('bill');return}
	if(t.closest('#bs-go')){BLS.s=$('#bs-q').value.trim();billsFetch(1);return}
	var mb=t.closest('.bsmore');if(mb){billsFetch(+mb.dataset.pg);return}
	var r=t.closest('[data-bo]');if(r){billOpen(+r.dataset.bo);return}
	var wo=t.closest('[data-wo]');if(wo){webOpen(+wo.dataset.wo);return}
	var sgm=t.closest('[data-seg]');if(sgm){BLS.web=sgm.dataset.seg==='1';BLS.s='';loadBills();return}
	if(t.closest('#bs-xls')){billsXls();return}});
document.addEventListener('change',function(e){if(view==='bills'&&e.target.id==='bs-st'){if(BLS.web)BLS.wst=e.target.value;else BLS.st=e.target.value;billsFetch(1)}});
document.addEventListener('keydown',function(e){if(view==='bills'&&e.target.id==='bs-q'&&e.key==='Enter'){BLS.s=e.target.value.trim();billsFetch(1)}});
function loadXlsLib(){return window.ExcelJS?Promise.resolve():new Promise(function(res,rej){var sc=document.createElement('script');sc.src='https://cdn.jsdelivr.net/npm/exceljs@4.4.0/dist/exceljs.min.js';sc.onload=res;sc.onerror=function(){rej(new Error(T('טעינת רכיב האקסל נכשלה')))};document.head.appendChild(sc)})}
function billsXls(){toast(T('מכין קובץ...'));var all=[];var pull=function(pg){return api(C.base+'bills?page='+pg+'&per_page=100').then(function(d){all=all.concat(d.items);return pg<(d.pages||1)?pull(pg+1):all})};
	Promise.all([loadXlsLib(),pull(1)]).then(function(){var wb=new ExcelJS.Workbook();var s1=wb.addWorksheet('חשבונות',{views:[{rightToLeft:true}]});s1.columns=[{header:'מס׳ חשבון',key:'no',width:11},{header:'תאריך',key:'dt',width:17},{header:'סטטוס',key:'st',width:13},{header:'לקוח',key:'nm',width:20},{header:'טלפון',key:'ph',width:15},{header:'משלוח',key:'sh',width:8},{header:'כתובת',key:'ad',width:26},{header:'יישוב',key:'ct',width:14},{header:'הערות',key:'nt',width:26},{header:'סה״כ לפני הנחה',key:'sub',width:14},{header:'הנחה',key:'d',width:10},{header:'סה״כ לתשלום',key:'t',width:13},{header:'נפתח על ידי',key:'u',width:14},{header:'עודכן לאחרונה על ידי',key:'lu',width:16}];
		var s2=wb.addWorksheet('שורות',{views:[{rightToLeft:true}]});s2.columns=[{header:'מס׳ חשבון',key:'no',width:11},{header:'תאריך',key:'dt',width:17},{header:'מוצר',key:'n',width:44},{header:'מחיר ליחידה',key:'p',width:12},{header:'כמות',key:'q',width:8},{header:'מבצע',key:'dl',width:12},{header:'סה״כ שורה',key:'lt',width:12}];
		all.forEach(function(b){var c=b.cust||{};s1.addRow({no:b.no,dt:b.created,st:BSTS[b.status]||b.status,nm:c.name||'',ph:c.phone||'',sh:c.ship?'כן':'',ad:c.addr||'',ct:c.city||'',nt:c.notes||'',sub:b.sub,d:b.d,t:b.t,u:b.user||'',lu:b.luser||''});(b.lines||[]).forEach(function(l){var lt=lineTot(l);s2.addRow({no:b.no,dt:b.created,n:l.n,p:l.p,q:l.q,dl:l.dq>=2&&l.dp>0?l.dq+' ב-'+l.dp:'',lt:lt==null?null:Math.round(lt*100)/100})})});
		[s1,s2].forEach(function(w){w.getRow(1).font={bold:true,color:{argb:'FFFFFFFF'}};w.getRow(1).fill={type:'pattern',pattern:'solid',fgColor:{argb:'FF1F6B4F'}}});
		var tr=s1.addRow({no:'סה״כ',t:{formula:'SUM(L2:L'+(all.length+1)+')'}});tr.font={bold:true};
		return wb.xlsx.writeBuffer()}).then(function(buf){var d=new Date(),nm='חשבונות Pet Products '+d.getFullYear()+'-'+('0'+(d.getMonth()+1)).slice(-2)+'-'+('0'+d.getDate()).slice(-2)+'.xlsx',mime='application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
		if(window.PPApp&&PPApp.saveFile){var u8=new Uint8Array(buf),bin='';for(var i=0;i<u8.length;i+=8192)bin+=String.fromCharCode.apply(null,u8.subarray(i,i+8192));PPApp.saveFile(nm,mime,btoa(bin));return}
		var a=document.createElement('a');a.href=URL.createObjectURL(new Blob([buf],{type:mime}));a.download=nm;document.body.appendChild(a);a.click();setTimeout(function(){URL.revokeObjectURL(a.href);a.remove()},2000);toast(T('הקובץ ירד'))}).catch(function(e){toast(e.message,1)})}
var BLP=1;
function billBrandOpts(){return '<option value="">'+T('כל המותגים')+'</option>'+C.bl.filter(function(b){return b[3]>0}).sort(byName).map(function(b){return '<option value="'+b[0]+'">'+esc(b[1])+' ('+b[3]+')</option>'}).join('')}
function billCatOpts(){var h='<option value="">'+T('כל הקטגוריות')+'</option>';(function add(par,dep){(kids[par]||[]).slice().sort(byName).forEach(function(c){if(c[3]>0){h+='<option value="'+c[0]+'">'+Array(dep+1).join('— ')+esc(T(c[1]))+' ('+c[3]+')</option>';add(c[0],dep+1)}})})(0,0);return h}
function billSearch(more){var q=$('#bl-q').value.trim(),b=$('#bl-b').value,c=$('#bl-c').value;if(!q&&!b&&!c){$('#bl-res').innerHTML='';return}if(!more)BLP=1;var res=$('#bl-res');var mb=res.querySelector('.blmore');if(mb)mb.remove();if(!more)res.innerHTML='<div class="mut">'+T('טוען...')+'</div>';
	var qp=new URLSearchParams({page:BLP,per_page:30,status:'publish'});if(q)qp.set('s',q);if(b)qp.set('brand',b);if(c)qp.set('cat',c);
	api(C.rest+'?'+qp).then(function(d){var h='';d.items.forEach(function(p){var img=p.img?'<img src="'+esc(p.img)+'" alt="">':'';if(p.type==='variable')(p.vars||[]).forEach(function(v){h+='<button type="button" class="btn full scr blp" data-bl=\''+esc(JSON.stringify({id:p.id,vid:v.id,vname:v.name}))+'\'>'+img+'<span>'+esc(p.name)+' – '+esc(v.name||'')+(v.price!==''&&v.price!=null?' · ₪'+money(v.price):'')+'</span></button>'});else h+='<button type="button" class="btn full scr blp" data-bl=\''+esc(JSON.stringify({id:p.id,vid:0}))+'\'>'+img+'<span>'+esc(p.name)+(p.price!==''&&p.price!=null?' · ₪'+money(p.price):'')+'</span></button>'});
		var cb='<button type="button" class="btn full blclose">✕ '+T('סיימתי – סגור את הרשימה')+'</button>';if(!more)res.innerHTML=cb;else{var ob=res.querySelector('.blclose:last-child');if(ob&&res.children.length>1)ob.remove()}res.insertAdjacentHTML('beforeend',h||(more?'':T('<div class="ld">לא נמצאו מוצרים</div>')));if(BLP<(d.pages||1))res.insertAdjacentHTML('beforeend','<button type="button" class="btn full blmore">'+T('טען עוד')+' ('+d.total+')</button>');if(h)res.insertAdjacentHTML('beforeend',cb)}).catch(function(e){res.innerHTML='<div class="mut">'+esc(e.message)+'</div>'})}
document.addEventListener('change',function(e){if(view==='bill'&&(e.target.id==='bl-b'||e.target.id==='bl-c'))billSearch()});
document.addEventListener('click',function(e){if(view==='bill'&&e.target.closest('.blmore')){BLP++;billSearch(true)}});
$('#bt-bill').onclick=function(){if(document.body.classList.contains('on-det'))back();if(view==='list')history.pushState({v:1},'',location.pathname+location.search+'#bill');setView('bill')};
$('#bt-bill').textContent=T('🧾 חשבון / הזמנה');
/* ---- ספקים והזמנות לספקים ---- */
Object.assign(AR,{"ספקים":"الموردون"});
var SUPS=null;function supLoad(){return api(C.base+'suppliers').then(function(l){SUPS=l;return l})}
function supName(id){if(!SUPS)return '';for(var i=0;i<SUPS.length;i++)if(SUPS[i].id===id)return SUPS[i].name;return ''}
function waNum(p){p=String(p||'').replace(/[^\d+]/g,'');if(p.indexOf('+')===0)return p.slice(1);if(/^0(59|56)/.test(p))return '970'+p.slice(1);if(p.indexOf('0')===0)return '972'+p.slice(1);return p}
function supForm(s){s=s||{};var m=scanBox('<p><b>'+T(s.id?'עריכת ספק':'ספק חדש')+'</b></p><div class="fg">'+fld(T('שם הספק / החברה'),'<input id="sf-name" value="'+esc(s.name||'')+'">',1)+fld(T('איש קשר / סוכן'),'<input id="sf-contact" value="'+esc(s.contact||'')+'">')+fld(T('טלפון / וואטסאפ'),'<input id="sf-phone" inputmode="tel" dir="ltr" value="'+esc(s.phone||'')+'">')+fld(T('מייל'),'<input id="sf-email" inputmode="email" dir="ltr" value="'+esc(s.email||'')+'">',1)+fld(T('הערות (ימי אספקה, מינימום הזמנה...)'),'<textarea id="sf-notes" rows="2">'+esc(s.notes||'')+'</textarea>',1)+'</div><button type="button" class="btn pri full" id="sf-save">'+T('שמירה')+'</button>'+(s.id?'<button type="button" class="btn red full" id="sf-del" style="margin-top:6px">'+T('מחיקת הספק')+'</button>':''));
	m.onclick=function(e){if(e.target.closest('#sf-save')){api(C.base+'suppliers',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({op:'save',id:s.id||'',name:$('#sf-name').value,contact:$('#sf-contact').value,phone:$('#sf-phone').value,email:$('#sf-email').value,notes:$('#sf-notes').value})}).then(function(l){SUPS=l;m.className='modal';toast(T('נשמר ✓'));if(view==='sup')loadSup();if(D)rerender()}).catch(function(er){toast(er.message,true)});return}
		if(e.target.closest('#sf-del')){ask(T('למחוק את הספק? המוצרים שלו יישארו בלי ספק.'),T('מחק'),1).then(function(ok){if(!ok)return;api(C.base+'suppliers',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({op:'del',id:s.id})}).then(function(l){SUPS=l;m.className='modal';if(view==='sup')loadSup()})});return}
		if(e.target.closest('[data-x]')||e.target===m)m.className='modal'}}
var RO=[];
function loadSup(){$('#vw').innerHTML=T('<div class="ld">טוען...</div>');Promise.all([supLoad(),api(C.base+'reorder'),api(C.base+'po')]).then(function(r){if(view!=='sup')return;RO=r[1];var po=r[2];var h='<div class="box"><h3>'+T('להזמין עכשיו')+'</h3><div class="mut" style="margin-top:0">'+T('מוצרים שהמלאי שלהם הגיע ל"מלאי מינימום" שהוגדר במוצר. בודקים את הכמויות, לוחצים "הכנת הזמנה", ושולחים לספק בוואטסאפ או במייל – רק אחרי אישורך.')+'</div></div>';
	if(!RO.length)h+=T('<div class="ld">אין כרגע מוצרים להזמנה. מגדירים "מלאי מינימום" ו"ספק" בדף המוצר.</div>');
	RO.forEach(function(g,gi){var sn=g.sup?g.sup.name:T('בלי ספק');h+='<div class="box"><h3>'+esc(sn)+(g.sup&&g.sup.contact?' <small class="mut">· '+esc(g.sup.contact)+'</small>':'')+'</h3>';
		g.items.forEach(function(x,ii){h+='<div class="rol"><div><a href="#" data-open="'+x.id+'">'+esc(x.name)+'</a><div class="mut">'+T('במלאי')+': '+x.qty+' · '+T('מינימום')+': '+x.min+(x.cost!=null?' · ₪'+money(x.cost)+' '+T('ליח׳'):'')+'</div></div><label><span>'+T('להזמין')+'</span><input data-roq="'+gi+'-'+ii+'" inputmode="numeric" value="'+x.oq+'"></label></div>'});
		h+=(g.sup?'<button type="button" class="btn pri full" data-ropo="'+gi+'">'+T('הכנת הזמנה ל-')+esc(sn)+'</button>':'<div class="mut">'+T('כדי להזמין – קבע ספק במוצרים האלה.')+'</div>')+'</div>'});
	h+='<div class="box"><h3>'+T('ספקים')+'</h3>'+(SUPS.length?SUPS.map(function(s){return '<div class="rol"><div><b>'+esc(s.name)+'</b><div class="mut">'+esc([s.contact,s.phone,s.email].filter(Boolean).join(' · '))+'</div>'+(s.notes?'<div class="mut">'+esc(s.notes)+'</div>':'')+'<div class="chips" style="margin-top:4px">'+((s.brands||[]).map(function(b){return '<span class="tg">'+esc(brandNm(b))+'</span>'}).join('')||'<span class="mut">'+T('עוד לא שויכו מותגים')+'</span>')+'</div></div><div class="sbtn"><button type="button" class="btn pri" data-sbr="'+esc(s.id)+'">'+T('מותגים')+'</button><button type="button" class="btn" data-sedit="'+esc(s.id)+'">'+T('עריכה')+'</button></div></div>'}).join(''):'<div class="mut">'+T('עוד אין ספקים')+'</div>')+'<button type="button" class="btn pri full" id="s-add" style="margin-top:8px">+ '+T('ספק חדש')+'</button></div>';
	if(po.length)h+='<div class="box"><h3>'+T('הזמנות שנשלחו')+'</h3>'+po.slice(0,30).map(function(o){return '<div class="hr"><div class="hm">#'+o.n+' · '+esc(fmtT(o.t))+(o.u?' · '+esc(o.u):'')+' · '+esc(o.via==='wa'?'WhatsApp':(o.via==='mail'?T('מייל'):T('הועתק')))+'</div><b>'+esc(o.sname)+'</b><div class="mut">'+o.items.map(function(i){return esc(i.name)+' ×'+i.q}).join(' · ')+(o.total?' · ₪'+money(o.total):'')+'</div></div>'}).join('')+'</div>';
	$('#vw').innerHTML=h}).catch(function(e){$('#vw').innerHTML='<div class="ld">'+esc(e.message)+'</div>'})}
function poText(g,lines,total){var s=g.sup;var d=new Date();var t=T('שלום')+(s.contact?' '+s.contact:'')+',\n'+T('הזמנה מ-Pet Products')+' ('+d.getDate()+'.'+(d.getMonth()+1)+'.'+d.getFullYear()+'):\n\n';
	lines.forEach(function(x,i){t+=(i+1)+'. '+x.name+(x.gtin||x.sku?' ('+(x.gtin||x.sku)+')':'')+' – '+T('כמות')+' '+x.q+(x.cost!=null?' × ₪'+money(x.cost)+' = ₪'+money(Math.round(x.cost*x.q*100)/100):'')+'\n'});
	if(total)t+='\n'+T('סה״כ לפי מחירי קנייה')+': ₪'+money(total)+'\n';return t+'\n'+T('תודה')+',\nPet Products'}
function poPrep(gi){var g=RO[gi];var lines=[];g.items.forEach(function(x,ii){var inp=document.querySelector('[data-roq="'+gi+'-'+ii+'"]');var q=parseInt(inp&&inp.value,10);if(q>0)lines.push(Object.assign({},x,{q:q}))});if(!lines.length){toast(T('אין כמויות להזמנה'),true);return}
	var total=0,hasC=true;lines.forEach(function(x){if(x.cost==null)hasC=false;else total+=x.cost*x.q});total=Math.round(total*100)/100;var txt=poText(g,lines,total);
	var m=scanBox('<p><b>'+T('הזמנה ל-')+esc(g.sup.name)+'</b></p><div class="mut">'+T('בדוק את ההזמנה. אפשר לערוך את הטקסט לפני השליחה. ההזמנה נשלחת רק כשתלחץ על אחד הכפתורים.')+'</div><textarea id="po-t" rows="12" style="width:100%;margin-top:8px;font-size:15px">'+esc(txt)+'</textarea>'+(hasC?'':'<div class="mut scadd">'+T('לחלק מהמוצרים אין מחיר קנייה – הם בהזמנה בלי מחיר.')+'</div>')+(g.sup.phone?'<button type="button" class="btn pri full" data-pov="wa">'+T('שליחה בוואטסאפ ל-')+esc(g.sup.phone)+'</button>':'')+(g.sup.email?'<button type="button" class="btn full" data-pov="mail" style="margin-top:6px">'+T('שליחה במייל ל-')+esc(g.sup.email)+'</button>':'')+'<button type="button" class="btn full" data-pov="copy" style="margin-top:6px">'+T('העתקת הטקסט')+'</button>');
	m.onclick=function(e){var b=e.target.closest('[data-pov]');if(b){var via=b.dataset.pov,t=$('#po-t').value;
			var rec=function(){api(C.base+'po',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({sup:g.sup.id,via:via,total:total,items:lines.map(function(x){return {name:x.name,q:x.q,c:x.cost}})})}).catch(function(){})};
			if(via==='copy'){var ta=$('#po-t');ta.select();try{document.execCommand('copy');toast(T('הועתק ✓'))}catch(er){}rec();return}
			rec();m.className='modal';if(via==='wa')location.href='https://wa.me/'+waNum(g.sup.phone)+'?text='+encodeURIComponent(t);else location.href='mailto:'+g.sup.email+'?subject='+encodeURIComponent(T('הזמנה מ-Pet Products'))+'&body='+encodeURIComponent(t);return}
		if(e.target.closest('[data-x]')||e.target===m)m.className='modal'}}
document.addEventListener('click',function(e){if(view!=='sup')return;var t=e.target;if(t.closest('#s-add')){supForm();return}var b=t.closest('[data-sedit]');if(b){var s=(SUPS||[]).filter(function(x){return x.id===b.dataset.sedit})[0];supForm(s);return}b=t.closest('[data-ropo]');if(b){poPrep(+b.dataset.ropo)}});
supLoad().catch(function(){});
function brandNm(id){for(var i=0;i<C.bl.length;i++)if(+C.bl[i][0]===+id)return C.bl[i][1];return '#'+id}
function supBrands(sid){var s=(SUPS||[]).filter(function(x){return x.id===sid})[0];if(!s)return;var sel=(s.brands||[]).map(Number);
	var other={};(SUPS||[]).forEach(function(x){if(x.id!==sid)(x.brands||[]).forEach(function(b){other[b]=x.name})});
	var draw=function(){var q=($('#sb-q')&&$('#sb-q').value||'').trim().toLowerCase();var chips=sel.map(function(b){return '<span class="tg bch">'+esc(brandNm(b))+' <button type="button" data-sbx="'+b+'" aria-label="'+T('הסר')+'">✕</button></span>'}).join('')||'<span class="mut">'+T('עוד לא נבחרו מותגים')+'</span>';
		var list=C.bl.slice().sort(byName).filter(function(b){return sel.indexOf(+b[0])<0&&(!q||smatch(b[1],q))}).slice(0,80).map(function(b){return '<button type="button" class="btn full scr" data-sba="'+b[0]+'">+ '+esc(b[1])+' <span class="mut">('+b[5]+' '+T('מוצרים')+(other[b[0]]?' · '+T('אצל ')+esc(other[b[0]]):'')+')</span></button>'}).join('');
		$('#sb-ch').innerHTML=chips;$('#sb-l').innerHTML=list||'<div class="mut">'+T('לא נמצא')+'</div>'};
	var m=scanBox('<p><b>'+T('המותגים של ')+esc(s.name)+'</b></p><div class="mut">'+T('בחר את המותגים שהספק הזה מספק. מוצרים של המותגים האלה ישויכו אליו להזמנות (אלא אם נקבע במוצר ספק אחר).')+'</div><div class="chips" id="sb-ch" style="margin:8px 0"></div><button type="button" class="btn pri full" id="sb-save">'+T('שמירה')+'</button><div class="srow" style="margin-top:10px"><input id="sb-q" type="search" placeholder="'+T('חיפוש מותג...')+'"></div><div id="sb-l"></div>');
	draw();$('#sb-q').oninput=draw;
	m.onclick=function(e){var a=e.target.closest('[data-sba]');if(a){sel.push(+a.dataset.sba);draw();return}var x=e.target.closest('[data-sbx]');if(x){sel=sel.filter(function(b){return b!==+x.dataset.sbx});draw();return}
		if(e.target.closest('#sb-save')){api(C.base+'suppliers',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({op:'brands',id:sid,brands:sel})}).then(function(l){SUPS=l;m.className='modal';toast(T('נשמר ✓'));loadSup()}).catch(function(er){toast(er.message,true)});return}
		if(e.target.closest('[data-x]')||e.target===m)m.className='modal'}}
document.addEventListener('click',function(e){if(view!=='sup')return;var b=e.target.closest('[data-sbr]');if(b)supBrands(b.dataset.sbr)});

/* מונה "מוצרים חדשים מסריקה" על הלשונית – מתעדכן כל דקה */
function scanBadge(){api(C.base+'scan-queue').then(function(l){var n=l.filter(function(e){return e.st==='added'&&e.status!=='publish'}).length;var b=document.querySelector('#tabs [data-v="scans"]');if(b)b.innerHTML=esc(T('סריקות'))+(n?' <span class="sqn">'+n+'</span>':'')}).catch(function(){})}
scanBadge();setInterval(function(){if(!document.hidden)scanBadge()},60000);

reset();
})();
</script>
</body></html>
<?php
}

/* ---------- חשבונות ללקוח: שמירה, מספור, היסטוריה, הדפסה ---------- */
add_action( 'init', function () {
	register_post_type( 'pp_bill', array( 'public' => false, 'show_ui' => false, 'label' => 'חשבונות', 'supports' => array( 'title' ) ) );
} );
function pp_bill_statuses() {
	return array( 'open' => 'פתוח', 'sent' => 'נשלח ללקוח', 'paid' => 'שולם', 'shipped' => 'נשלח משלוח', 'cancel' => 'בוטל' );
}
function pp_bill_clean( $in ) {
	$in    = is_array( $in ) ? $in : array();
	$lines = array();
	foreach ( (array) ( $in['lines'] ?? array() ) as $l ) {
		if ( ! is_array( $l ) ) { continue; }
		$lines[] = array(
			'k'  => sanitize_text_field( (string) ( $l['k'] ?? '' ) ),
			'id' => (int) ( $l['id'] ?? 0 ),
			'vid'=> (int) ( $l['vid'] ?? 0 ),
			'n'  => sanitize_text_field( (string) ( $l['n'] ?? '' ) ),
			'p'  => ( isset( $l['p'] ) && '' !== $l['p'] && null !== $l['p'] ) ? round( (float) $l['p'], 2 ) : null,
			'q'  => max( 1, (int) ( $l['q'] ?? 1 ) ),
			'dq' => (int) ( $l['dq'] ?? 0 ),
			'dp' => round( (float) ( $l['dp'] ?? 0 ), 2 ),
		);
	}
	$d    = (array) ( $in['disc'] ?? array() );
	$disc = array( 'v' => max( 0, round( (float) ( $d['v'] ?? 0 ), 2 ) ), 't' => ( '₪' === ( $d['t'] ?? '' ) ? '₪' : '%' ) );
	$c    = (array) ( $in['cust'] ?? array() );
	$cust = array(
		'name'  => sanitize_text_field( (string) ( $c['name'] ?? '' ) ),
		'phone' => sanitize_text_field( (string) ( $c['phone'] ?? '' ) ),
		'addr'  => sanitize_text_field( (string) ( $c['addr'] ?? '' ) ),
		'city'  => sanitize_text_field( (string) ( $c['city'] ?? '' ) ),
		'ship'  => ! empty( $c['ship'] ),
		'uid'   => (int) ( $c['uid'] ?? 0 ),
		'notes' => sanitize_textarea_field( (string) ( $c['notes'] ?? '' ) ),
		'email' => sanitize_email( (string) ( $c['email'] ?? '' ) ),
	);
	$sub = 0;
	foreach ( $lines as $l ) {
		if ( null === $l['p'] ) { continue; }
		$sub += ( $l['dq'] >= 2 && $l['dp'] > 0 && $l['q'] >= $l['dq'] ) ? floor( $l['q'] / $l['dq'] ) * $l['dp'] + ( $l['q'] % $l['dq'] ) * $l['p'] : $l['p'] * $l['q'];
	}
	$sub = round( $sub, 2 );
	$dis = $disc['v'] > 0 ? ( '%' === $disc['t'] ? $sub * min( $disc['v'], 100 ) / 100 : min( $disc['v'], $sub ) ) : 0;
	$dis = round( $dis, 2 );
	return array( 'lines' => $lines, 'disc' => $disc, 'cust' => $cust, 'sub' => $sub, 'd' => $dis, 't' => round( $sub - $dis, 2 ) );
}
function pp_bill_get( $id ) {
	$p = get_post( (int) $id );
	if ( ! $p || 'pp_bill' !== $p->post_type ) { return null; }
	$b = json_decode( (string) get_post_meta( $p->ID, '_pp_bill', true ), true );
	$b = is_array( $b ) ? $b : array();
	$b['id']      = $p->ID;
	$b['no']      = (int) get_post_meta( $p->ID, '_pp_bill_no', true );
	$b['status']  = get_post_meta( $p->ID, '_pp_bill_st', true ) ?: 'open';
	$b['created'] = $p->post_date;
	$b['updated'] = $p->post_modified;
	$b['user']    = (string) get_post_meta( $p->ID, '_pp_bill_user', true );
	$b['url']     = add_query_arg( array( 'pp_bill' => $p->ID, 'k' => get_post_meta( $p->ID, '_pp_bill_k', true ) ), home_url( '/' ) );
	$b['hist']    = get_post_meta( $p->ID, '_pp_bill_hist', true );
	$b['hist']    = is_array( $b['hist'] ) ? array_values( array_filter( $b['hist'], 'is_array' ) ) : array();
	$lh           = $b['hist'] ? end( $b['hist'] ) : null;
	$b['luser']   = is_array( $lh ) ? (string) ( $lh['u'] ?? '' ) : '';
	$b['order']   = (int) get_post_meta( $p->ID, '_pp_bill_order', true );
	$b['stage']   = (string) get_post_meta( $p->ID, '_pp_bill_stage', true );
	$b['stage_t'] = (array) ( get_post_meta( $p->ID, '_pp_bill_stage_t', true ) ?: array() );
	if ( ! empty( $b['cust']['uid'] ) ) { $b['np'] = array( 'email' => pp_np( (int) $b['cust']['uid'], 'email' ), 'wa' => pp_np( (int) $b['cust']['uid'], 'wa' ) ); }
	$uid          = (int) ( $b['cust']['uid'] ?? 0 );
	if ( $uid && function_exists( 'pp_rw_points' ) && defined( 'PP_RW_SHEKELS_PER_POINT' ) ) {
		$o         = $b['order'] ? wc_get_order( $b['order'] ) : null;
		$e         = $o ? (int) $o->get_meta( 'pp_rw_earned' ) : 0;
		$b['earn'] = $e > 0 ? $e : (int) floor( max( 0, (float) ( $b['t'] ?? 0 ) ) / PP_RW_SHEKELS_PER_POINT );
		$b['earned'] = $e > 0;
		$b['pts']  = pp_rw_points( $uid );
	}
	return $b;
}
function pp_bill_hist( $id, $txt ) {
	$h   = get_post_meta( $id, '_pp_bill_hist', true );
	$h   = is_array( $h ) ? array_values( array_filter( $h, 'is_array' ) ) : array();
	$u   = wp_get_current_user();
	$h[] = array( 't' => current_time( 'mysql' ), 'u' => ( $u && $u->ID ) ? $u->display_name : '', 'x' => $txt );
	update_post_meta( $id, '_pp_bill_hist', $h );
}
function pp_bill_save( WP_REST_Request $r ) {
	$b  = pp_bill_clean( $r->get_json_params() );
	$b['cust']['uid'] = pp_bill_link_user( $b['cust'] );
	$id = (int) $r['id'];
	if ( ! $b['lines'] ) { return new WP_Error( 'pp_bad', 'החשבון ריק', array( 'status' => 400 ) ); }
	if ( $id ) {
		if ( ! pp_bill_get( $id ) ) { return new WP_Error( 'pp_bad', 'החשבון לא נמצא', array( 'status' => 404 ) ); }
		wp_update_post( array( 'ID' => $id ) );
		update_post_meta( $id, '_pp_bill', wp_slash( wp_json_encode( $b, JSON_UNESCAPED_UNICODE ) ) );
		pp_bill_hist( $id, 'עודכן – סה״כ ₪' . $b['t'] );
	} else {
		$no = (int) get_option( 'pp_bill_seq', 0 ) + 1;
		update_option( 'pp_bill_seq', $no, false );
		$id = wp_insert_post( array( 'post_type' => 'pp_bill', 'post_status' => 'publish', 'post_title' => 'חשבון ' . $no ) );
		if ( is_wp_error( $id ) || ! $id ) { return new WP_Error( 'pp_bad', 'השמירה נכשלה', array( 'status' => 500 ) ); }
		$u = wp_get_current_user();
		update_post_meta( $id, '_pp_bill_no', $no );
		update_post_meta( $id, '_pp_bill_k', wp_generate_password( 20, false ) );
		update_post_meta( $id, '_pp_bill_st', 'open' );
		update_post_meta( $id, '_pp_bill_user', $u ? $u->display_name : '' );
		update_post_meta( $id, '_pp_bill', wp_slash( wp_json_encode( $b, JSON_UNESCAPED_UNICODE ) ) );
		pp_bill_hist( $id, 'נפתח חשבון – סה״כ ₪' . $b['t'] );
	}
	pp_bill_sync_order( $id );
	return pp_bill_get( $id );
}
function pp_bill_status( WP_REST_Request $r ) {
	$id = (int) $r['id'];
	$st = (string) $r['status'];
	$S  = pp_bill_statuses();
	if ( ! pp_bill_get( $id ) || ! isset( $S[ $st ] ) ) { return new WP_Error( 'pp_bad', 'בקשה לא תקינה', array( 'status' => 400 ) ); }
	update_post_meta( $id, '_pp_bill_st', $st );
	pp_bill_hist( $id, 'סטטוס: ' . $S[ $st ] );
	pp_bill_sync_order( $id );
	pp_bill_admin_mail( $id );
	return pp_bill_get( $id );
}
function pp_bill_list( WP_REST_Request $r ) {
	$q = array( 'post_type' => 'pp_bill', 'post_status' => 'publish', 'posts_per_page' => min( 100, max( 1, (int) ( $r['per_page'] ?: 30 ) ) ), 'paged' => max( 1, (int) $r['page'] ), 'orderby' => 'date', 'order' => 'DESC' );
	if ( $r['status'] ) { $q['meta_query'] = array( array( 'key' => '_pp_bill_st', 'value' => sanitize_key( $r['status'] ) ) ); }
	$s = trim( (string) $r['s'] );
	if ( '' !== $s ) {
		$q['posts_per_page'] = -1; $q['paged'] = 1;
	}
	$wq  = new WP_Query( $q );
	$out = array();
	foreach ( $wq->posts as $p ) {
		$b = pp_bill_get( $p->ID );
		if ( '' !== $s ) {
			$hay = $b['no'] . ' ' . ( $b['cust']['name'] ?? '' ) . ' ' . ( $b['cust']['phone'] ?? '' ) . ' ' . pp_phone_norm( $b['cust']['phone'] ?? '' ) . ' ' . ( $b['cust']['addr'] ?? '' ) . ' ' . ( $b['cust']['city'] ?? '' ) . ' ' . ( $b['cust']['email'] ?? '' ) . ' ' . implode( ' ', wp_list_pluck( (array) ( $b['lines'] ?? array() ), 'n' ) );
			$qq  = preg_match( '/^[\d\s\-+()]+$/', $s ) ? pp_phone_norm( $s ) : $s;
			if ( ! pp_smart_score( array_values( array_filter( explode( ' ', pp_norm( $qq ) ), 'strlen' ) ), pp_norm( $hay ), pp_norm( $b['no'] . ' ' . ( $b['cust']['name'] ?? '' ) ) ) && ! ( preg_match( '/\d{3,}/', $qq ) && false !== strpos( pp_phone_norm( $b['cust']['phone'] ?? '' ), ltrim( preg_replace( '/\D/', '', $qq ), '0' ) ) ) ) { continue; }
		}
		unset( $b['hist'] );
		$out[] = $b;
	}
	if ( '' !== $s ) { return array( 'items' => array_slice( $out, 0, 100 ), 'total' => count( $out ), 'pages' => 1 ); }
	return array( 'items' => $out, 'total' => (int) $wq->found_posts, 'pages' => (int) $wq->max_num_pages );
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'pp/v1', '/bills', array(
		array( 'methods' => 'GET', 'permission_callback' => function () { return pp_can_prices(); }, 'callback' => 'pp_bill_list' ),
		array( 'methods' => 'POST', 'permission_callback' => function () { return pp_can_prices(); }, 'callback' => 'pp_bill_save' ),
	) );
	register_rest_route( 'pp/v1', '/bills/(?P<id>\d+)', array(
		array( 'methods' => 'GET', 'permission_callback' => function () { return pp_can_prices(); }, 'callback' => function ( $r ) { return pp_bill_get( (int) $r['id'] ) ?: new WP_Error( 'pp_bad', 'החשבון לא נמצא', array( 'status' => 404 ) ); } ),
		array( 'methods' => 'POST', 'permission_callback' => function () { return pp_can_prices(); }, 'callback' => 'pp_bill_save' ),
	) );
	register_rest_route( 'pp/v1', '/bills/(?P<id>\d+)/status', array(
		'methods' => 'POST', 'permission_callback' => function () { return pp_can_prices(); }, 'callback' => 'pp_bill_status',
	) );
} );
/* דף החשבון להדפסה / PDF – נפתח עם מפתח סודי (גם ללקוח מהקישור בוואטסאפ) */
add_action( 'template_redirect', function () {
	if ( empty( $_GET['pp_bill'] ) ) { return; }
	$b = pp_bill_get( (int) $_GET['pp_bill'] );
	if ( ! $b || empty( $_GET['k'] ) || ! hash_equals( (string) get_post_meta( $b['id'], '_pp_bill_k', true ), (string) wp_unslash( $_GET['k'] ) ) ) {
		status_header( 404 ); exit( 'החשבון לא נמצא' );
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	$logo = '';
	$lid  = get_theme_mod( 'custom_logo' );
	if ( $lid ) { $logo = wp_get_attachment_image_url( $lid, 'medium' ); }
	$S    = pp_bill_statuses();
	$c    = $b['cust'] ?? array();
	$m    = function ( $v ) { return '₪' . number_format( (float) $v, 2 ); };
	$addr = trim( implode( ', ', array_filter( array( get_option( 'woocommerce_store_address' ), get_option( 'woocommerce_store_city' ) ) ) ) );
	?><!DOCTYPE html><html lang="he" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>חשבון <?php echo (int) $b['no']; ?> – <?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
<style>
body{font-family:Arial,Helvetica,sans-serif;margin:0;background:#f3f5f4;color:#1d2b25}
.pg{max-width:760px;margin:16px auto;background:#fff;padding:24px;border-radius:12px;box-shadow:0 1px 6px rgba(0,0,0,.08)}
.hd{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;border-bottom:2px solid #1f6b4f;padding-bottom:12px}
.hd img{max-height:70px;max-width:180px}.hd h1{margin:0;font-size:24px;color:#1f6b4f}.mut{color:#667;font-size:13px}
.cu{margin:14px 0;padding:10px 12px;background:#f3f7f5;border-radius:8px;font-size:14px;line-height:1.7}
table{width:100%;border-collapse:collapse;margin-top:10px;font-size:14px}th,td{padding:8px 6px;border-bottom:1px solid #e3e8e5;text-align:right}th{background:#1f6b4f;color:#fff}td.n{white-space:nowrap}
.tot{margin-top:12px;margin-inline-start:auto;width:260px;font-size:15px}.tot div{display:flex;justify-content:space-between;padding:4px 0}.tot .g{font-size:20px;font-weight:700;color:#1f6b4f;border-top:2px solid #1f6b4f;margin-top:4px;padding-top:8px}
.bt{display:flex;gap:8px;max-width:760px;margin:12px auto}.bt button,.bt a{flex:1;padding:14px;font-size:17px;border:0;border-radius:10px;background:#1f6b4f;color:#fff;text-align:center;text-decoration:none}.bt a{background:#e7efe9;color:#1f6b4f}
.ft{margin-top:18px;font-size:13px;color:#667;text-align:center}
@media print{body{background:#fff}.pg{box-shadow:none;margin:0;max-width:none;border-radius:0}.bt{display:none}}
</style></head><body>
<div class="bt"><button type="button" onclick="if(window.PPApp&&PPApp.print){PPApp.print('חשבון <?php echo (int) $b['no']; ?>')}else{window.print()}">🖨️ הדפסה / שמירה כ-PDF</button><?php if ( current_user_can( 'pp_edit_prices' ) || current_user_can( 'manage_woocommerce' ) ) : ?><a href="<?php echo esc_url( admin_url( 'admin.php?page=pp-app#bill' ) ); ?>">חזרה לאפליקציה</a><?php endif; ?></div>
<div class="pg">
<div class="hd"><div><?php if ( $logo ) : ?><img src="<?php echo esc_url( $logo ); ?>" alt=""><?php else : ?><h1><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1><?php endif; ?><div class="mut"><?php echo esc_html( $addr ); ?></div><div class="mut"><?php echo esc_html( preg_replace( '#^https?://#', '', home_url() ) ); ?></div></div>
<div style="text-align:left"><h1>חשבון מס' <?php echo (int) $b['no']; ?></h1><div class="mut"><?php echo esc_html( mysql2date( 'd.m.Y H:i', $b['created'] ) ); ?></div><div class="mut">סטטוס: <?php echo esc_html( $S[ $b['status'] ] ?? '' ); ?></div></div></div>
<?php if ( ! empty( $c['ship'] ) ) { echo pp_bill_tracker_html( $b ); } ?>
<?php if ( array_filter( array( $c['name'] ?? '', $c['phone'] ?? '', $c['addr'] ?? '', $c['city'] ?? '', $c['notes'] ?? '' ) ) || ! empty( $c['ship'] ) ) : ?>
<div class="cu"><?php
	if ( ! empty( $c['name'] ) ) { echo '<b>לקוח:</b> ' . esc_html( $c['name'] ) . '<br>'; }
	if ( ! empty( $c['phone'] ) ) { echo '<b>טלפון:</b> <span dir="ltr">' . esc_html( $c['phone'] ) . '</span><br>'; }
	if ( ! empty( $c['ship'] ) ) { echo '<b>משלוח הביתה</b> – זמן אספקה מהיר של 1-3 ימי עסקים<br>'; }
	if ( ! empty( $c['addr'] ) || ! empty( $c['city'] ) ) { echo '<b>כתובת:</b> ' . esc_html( trim( ( $c['addr'] ?? '' ) . ', ' . ( $c['city'] ?? '' ), ', ' ) ) . '<br>'; }
	if ( ! empty( $c['notes'] ) ) { echo '<b>הערות:</b> ' . nl2br( esc_html( $c['notes'] ) ); }
?></div><?php endif; ?>
<table><thead><tr><th>מוצר</th><th>מחיר ליחידה</th><th>כמות</th><th>סה״כ</th></tr></thead><tbody>
<?php foreach ( (array) ( $b['lines'] ?? array() ) as $l ) :
	$lt = null === $l['p'] ? null : ( ( $l['dq'] >= 2 && $l['dp'] > 0 && $l['q'] >= $l['dq'] ) ? floor( $l['q'] / $l['dq'] ) * $l['dp'] + ( $l['q'] % $l['dq'] ) * $l['p'] : $l['p'] * $l['q'] ); ?>
<tr><td><?php echo esc_html( $l['n'] ); ?><?php if ( $l['dq'] >= 2 && $l['dp'] > 0 ) : ?><div class="mut" style="color:#e53935">מבצע <?php echo (int) $l['dq']; ?> ב-<?php echo esc_html( number_format( $l['dp'], 2 ) ); ?> ₪</div><?php endif; ?></td><td class="n"><?php echo null === $l['p'] ? '—' : esc_html( $m( $l['p'] ) ); ?></td><td class="n"><?php echo (int) $l['q']; ?></td><td class="n"><?php echo null === $lt ? '—' : esc_html( $m( $lt ) ); ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<div class="tot"><?php if ( ( $b['d'] ?? 0 ) > 0 ) : ?><div><span>סה״כ לפני הנחה</span><span><?php echo esc_html( $m( $b['sub'] ) ); ?></span></div><div><span>הנחה<?php echo '%' === ( $b['disc']['t'] ?? '' ) ? ' (' . esc_html( $b['disc']['v'] ) . '%)' : ''; ?></span><span>−<?php echo esc_html( $m( $b['d'] ) ); ?></span></div><?php endif; ?><div class="g"><span>סה״כ לתשלום</span><span><?php echo esc_html( $m( $b['t'] ?? 0 ) ); ?></span></div></div>
<div class="ft">תודה שקניתם ב-<?php echo esc_html( get_bloginfo( 'name' ) ); ?>! 🐾<br>הצטרפו למועדון הלקוחות באתר: <?php echo esc_html( preg_replace( '#^https?://#', '', wc_get_page_permalink( 'myaccount' ) ) ); ?></div>
</div></body></html><?php
	exit;
} );
/* חיפוש לקוח קיים (רשום באתר או מחשבון קודם) למילוי פרטי החשבון */
function pp_phone_norm( $p ) {
	$d = preg_replace( '/\D/', '', (string) $p );
	if ( 0 === strpos( $d, '972' ) ) { $d = '0' . substr( $d, 3 ); } elseif ( 0 === strpos( $d, '970' ) ) { $d = '0' . substr( $d, 3 ); }
	return $d;
}
function pp_bill_customers( WP_REST_Request $r ) {
	$s = trim( (string) $r['s'] );
	if ( mb_strlen( $s ) < 2 ) { return array(); }
	$dig  = preg_replace( '/\D/', '', $s );
	$toks = array_values( array_filter( explode( ' ', pp_norm( $s ) ), 'strlen' ) );
	$isph = strlen( $dig ) >= 3 && strlen( $dig ) >= mb_strlen( preg_replace( '/[\s\-+()]/u', '', $s ) ) - 1;
	$qd   = $isph ? pp_phone_norm( $dig ) : '';
	if ( $isph && 0 === strpos( $qd, '0' ) && strlen( $qd ) > 3 ) { $qd2 = ltrim( $qd, '0' ); } else { $qd2 = $qd; }
	$out = array();
	$add = function ( $c, $sc ) use ( &$out ) {
		$key = pp_phone_norm( $c['phone'] ) ?: mb_strtolower( $c['name'] );
		if ( '' === $key ) { return; }
		if ( isset( $out[ $key ] ) ) { if ( 'site' === $c['src'] && 'site' !== $out[ $key ]['src'] ) { $c['sc'] = max( $sc, $out[ $key ]['sc'] ); $out[ $key ] = $c; } return; }
		$c['sc'] = $sc; $out[ $key ] = $c;
	};
	$match = function ( $name, $phone, $extra ) use ( $isph, $qd, $qd2, $toks ) {
		if ( $isph ) {
			$pn = pp_phone_norm( $phone );
			if ( '' !== $pn && ( false !== strpos( $pn, $qd ) || false !== strpos( $pn, $qd2 ) ) ) { return 0 === strpos( $pn, $qd ) ? 10 : 6; }
			return 0;
		}
		$n = pp_norm( $name );
		return pp_smart_score( $toks, pp_norm( $name . ' ' . $extra ), $n ) ?: pp_smart_score( $toks, pp_norm( $name . ' ' . $extra ), $n, true );
	};
	$users = get_users( array( 'role__not_in' => array( 'administrator', 'pp_price_editor', 'shop_manager', 'editor', 'author' ), 'number' => 3000, 'fields' => array( 'ID', 'display_name', 'user_email' ) ) );
	foreach ( $users as $u ) {
		$uid = (int) $u->ID;
		$fn  = trim( get_user_meta( $uid, 'billing_first_name', true ) . ' ' . get_user_meta( $uid, 'billing_last_name', true ) );
		$nm  = $fn ?: $u->display_name;
		$ph  = (string) get_user_meta( $uid, 'billing_phone', true );
		$ad  = trim( get_user_meta( $uid, 'shipping_address_1', true ) ?: get_user_meta( $uid, 'billing_address_1', true ) );
		$ct  = (string) ( get_user_meta( $uid, 'shipping_city', true ) ?: get_user_meta( $uid, 'billing_city', true ) );
		$sc  = $match( $nm, $ph, $u->display_name . ' ' . $u->user_email . ' ' . $ad . ' ' . $ct );
		if ( $sc ) { $add( array( 'name' => $nm, 'phone' => $ph, 'addr' => $ad, 'city' => $ct, 'email' => $u->user_email, 'src' => 'site', 'uid' => $uid ), $sc + 1 ); }
	}
	$bills = get_posts( array( 'post_type' => 'pp_bill', 'post_status' => 'publish', 'numberposts' => 1000, 'orderby' => 'date', 'order' => 'DESC', 'fields' => 'ids' ) );
	foreach ( $bills as $bid ) {
		$b = json_decode( (string) get_post_meta( $bid, '_pp_bill', true ), true );
		$c = is_array( $b ) && isset( $b['cust'] ) ? $b['cust'] : array();
		if ( empty( $c['name'] ) && empty( $c['phone'] ) ) { continue; }
		$sc = $match( (string) ( $c['name'] ?? '' ), (string) ( $c['phone'] ?? '' ), ( $c['addr'] ?? '' ) . ' ' . ( $c['city'] ?? '' ) . ' ' . ( $c['email'] ?? '' ) );
		if ( $sc ) { $add( array( 'name' => (string) ( $c['name'] ?? '' ), 'phone' => (string) ( $c['phone'] ?? '' ), 'addr' => (string) ( $c['addr'] ?? '' ), 'city' => (string) ( $c['city'] ?? '' ), 'email' => (string) ( $c['email'] ?? '' ), 'src' => 'bill', 'no' => (int) get_post_meta( $bid, '_pp_bill_no', true ), 'uid' => (int) ( $c['uid'] ?? 0 ) ), $sc ); }
	}
	$out = array_values( $out );
	usort( $out, function ( $a, $b ) { return $b['sc'] <=> $a['sc']; } );
	return array_slice( $out, 0, 30 );
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'pp/v1', '/bill-customers', array( 'methods' => 'GET', 'permission_callback' => function () { return pp_can_prices(); }, 'callback' => 'pp_bill_customers' ) );
} );

/* ---------- סנכרון חשבון של לקוח רשום להזמנות שלו באתר (ולנקודות) ---------- */
function pp_bill_is_customer( $uid ) {
	$u = $uid ? get_userdata( $uid ) : null;
	return $u && ! array_intersect( (array) $u->roles, array( 'administrator', 'pp_price_editor', 'shop_manager', 'editor', 'author' ) );
}
function pp_bill_link_user( $c ) {
	$uid = (int) ( $c['uid'] ?? 0 );
	if ( $uid && pp_bill_is_customer( $uid ) ) { return $uid; }
	$d = preg_replace( '/\D/', '', (string) ( $c['phone'] ?? '' ) );
	if ( strlen( $d ) < 9 ) { return 0; }
	$tail = substr( $d, -9 );
	$ids  = get_users( array( 'meta_query' => array( array( 'key' => 'billing_phone', 'value' => $tail, 'compare' => 'LIKE' ) ), 'fields' => 'ID', 'number' => 5 ) );
	$hit  = array();
	foreach ( $ids as $i ) {
		if ( pp_bill_is_customer( $i ) && substr( preg_replace( '/\D/', '', (string) get_user_meta( $i, 'billing_phone', true ) ), -9 ) === $tail ) { $hit[] = (int) $i; }
	}
	return 1 === count( $hit ) ? $hit[0] : 0;
}
function pp_bill_sync_order( $id ) {
	$b = pp_bill_get( $id );
	if ( ! $b ) { return; }
	$uid = (int) ( $b['cust']['uid'] ?? 0 );
	$oid = (int) $b['order'];
	$o   = $oid ? wc_get_order( $oid ) : null;
	if ( ! $uid || ! pp_bill_is_customer( $uid ) ) {
		if ( $o && ! $o->has_status( 'cancelled' ) ) { $o->update_status( 'cancelled', 'החשבון בחנות כבר לא משויך ללקוח הזה' ); }
		return;
	}
	$map = array( 'open' => 'on-hold', 'sent' => 'on-hold', 'shipped' => 'processing', 'paid' => 'completed', 'cancel' => 'cancelled' );
	$to  = $map[ $b['status'] ] ?? 'on-hold';
	if ( ! $o ) {
		if ( 'cancel' === $b['status'] ) { return; }
		$o = wc_create_order( array( 'customer_id' => $uid, 'created_via' => 'pp_store' ) );
		if ( is_wp_error( $o ) ) { return; }
		update_post_meta( $id, '_pp_bill_order', $o->get_id() );
		$o->update_meta_data( '_pp_bill_id', $id );
	} elseif ( (int) $o->get_customer_id() !== $uid ) {
		$o->set_customer_id( $uid );
	}
	$c    = $b['cust'];
	$ship = ! empty( $c['ship'] );
	// שורות – בונים מחדש לפי החשבון
	foreach ( $o->get_items( array( 'line_item', 'fee' ) ) as $iid => $it ) { $o->remove_item( $iid ); }
	foreach ( (array) $b['lines'] as $l ) {
		$lt = null === $l['p'] ? 0 : ( ( $l['dq'] >= 2 && $l['dp'] > 0 && $l['q'] >= $l['dq'] ) ? floor( $l['q'] / $l['dq'] ) * $l['dp'] + ( $l['q'] % $l['dq'] ) * $l['p'] : $l['p'] * $l['q'] );
		$pr = wc_get_product( $l['vid'] ? $l['vid'] : $l['id'] );
		if ( $pr ) {
			$o->add_product( $pr, $l['q'], array( 'subtotal' => $lt, 'total' => $lt ) );
		} else {
			$f = new WC_Order_Item_Fee();
			$f->set_name( $l['n'] . ' ×' . $l['q'] );
			$f->set_total( $lt );
			$o->add_item( $f );
		}
	}
	if ( ( $b['d'] ?? 0 ) > 0 ) {
		$f = new WC_Order_Item_Fee();
		$f->set_name( 'הנחה בחנות' . ( '%' === ( $b['disc']['t'] ?? '' ) ? ' (' . $b['disc']['v'] . '%)' : '' ) );
		$f->set_total( -1 * $b['d'] );
		$f->set_tax_status( 'none' );
		$o->add_item( $f );
	}
	$nm = explode( ' ', trim( (string) $c['name'] ), 2 );
	if ( $c['name'] ) { $o->set_billing_first_name( $nm[0] ); $o->set_billing_last_name( $nm[1] ?? '' ); }
	if ( $c['phone'] ) { $o->set_billing_phone( $c['phone'] ); }
	if ( $ship ) {
		$o->set_shipping_first_name( $nm[0] ?? '' ); $o->set_shipping_last_name( $nm[1] ?? '' );
		$o->set_shipping_address_1( (string) $c['addr'] ); $o->set_shipping_city( (string) $c['city'] ); $o->set_shipping_country( 'IL' );
	}
	if ( $ship && $c['addr'] && ! get_user_meta( $uid, 'shipping_address_1', true ) && ! get_user_meta( $uid, 'billing_address_1', true ) ) {
		update_user_meta( $uid, 'shipping_address_1', $c['addr'] );
		update_user_meta( $uid, 'shipping_city', $c['city'] );
		update_user_meta( $uid, 'shipping_country', 'IL' );
	}
	$chan = $ship ? 'הזמנה הביתה דרך החנות' : 'נרכש בחנות';
	$o->update_meta_data( '_pp_channel', $chan );
	$o->update_meta_data( '_pp_bill_no', (int) $b['no'] );
	$o->set_payment_method_title( $chan );
	if ( $c['notes'] ) { $o->set_customer_note( $c['notes'] ); }
	$o->calculate_totals( false );
	// המלאי לא יורד מחשבונות החנות (כמו בחשבון רגיל)
	$o->get_data_store()->set_stock_reduced( $o->get_id(), true );
	$o->save();
	if ( ! $o->has_status( $to ) ) {
		$o->update_status( $to, $chan . ' – חשבון מס׳ ' . (int) $b['no'] );
	}
	if ( ! get_post_meta( $id, '_pp_bill_synced', true ) ) {
		update_post_meta( $id, '_pp_bill_synced', 1 );
		pp_bill_hist( $id, 'נרשם בחשבון הלקוח באתר – הזמנה #' . $o->get_order_number() );
	}
}
/* בלי מיילים אוטומטיים של WooCommerce על הזמנות שנוצרו מהחנות (החשבון נשלח בוואטסאפ) */
/* נשלחים ללקוח רק: "בטיפול" (משלוח יצא) ו"הושלמה" (שולם) – עם עדכון נקודות */
foreach ( array( 'new_order', 'cancelled_order', 'failed_order', 'customer_on_hold_order', 'customer_processing_order', 'customer_refunded_order', 'customer_invoice' ) as $pp_eid ) {
	add_filter( 'woocommerce_email_enabled_' . $pp_eid, function ( $on, $o ) {
		return ( $o instanceof WC_Order && 'pp_store' === $o->get_created_via() ) ? false : $on;
	}, 20, 2 );
}
/* הצגת מקור ההזמנה ללקוח (החשבון שלי) ולמנהל */
add_action( 'woocommerce_order_details_after_order_table', function ( $o ) {
	if ( $o && 'pp_store' === $o->get_created_via() ) {
		echo '<p class="pp-chan"><strong>' . esc_html( $o->get_meta( '_pp_channel' ) ) . '</strong> – חשבון מס׳ ' . (int) $o->get_meta( '_pp_bill_no' ) . '</p>';
	}
} );
add_action( 'woocommerce_admin_order_data_after_order_details', function ( $o ) {
	if ( $o && 'pp_store' === $o->get_created_via() ) {
		echo '<p class="form-field form-field-wide"><strong>' . esc_html( $o->get_meta( '_pp_channel' ) ) . '</strong> – חשבון מס׳ ' . (int) $o->get_meta( '_pp_bill_no' ) . '</p>';
	}
} );
add_filter( 'woocommerce_my_account_my_orders_columns', function ( $c ) {
	$n = array();
	foreach ( $c as $k => $v ) { $n[ $k ] = $v; if ( 'order-date' === $k ) { $n['pp-chan'] = 'איפה'; } }
	return $n;
} );
add_action( 'woocommerce_my_account_my_orders_column_pp-chan', function ( $o ) {
	echo esc_html( 'pp_store' === $o->get_created_via() ? $o->get_meta( '_pp_channel' ) : 'באתר' );
} );

add_action( 'woocommerce_email_after_order_table', function ( $o, $sent_to_admin ) {
	if ( $sent_to_admin || ! ( $o instanceof WC_Order ) || 'pp_store' !== $o->get_created_via() ) { return; }
	echo '<p style="margin:12px 0"><strong>' . esc_html( $o->get_meta( '_pp_channel' ) ) . '</strong> – חשבון מס׳ ' . (int) $o->get_meta( '_pp_bill_no' ) . '</p>';
	if ( $o->has_status( 'processing' ) && $o->get_shipping_address_1() ) {
		echo '<p>המשלוח בדרך אליכם – זמן אספקה מהיר של 1-3 ימי עסקים.</p>';
	}
	$uid = $o->get_user_id();
	if ( $uid && function_exists( 'pp_rw_points' ) && defined( 'PP_RW_SHEKELS_PER_POINT' ) ) {
		$e   = (int) $o->get_meta( 'pp_rw_earned' );
		$pts = $e > 0 ? $e : (int) floor( pp_rw_order_base( $o ) / PP_RW_SHEKELS_PER_POINT );
		$bal = pp_rw_points( $uid );
		if ( $o->has_status( 'completed' ) ) {
			if ( $e <= 0 && $pts > 0 ) { $bal += $pts; }
			echo '<div style="padding:12px;background:#e7f4ec;border-radius:8px;margin:10px 0">⭐ <strong>מועדון הנקודות:</strong> נצברו לכם ' . (int) $pts . ' נקודות על הרכישה. יתרת הנקודות שלכם: <strong>' . (int) $bal . '</strong> (כל נקודה = 1 ₪ הנחה בהזמנה הבאה באתר).</div>';
		} elseif ( $pts > 0 ) {
			echo '<div style="padding:12px;background:#e7f4ec;border-radius:8px;margin:10px 0">⭐ <strong>מועדון הנקודות:</strong> על הרכישה הזו ייצברו ' . (int) $pts . ' נקודות כשהיא תושלם. יתרה נוכחית: <strong>' . (int) $bal . '</strong>.</div>';
		}
	}
}, 20, 2 );

/* ---------- מייל למנהל על כל הזמנה / מכירה מהחנות (לכל הלקוחות) ---------- */
function pp_bill_admin_mail( $id ) {
	$b = pp_bill_get( $id );
	if ( ! $b ) { return; }
	$sent = get_post_meta( $id, '_pp_bill_mailed', true );
	$sent = is_array( $sent ) ? array_values( array_filter( $sent ) ) : array();
	$st   = $b['status'];
	$kind = '';
	if ( in_array( $st, array( 'sent', 'shipped', 'paid' ), true ) && ! $sent ) {
		$kind = 'paid' === $st ? 'מכירה בחנות' : 'הזמנה חדשה מהחנות';
	} elseif ( 'paid' === $st && $sent && ! in_array( 'paid', $sent, true ) ) {
		$kind = 'שולם';
	} elseif ( 'cancel' === $st && $sent && ! in_array( 'cancel', $sent, true ) ) {
		$kind = 'בוטל';
	}
	if ( ! $kind ) { return; }
	$set = get_option( 'woocommerce_new_order_settings', array() );
	$to  = ! empty( $set['recipient'] ) ? $set['recipient'] : get_option( 'admin_email' );
	$S   = pp_bill_statuses();
	$c   = $b['cust'] ?? array();
	$m   = function ( $v ) { return '₪' . number_format( (float) $v, 2 ); };
	$chan = ! empty( $c['ship'] ) ? 'הזמנה הביתה דרך החנות' : 'נרכש בחנות';
	$rows = '';
	foreach ( (array) $b['lines'] as $l ) {
		$lt    = null === $l['p'] ? null : ( ( $l['dq'] >= 2 && $l['dp'] > 0 && $l['q'] >= $l['dq'] ) ? floor( $l['q'] / $l['dq'] ) * $l['dp'] + ( $l['q'] % $l['dq'] ) * $l['p'] : $l['p'] * $l['q'] );
		$rows .= '<tr><td style="padding:6px;border-bottom:1px solid #eee">' . esc_html( $l['n'] ) . '</td><td style="padding:6px;border-bottom:1px solid #eee">' . (int) $l['q'] . '</td><td style="padding:6px;border-bottom:1px solid #eee">' . ( null === $lt ? '—' : esc_html( $m( $lt ) ) ) . '</td></tr>';
	}
	$who  = wp_get_current_user();
	$html = '<div dir="rtl" style="font-family:Arial,sans-serif;font-size:14px;color:#1d2b25">'
		. '<h2 style="color:#1f6b4f;margin:0 0 6px">' . esc_html( $kind ) . ' – חשבון מס׳ ' . (int) $b['no'] . '</h2>'
		. '<p style="margin:0 0 10px">' . esc_html( $chan ) . ' · סטטוס: <b>' . esc_html( $S[ $st ] ?? $st ) . '</b> · עודכן ע״י ' . esc_html( $who && $who->ID ? $who->display_name : '' ) . ' · ' . esc_html( mysql2date( 'd.m.Y H:i', current_time( 'mysql' ) ) ) . '</p>'
		. ( array_filter( array( $c['name'] ?? '', $c['phone'] ?? '' ) ) ? '<p style="margin:0 0 4px">לקוח: <b>' . esc_html( $c['name'] ?? '' ) . '</b> ' . esc_html( $c['phone'] ?? '' ) . ( ! empty( $c['uid'] ) ? ' (רשום באתר)' : '' ) . '</p>' : '' )
		. ( ! empty( $c['ship'] ) ? '<p style="margin:0 0 4px">משלוח ל: ' . esc_html( trim( ( $c['addr'] ?? '' ) . ', ' . ( $c['city'] ?? '' ), ', ' ) ) . '</p>' : '' )
		. ( ! empty( $c['notes'] ) ? '<p style="margin:0 0 4px">הערות: ' . esc_html( $c['notes'] ) . '</p>' : '' )
		. '<table style="border-collapse:collapse;width:100%;margin-top:8px"><tr style="background:#1f6b4f;color:#fff"><th style="padding:6px;text-align:right">מוצר</th><th style="padding:6px;text-align:right">כמות</th><th style="padding:6px;text-align:right">סה״כ</th></tr>' . $rows . '</table>'
		. ( ( $b['d'] ?? 0 ) > 0 ? '<p style="margin:8px 0 0">לפני הנחה ' . esc_html( $m( $b['sub'] ) ) . ' · הנחה ' . esc_html( $m( $b['d'] ) ) . '</p>' : '' )
		. '<p style="font-size:18px;margin:8px 0"><b>סה״כ: ' . esc_html( $m( $b['t'] ) ) . '</b></p>'
		. '<p><a href="' . esc_url( $b['url'] ) . '">לצפייה בחשבון</a></p></div>';
	$subj = '[Pet Products] ' . $kind . ' – חשבון מס׳ ' . (int) $b['no'] . ' – ' . $m( $b['t'] );
	if ( wp_mail( $to, $subj, $html, array( 'Content-Type: text/html; charset=UTF-8' ) ) ) {
		$sent[] = 'cancel' === $st ? 'cancel' : ( 'paid' === $st ? 'paid' : 'new' );
		update_post_meta( $id, '_pp_bill_mailed', array_values( array_unique( array_filter( $sent ) ) ) );
		pp_bill_hist( $id, 'נשלח מייל למנהל: ' . $kind );
	}
}

/* ---------- תחנות משלוח + עדכון ללקוח (מייל / וואטסאפ) ---------- */
function pp_bill_stages() {
	return array(
		'received' => array( 'ההזמנה התקבלה', 'ההזמנה שלך התקבלה ואנחנו מתחילים לטפל בה.' ),
		'packing'  => array( 'ההזמנה נארזת', 'ההזמנה שלך נארזת ברגעים אלה.' ),
		'out'      => array( 'יצאה למשלוח', 'ההזמנה שלך יצאה למשלוח ובדרך אליך! זמן אספקה מהיר של 1-3 ימי עסקים.' ),
		'done'     => array( 'ההזמנה סופקה', 'ההזמנה שלך סופקה. תודה שקנית אצלנו, שתהנו! 🐾' ),
	);
}
function pp_bill_tracker_html( $b ) {
	$st  = pp_bill_stages();
	$cur = $b['stage'] ?? '';
	$idx = $cur ? array_search( $cur, array_keys( $st ), true ) : -1;
	$h   = '<div style="display:flex;gap:4px;margin:14px 0">';
	$i   = 0;
	foreach ( $st as $k => $v ) {
		$on = $i <= $idx;
		$t  = $b['stage_t'][ $k ] ?? '';
		$h .= '<div style="flex:1;text-align:center;font-size:12px;padding:8px 2px;border-radius:8px;background:' . ( $on ? '#1f6b4f;color:#fff' : '#eef2f0;color:#667' ) . '">' . ( $on ? '✓ ' : '' ) . esc_html( $v[0] ) . ( $t ? '<br><small>' . esc_html( mysql2date( 'd.m H:i', $t ) ) . '</small>' : '' ) . '</div>';
		$i++;
	}
	return $h . '</div>';
}
function pp_bill_cust_email( $b ) {
	$e = (string) ( $b['cust']['email'] ?? '' );
	if ( ! $e && ! empty( $b['cust']['uid'] ) ) { $u = get_userdata( (int) $b['cust']['uid'] ); $e = $u ? $u->user_email : ''; }
	return is_email( $e ) ? $e : '';
}
function pp_bill_stage( WP_REST_Request $r ) {
	$id = (int) $r['id'];
	$k  = (string) $r['stage'];
	$S  = pp_bill_stages();
	$b  = pp_bill_get( $id );
	if ( ! $b || ! isset( $S[ $k ] ) ) { return new WP_Error( 'pp_bad', 'בקשה לא תקינה', array( 'status' => 400 ) ); }
	update_post_meta( $id, '_pp_bill_stage', $k );
	$t       = $b['stage_t'];
	$t[ $k ] = current_time( 'mysql' );
	update_post_meta( $id, '_pp_bill_stage_t', $t );
	pp_bill_hist( $id, 'תחנה: ' . $S[ $k ][0] );
	if ( $b['order'] && ( $oo = wc_get_order( $b['order'] ) ) ) { $oo->update_meta_data( '_pp_stage', $k ); $ot = (array) $oo->get_meta( '_pp_stage_t' ); $ot[ $k ] = $t[ $k ]; $oo->update_meta_data( '_pp_stage_t', $ot ); $oo->save(); }
	if ( 'out' === $k && in_array( $b['status'], array( 'open', 'sent' ), true ) ) {
		update_post_meta( $id, '_pp_bill_st', 'shipped' );
		pp_bill_hist( $id, 'סטטוס: נשלח משלוח' );
		pp_bill_sync_order( $id );
		pp_bill_admin_mail( $id );
	}
	$b    = pp_bill_get( $id );
	$mail = pp_bill_cust_email( $b );
	if ( ! empty( $b['cust']['uid'] ) && ! pp_np( (int) $b['cust']['uid'], 'email' ) ) { $mail = ''; }
	if ( $mail && $r['notify'] ) {
		$html = '<div dir="rtl" style="font-family:Arial,sans-serif;font-size:15px;color:#1d2b25">'
			. '<h2 style="color:#1f6b4f;margin:0 0 8px">' . esc_html( $S[ $k ][0] ) . '</h2>'
			. '<p>שלום' . ( ! empty( $b['cust']['name'] ) ? ' ' . esc_html( $b['cust']['name'] ) : '' ) . ',</p><p>' . esc_html( $S[ $k ][1] ) . '</p>'
			. pp_bill_tracker_html( $b )
			. '<p>הזמנה מס׳ ' . (int) $b['no'] . ' · סה״כ ₪' . esc_html( number_format( (float) $b['t'], 2 ) ) . '</p>'
			. '<p><a href="' . esc_url( $b['url'] ) . '">לצפייה בהזמנה ובמצב המשלוח</a></p>'
			. '<p style="color:#667;font-size:13px">' . esc_html( get_bloginfo( 'name' ) ) . '</p></div>';
		if ( wp_mail( $mail, 'עדכון הזמנה מס׳ ' . (int) $b['no'] . ': ' . $S[ $k ][0] . ' – ' . get_bloginfo( 'name' ), $html, array( 'Content-Type: text/html; charset=UTF-8' ) ) ) {
			pp_bill_hist( $id, 'נשלח מייל ללקוח: ' . $S[ $k ][0] );
			$b['mailed'] = $mail;
		}
	}
	return $b;
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'pp/v1', '/bills/(?P<id>\d+)/stage', array( 'methods' => 'POST', 'permission_callback' => function () { return pp_can_prices(); }, 'callback' => 'pp_bill_stage' ) );
} );

/* ---------- העדפות התראות של לקוח + הסכמה לתקנון ולדיוור ---------- */
function pp_np( $uid, $k ) {
	$v = get_user_meta( (int) $uid, 'pp_np_' . $k, true );
	if ( '' === $v ) { return 'mkt' !== $k; } // עדכוני הזמנה – כברירת מחדל כן; דיוור שיווקי – רק בהסכמה
	return '1' === (string) $v;
}
function pp_consent_save( $uid, $terms, $mkt ) {
	if ( $terms && ! get_user_meta( $uid, 'pp_terms_at', true ) ) { update_user_meta( $uid, 'pp_terms_at', current_time( 'mysql' ) ); }
	update_user_meta( $uid, 'pp_np_mkt', $mkt ? '1' : '0' );
	if ( $mkt ) { update_user_meta( $uid, 'pp_mkt_at', current_time( 'mysql' ) ); }
}
function pp_consent_fields( $need_terms = true ) {
	$t = get_permalink( (int) get_option( 'woocommerce_terms_page_id' ) );
	$p = get_privacy_policy_url();
	$h = '';
	if ( $need_terms ) {
		$h .= '<p class="form-row pp-cons"><label><input type="checkbox" name="pp_terms" value="1" required> קראתי ואני מסכים/ה ל<a href="' . esc_url( $t ) . '" target="_blank">תקנון האתר</a>' . ( $p ? ' ול<a href="' . esc_url( $p ) . '" target="_blank">מדיניות הפרטיות</a>' : '' ) . ' <span class="required">*</span></label></p>';
	}
	$h .= '<p class="form-row pp-cons"><label><input type="checkbox" name="pp_mkt" value="1"> אני מסכים/ה לקבל מבצעים, הטבות ועדכונים במייל ובוואטסאפ (אפשר לבטל בכל רגע)</label></p>';
	return $h;
}
/* הרשמה לאתר */
add_action( 'woocommerce_register_form', function () { echo pp_consent_fields( true ); } );
add_filter( 'woocommerce_registration_errors', function ( $err ) {
	if ( empty( $_POST['pp_terms'] ) ) { $err->add( 'pp_terms', 'כדי להירשם יש לאשר שקראתם את תקנון האתר ומדיניות הפרטיות.' ); }
	return $err;
} );
add_action( 'woocommerce_created_customer', function ( $uid ) {
	if ( isset( $_POST['pp_terms'] ) || isset( $_POST['pp_mkt'] ) ) { pp_consent_save( $uid, ! empty( $_POST['pp_terms'] ), ! empty( $_POST['pp_mkt'] ) ); }
} );
/* קופה – דיוור שיווקי (התקנון כבר מאושר בתיבת התקנון של החנות) */
add_action( 'woocommerce_review_order_before_submit', function () {
	if ( is_user_logged_in() && pp_np( get_current_user_id(), 'mkt' ) ) { return; }
	echo pp_consent_fields( false );
} );
add_action( 'woocommerce_checkout_order_processed', function ( $oid ) {
	$o = wc_get_order( $oid );
	if ( ! $o ) { return; }
	$o->update_meta_data( '_pp_terms_at', current_time( 'mysql' ) );
	if ( ! empty( $_POST['pp_mkt'] ) ) { $o->update_meta_data( '_pp_mkt', 1 ); }
	$o->save();
	if ( $o->get_user_id() ) {
		pp_consent_save( $o->get_user_id(), true, ! empty( $_POST['pp_mkt'] ) || pp_np( $o->get_user_id(), 'mkt' ) );
	}
}, 20 );
/* מי שנרשם דרך פייסבוק/גוגל ועוד לא אישר תקנון – בקשה קצרה בחשבון */
add_action( 'woocommerce_account_content', function () {
	$uid = get_current_user_id();
	if ( ! $uid || get_user_meta( $uid, 'pp_terms_at', true ) || ! pp_bill_is_customer( $uid ) ) { return; }
	echo '<form method="post" class="pp-cons-box" style="border:1px solid #cfe3d8;background:#f3faf6;border-radius:10px;padding:12px 14px;margin:0 0 16px"><strong>רק עוד אישור קטן</strong>' . pp_consent_fields( true ) . wp_nonce_field( 'pp_cons', 'pp_cons_n', true, false ) . '<button type="submit" class="button" name="pp_cons_save" value="1">אישור</button></form>';
}, 1 );
add_action( 'template_redirect', function () {
	if ( empty( $_POST['pp_cons_save'] ) || ! is_user_logged_in() || ! wp_verify_nonce( $_POST['pp_cons_n'] ?? '', 'pp_cons' ) ) { return; }
	if ( ! empty( $_POST['pp_terms'] ) ) { pp_consent_save( get_current_user_id(), true, ! empty( $_POST['pp_mkt'] ) ); wc_add_notice( 'תודה! האישור נשמר.' ); }
	wp_safe_redirect( wc_get_account_endpoint_url( 'dashboard' ) ); exit;
} );
/* "החשבון שלי" ← התראות */
add_action( 'init', function () { add_rewrite_endpoint( 'notifications', EP_ROOT | EP_PAGES ); if ( ! get_option( 'pp_np_rw' ) ) { flush_rewrite_rules( false ); update_option( 'pp_np_rw', 1 ); } } );
add_filter( 'woocommerce_get_query_vars', function ( $v ) { $v['notifications'] = 'notifications'; return $v; } );
add_filter( 'woocommerce_account_menu_items', function ( $items ) {
	$n = array();
	foreach ( $items as $k => $v ) { if ( 'customer-logout' === $k ) { $n['notifications'] = 'התראות ועדכונים'; } $n[ $k ] = $v; }
	if ( ! isset( $n['notifications'] ) ) { $n['notifications'] = 'התראות ועדכונים'; }
	return $n;
}, 30 );
add_filter( 'woocommerce_endpoint_notifications_title', function () { return 'התראות ועדכונים'; } );
add_action( 'woocommerce_account_notifications_endpoint', function () {
	$uid = get_current_user_id();
	if ( isset( $_POST['pp_np_save'] ) && wp_verify_nonce( $_POST['pp_np_n'] ?? '', 'pp_np' ) ) {
		foreach ( array( 'email', 'wa', 'mkt' ) as $k ) { update_user_meta( $uid, 'pp_np_' . $k, empty( $_POST[ 'np_' . $k ] ) ? '0' : '1' ); }
		if ( ! empty( $_POST['np_mkt'] ) && ! get_user_meta( $uid, 'pp_mkt_at', true ) ) { update_user_meta( $uid, 'pp_mkt_at', current_time( 'mysql' ) ); }
		echo '<div class="woocommerce-message">ההעדפות נשמרו.</div>';
	}
	$ck = function ( $k ) use ( $uid ) { return pp_np( $uid, $k ) ? ' checked' : ''; };
	echo '<p>בחרו אילו עדכונים תרצו לקבל מאיתנו:</p><form method="post" class="pp-np">'
		. '<p><label><input type="checkbox" name="np_email" value="1"' . $ck( 'email' ) . '> עדכונים על הזמנות וחשבונות <b>במייל</b> (התקבלה, נארזת, יצאה למשלוח, סופקה)</label></p>'
		. '<p><label><input type="checkbox" name="np_wa" value="1"' . $ck( 'wa' ) . '> עדכונים על הזמנות וחשבונות <b>בוואטסאפ</b></label></p>'
		. '<p><label><input type="checkbox" name="np_mkt" value="1"' . $ck( 'mkt' ) . '> מבצעים, הטבות ועדכונים מהחנות (במייל ובוואטסאפ)</label></p>'
		. wp_nonce_field( 'pp_np', 'pp_np_n', true, false ) . '<button type="submit" class="button" name="pp_np_save" value="1">שמירה</button></form>'
		. '<p style="color:#667;font-size:13px">את מצב כל הזמנה אפשר לראות תמיד ב<a href="' . esc_url( wc_get_account_endpoint_url( 'orders' ) ) . '">ההזמנות שלי</a>.</p>';
} );
add_filter( 'woocommerce_email_enabled_customer_completed_order', function ( $on, $o ) {
	return ( $o instanceof WC_Order && $o->get_user_id() && ! pp_np( $o->get_user_id(), 'email' ) ) ? false : $on;
}, 30, 2 );
/* בפרופיל המשתמש בממשק הניהול – מתי אישר תקנון / דיוור */
add_action( 'show_user_profile', 'pp_cons_admin_row' );
add_action( 'edit_user_profile', 'pp_cons_admin_row' );
function pp_cons_admin_row( $u ) {
	echo '<h2>הסכמות והתראות</h2><table class="form-table"><tr><th>אישור תקנון</th><td>' . esc_html( get_user_meta( $u->ID, 'pp_terms_at', true ) ?: '—' ) . '</td></tr><tr><th>דיוור שיווקי</th><td>' . ( pp_np( $u->ID, 'mkt' ) ? 'כן, מ-' . esc_html( get_user_meta( $u->ID, 'pp_mkt_at', true ) ) : 'לא' ) . '</td></tr><tr><th>עדכוני הזמנה</th><td>מייל: ' . ( pp_np( $u->ID, 'email' ) ? 'כן' : 'לא' ) . ' · וואטסאפ: ' . ( pp_np( $u->ID, 'wa' ) ? 'כן' : 'לא' ) . '</td></tr></table>';
}

/* ---------- מצב הזמנה לכל ההזמנות (גם מהאתר) – ללקוח בחשבון שלו, ולחנות באפליקציה ---------- */
function pp_order_stage( $o ) {
	$k = (string) $o->get_meta( '_pp_stage' );
	if ( ! $k ) { $k = $o->has_status( 'completed' ) ? 'done' : ( $o->has_status( array( 'processing', 'on-hold', 'pending' ) ) ? 'received' : '' ); }
	return $k;
}
function pp_order_tracker( $o ) {
	if ( $o->has_status( array( 'cancelled', 'failed', 'refunded' ) ) ) { return ''; }
	$k = pp_order_stage( $o );
	if ( ! $k ) { return ''; }
	return '<h2 class="woocommerce-column__title">מצב ההזמנה</h2>' . pp_bill_tracker_html( array( 'stage' => $k, 'stage_t' => (array) $o->get_meta( '_pp_stage_t' ) ) );
}
add_action( 'woocommerce_order_details_before_order_table', function ( $o ) { if ( $o ) { echo pp_order_tracker( $o ); } }, 5 );
add_filter( 'woocommerce_my_account_my_orders_columns', function ( $c ) {
	$n = array();
	foreach ( $c as $k => $v ) { $n[ $k ] = $v; if ( 'order-status' === $k ) { $n['pp-stage'] = 'מצב'; } }
	return $n;
}, 20 );
add_action( 'woocommerce_my_account_my_orders_column_pp-stage', function ( $o ) {
	$S = pp_bill_stages(); $k = pp_order_stage( $o );
	echo esc_html( ( $k && ! $o->has_status( array( 'cancelled', 'failed', 'refunded' ) ) ) ? $S[ $k ][0] : '—' );
} );
/* הזמנות מהאתר – לאפליקציה */
function pp_web_order_row( $o ) {
	$items = array();
	foreach ( $o->get_items() as $it ) { $items[] = $it->get_name() . ' ×' . $it->get_quantity(); }
	$uid = $o->get_user_id();
	return array(
		'id' => $o->get_id(), 'no' => $o->get_order_number(), 'created' => $o->get_date_created() ? $o->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
		'status' => $o->get_status(), 'status_l' => wc_get_order_status_name( $o->get_status() ), 'total' => (float) $o->get_total(),
		'name' => trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ), 'phone' => $o->get_billing_phone(), 'email' => $o->get_billing_email(),
		'addr' => trim( ( $o->get_shipping_address_1() ?: $o->get_billing_address_1() ) . ' ' . ( $o->get_shipping_address_2() ?: $o->get_billing_address_2() ) ), 'city' => $o->get_shipping_city() ?: $o->get_billing_city(),
		'note' => $o->get_customer_note(), 'pay' => $o->get_payment_method_title(), 'items' => $items, 'uid' => $uid,
		'stage' => pp_order_stage( $o ), 'stage_t' => (array) $o->get_meta( '_pp_stage_t' ),
		'np' => array( 'email' => $uid ? pp_np( $uid, 'email' ) : true, 'wa' => $uid ? pp_np( $uid, 'wa' ) : true ),
		'url' => $o->get_view_order_url(),
	);
}
function pp_web_orders( WP_REST_Request $r ) {
	$args = array( 'limit' => 30, 'page' => max( 1, (int) $r['page'] ), 'orderby' => 'date', 'order' => 'DESC', 'paginate' => true, 'type' => 'shop_order' );
	$args['status'] = $r['status'] ? array( sanitize_key( $r['status'] ) ) : array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled' );
	$res = wc_get_orders( $args );
	$out = array();
	$s   = trim( (string) $r['s'] );
	foreach ( $res->orders as $o ) {
		if ( 'pp_store' === $o->get_created_via() ) { continue; }
		$row = pp_web_order_row( $o );
		if ( '' !== $s ) {
			$hay = $row['no'] . ' ' . $row['name'] . ' ' . $row['phone'] . ' ' . pp_phone_norm( $row['phone'] ) . ' ' . $row['email'] . ' ' . $row['city'] . ' ' . implode( ' ', $row['items'] );
			$qq  = preg_match( '/^[\d\s\-+()]+$/', $s ) ? pp_phone_norm( $s ) : $s;
			if ( ! pp_smart_score( array_values( array_filter( explode( ' ', pp_norm( $qq ) ), 'strlen' ) ), pp_norm( $hay ), pp_norm( $row['no'] . ' ' . $row['name'] ) ) ) { continue; }
		}
		$out[] = $row;
	}
	return array( 'items' => $out, 'pages' => (int) $res->max_num_pages, 'total' => (int) $res->total );
}
function pp_web_order_stage( WP_REST_Request $r ) {
	$o = wc_get_order( (int) $r['id'] );
	$S = pp_bill_stages();
	$k = (string) $r['stage'];
	if ( ! $o || ! isset( $S[ $k ] ) ) { return new WP_Error( 'pp_bad', 'בקשה לא תקינה', array( 'status' => 400 ) ); }
	$t       = (array) $o->get_meta( '_pp_stage_t' );
	$t[ $k ] = current_time( 'mysql' );
	$o->update_meta_data( '_pp_stage', $k );
	$o->update_meta_data( '_pp_stage_t', $t );
	$u = wp_get_current_user();
	$o->add_order_note( 'מצב ההזמנה: ' . $S[ $k ][0] . ( $u && $u->ID ? ' (' . $u->display_name . ')' : '' ) );
	$o->save();
	if ( 'out' === $k && $o->has_status( array( 'pending', 'on-hold' ) ) ) { $o->update_status( 'processing' ); }
	if ( 'done' === $k && ! $o->has_status( 'completed' ) ) { $o->update_status( 'completed', 'ההזמנה סופקה' ); }
	$row  = pp_web_order_row( wc_get_order( $o->get_id() ) );
	$uid  = $o->get_user_id();
	$mail = $o->get_billing_email();
	// ב"סופקה" יוצא המייל של "הזמנה הושלמה" (עם הנקודות) – לא שולחים כפול
	if ( $r['notify'] && 'done' !== $k && is_email( $mail ) && ( ! $uid || pp_np( $uid, 'email' ) ) ) {
		$html = '<div dir="rtl" style="font-family:Arial,sans-serif;font-size:15px;color:#1d2b25"><h2 style="color:#1f6b4f;margin:0 0 8px">' . esc_html( $S[ $k ][0] ) . '</h2><p>שלום' . ( $row['name'] ? ' ' . esc_html( $row['name'] ) : '' ) . ',</p><p>' . esc_html( $S[ $k ][1] ) . '</p>'
			. pp_bill_tracker_html( array( 'stage' => $k, 'stage_t' => $t ) ) . '<p>הזמנה מס׳ ' . esc_html( $row['no'] ) . ' · סה״כ ₪' . esc_html( number_format( $row['total'], 2 ) ) . '</p>'
			. ( $uid ? '<p><a href="' . esc_url( $row['url'] ) . '">לצפייה בהזמנה ובמצב שלה בחשבון שלך</a></p>' : '' ) . '<p style="color:#667;font-size:13px">' . esc_html( get_bloginfo( 'name' ) ) . '</p></div>';
		if ( wp_mail( $mail, 'עדכון הזמנה מס׳ ' . $row['no'] . ': ' . $S[ $k ][0] . ' – ' . get_bloginfo( 'name' ), $html, array( 'Content-Type: text/html; charset=UTF-8' ) ) ) { $o->add_order_note( 'נשלח מייל ללקוח: ' . $S[ $k ][0] ); $row['mailed'] = $mail; }
	}
	return $row;
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'pp/v1', '/web-orders', array( 'methods' => 'GET', 'permission_callback' => function () { return pp_can_prices(); }, 'callback' => 'pp_web_orders' ) );
	register_rest_route( 'pp/v1', '/web-orders/(?P<id>\d+)/stage', array( 'methods' => 'POST', 'permission_callback' => function () { return pp_can_prices(); }, 'callback' => 'pp_web_order_stage' ) );
} );
/* במייל "הושלמה" של כל הזמנה מהאתר – מצב ההזמנה ונקודות */
add_action( 'woocommerce_email_after_order_table', function ( $o, $sent_to_admin ) {
	if ( $sent_to_admin || ! ( $o instanceof WC_Order ) || 'pp_store' === $o->get_created_via() || ! $o->has_status( 'completed' ) ) { return; }
	echo pp_bill_tracker_html( array( 'stage' => 'done', 'stage_t' => (array) $o->get_meta( '_pp_stage_t' ) ) );
	$uid = $o->get_user_id();
	if ( $uid && function_exists( 'pp_rw_points' ) && defined( 'PP_RW_SHEKELS_PER_POINT' ) ) {
		$e = (int) $o->get_meta( 'pp_rw_earned' ); $pts = $e > 0 ? $e : (int) floor( pp_rw_order_base( $o ) / PP_RW_SHEKELS_PER_POINT ); $bal = pp_rw_points( $uid ) + ( $e > 0 ? 0 : $pts );
		if ( $pts > 0 ) { echo '<div style="padding:12px;background:#e7f4ec;border-radius:8px;margin:10px 0">⭐ <strong>מועדון הנקודות:</strong> נצברו לכם ' . (int) $pts . ' נקודות על ההזמנה. יתרת הנקודות שלכם: <strong>' . (int) $bal . '</strong>.</div>'; }
	}
}, 25, 2 );

/* ---------- מחיקת מותג שלם (מהאפליקציה) ---------- */
function pp_brand_delete( WP_REST_Request $r ) {
	$id   = (int) $r['id'];
	$mode = 'trash' === $r['mode'] ? 'trash' : 'keep';
	$t    = get_term( $id, 'product_brand' );
	if ( ! $t || is_wp_error( $t ) ) { return new WP_Error( 'pp_bad', 'המותג לא נמצא', array( 'status' => 404 ) ); }
	$ids = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'posts_per_page' => -1, 'fields' => 'ids', 'tax_query' => array( array( 'taxonomy' => 'product_brand', 'field' => 'term_id', 'terms' => $id ) ) ) );
	$tr = 0; $un = 0;
	foreach ( $ids as $pid ) {
		if ( 'trash' === $mode ) {
			if ( wp_trash_post( $pid ) ) { $tr++; pp_act( $pid, get_the_title( $pid ), 'עבר לפח (מחיקת המותג ' . $t->name . ')' ); }
		} else {
			wp_remove_object_terms( $pid, $id, 'product_brand' ); $un++;
		}
	}
	// להסיר את המותג מרשימות המותגים של הספקים
	$sup = get_option( 'pp_suppliers', array() );
	if ( is_array( $sup ) ) { foreach ( $sup as $k => $v ) { if ( ! empty( $v['brands'] ) ) { $sup[ $k ]['brands'] = array_values( array_diff( array_map( 'intval', (array) $v['brands'] ), array( $id ) ) ); } } update_option( 'pp_suppliers', $sup, false ); }
	$d = wp_delete_term( $id, 'product_brand' );
	if ( is_wp_error( $d ) || ! $d ) { return new WP_Error( 'pp_bad', 'מחיקת המותג נכשלה', array( 'status' => 500 ) ); }
	pp_act( 0, $t->name, 'המותג נמחק' . ( 'trash' === $mode ? ' – ' . $tr . ' מוצרים עברו לפח' : ' – ' . $un . ' מוצרים נשארו בלי מותג' ) );
	if ( function_exists( 'pp_search_flush' ) ) { pp_search_flush(); }
	delete_transient( 'pp_deal_ids' );
	return array( 'ok' => 1, 'trashed' => $tr, 'unlinked' => $un );
}
add_action( 'rest_api_init', function () {
	register_rest_route( 'pp/v1', '/brand-delete', array( 'methods' => 'POST', 'permission_callback' => function () { return pp_can_edit_products(); }, 'callback' => 'pp_brand_delete' ) );
} );
