<?php
/* Live in pp-store-ui.php (end of file). Note: pp_prices_row() in pp-store-ui.php also got 'scan' => pp_scanned_label( $p->get_id() ). */
/* ===== סימון "נסרק מהמלאי" + מה חסר במוצרים שנפתחו מסריקה (11.12) ===== */
/* מוצר שנסרק באפליקציה מהמדף = הכי מדויק (ברקוד אמיתי מהמלאי). נשמר במטא _pp_scanned (זמן) ו-_pp_scanned_by (מי). */
function pp_scan_mark( $pid, $vid = 0, $t = '', $u = '' ) {
	$pid = (int) $pid;
	if ( ! $pid ) { return; }
	if ( '' === $u ) { $cu = wp_get_current_user(); $u = ( $cu && $cu->ID ) ? $cu->display_name : ''; }
	if ( '' === $t ) { $t = current_time( 'mysql' ); }
	foreach ( array_filter( array( $pid, (int) $vid ) ) as $id ) {
		if ( ! get_post_meta( $id, '_pp_scanned', true ) ) { update_post_meta( $id, '_pp_scanned_first', $t ); }
		update_post_meta( $id, '_pp_scanned', $t );
		update_post_meta( $id, '_pp_scanned_by', $u );
	}
}
function pp_scanned_label( $id ) {
	$t = (string) get_post_meta( $id, '_pp_scanned', true );
	if ( '' === $t ) { return ''; }
	$u = (string) get_post_meta( $id, '_pp_scanned_by', true );
	return mysql2date( 'd/m/Y', $t ) . ( '' !== $u ? ' · ' . $u : '' );
}
/* ברקוד ששויך למוצר אחרי סריקה (ברקוד שנמצא בתור הסריקות) – גם הוא נסרק מהמלאי */
function pp_scan_meta_hook( $mid, $oid, $key, $val ) {
	if ( '_global_unique_id' !== $key && '_sku' !== $key ) { return; }
	$val = (string) $val;
	if ( ! preg_match( '/^\d{8,14}$/', $val ) ) { return; }
	$q = (array) get_option( 'pp_scan_queue', array() );
	if ( ! isset( $q[ $val ] ) ) { return; }
	$post = get_post( $oid );
	if ( ! $post ) { return; }
	$qt = isset( $q[ $val ]['t'] ) ? (string) $q[ $val ]['t'] : '';
	$qu = isset( $q[ $val ]['u'] ) ? (string) $q[ $val ]['u'] : '';
	if ( 'מערכת' === $qu ) { return; }
	if ( 'product_variation' === $post->post_type ) { pp_scan_mark( (int) $post->post_parent, (int) $oid, $qt, $qu ); }
	elseif ( 'product' === $post->post_type ) { pp_scan_mark( (int) $oid, 0, $qt, $qu ); }
}
add_action( 'added_post_meta', 'pp_scan_meta_hook', 10, 4 );
add_action( 'updated_post_meta', 'pp_scan_meta_hook', 10, 4 );
/* יש למוצר (או לאחד הגדלים) ברקוד? */
function pp_has_barcode( $pid ) {
	global $wpdb;
	$ids = array( (int) $pid );
	$p   = wc_get_product( $pid );
	if ( $p && $p->is_type( 'variable' ) ) { $ids = array_merge( $ids, array_map( 'intval', $p->get_children() ) ); }
	$in = implode( ',', $ids );
	return (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->postmeta} WHERE post_id IN ($in) AND meta_key IN ('_global_unique_id','_sku') AND meta_value REGEXP '^[0-9]{8,14}$' LIMIT 1" );
}
/* מה באמת חסר במוצר שנפתח מסריקה: מחיר מכירה, תמונה, תיאור */
function pp_scan_missing( $pid ) {
	$p = wc_get_product( $pid );
	if ( ! $p ) { return array(); }
	$m = array();
	if ( $p->is_type( 'variable' ) ) {
		foreach ( $p->get_children() as $vid ) { $v = wc_get_product( $vid ); if ( $v && '' === (string) $v->get_regular_price() ) { $m[] = 'מחיר'; break; } }
	} elseif ( '' === (string) $p->get_regular_price() ) { $m[] = 'מחיר'; }
	if ( ! $p->get_image_id() ) { $m[] = 'תמונה'; }
	if ( mb_strlen( trim( wp_strip_all_tags( $p->get_description() ) ) ) < 80 ) { $m[] = 'תיאור'; }
	if ( ! $m && get_post_meta( $pid, '_pp_needinfo', true ) ) { delete_post_meta( $pid, '_pp_needinfo' ); }
	return $m;
}
/* מילוי לאחור (פעם אחת): כל מה שכבר נסרק – מתור הסריקות ומיומן הסריקות */
add_action( 'admin_init', function () {
	if ( get_option( 'pp_scanned_bf_1112b' ) ) { return; }
	global $wpdb;
	$find = function ( $code ) use ( $wpdb ) {
		$t = ltrim( (string) $code, '0' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT p.ID, p.post_type, p.post_parent FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ('_global_unique_id','_sku') AND m.meta_value <> '' AND ( m.meta_value = %s OR TRIM(LEADING '0' FROM m.meta_value) = %s ) AND p.post_type IN ('product','product_variation') AND p.post_status <> 'trash' LIMIT 1", $code, $t ) );
	};
	$ev = array();
	foreach ( (array) get_option( 'pp_scan_log', array() ) as $e ) { if ( ! empty( $e['n'] ) && 'מערכת' !== $e['u'] ) { $ev[] = array( $e['c'], $e['t'], $e['u'] ); } }
	foreach ( (array) get_option( 'pp_scan_queue', array() ) as $c => $e ) { if ( 'מערכת' !== $e['u'] ) { $ev[] = array( $c, $e['t'], $e['u'] ); } }
	usort( $ev, function ( $a, $b ) { return strcmp( $a[1], $b[1] ); } );
	foreach ( $ev as $e ) {
		$r = $find( $e[0] );
		if ( ! $r ) { continue; }
		if ( 'product_variation' === $r->post_type ) { pp_scan_mark( (int) $r->post_parent, (int) $r->ID, $e[1], $e[2] ); } else { pp_scan_mark( (int) $r->ID, 0, $e[1], $e[2] ); }
	}
	update_option( 'pp_scanned_bf_1112b', current_time( 'mysql' ), false );
} );
/* ניהול > מוצרים: עמודת "נסרק מהמלאי" + סינון */
add_filter( 'manage_edit-product_columns', function ( $cols ) {
	$out = array();
	foreach ( $cols as $k => $v ) { $out[ $k ] = $v; if ( 'name' === $k ) { $out['pp_scanned'] = 'נסרק מהמלאי'; } }
	if ( ! isset( $out['pp_scanned'] ) ) { $out['pp_scanned'] = 'נסרק מהמלאי'; }
	return $out;
}, 30 );
add_action( 'manage_product_posts_custom_column', function ( $col, $pid ) {
	if ( 'pp_scanned' !== $col ) { return; }
	$l = pp_scanned_label( $pid );
	echo $l ? '<span style="display:inline-block;background:#e3f2fd;color:#0d47a1;border-radius:6px;padding:2px 8px;font-weight:600;white-space:nowrap">📦 נסרק</span><br><small>' . esc_html( $l ) . '</small>' : '<span style="color:#bbb">—</span>';
}, 10, 2 );
add_action( 'admin_head', function () {
	$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $s && 'edit-product' === $s->id ) { echo '<style>.column-pp_scanned{width:110px}</style>'; }
} );
add_action( 'restrict_manage_posts', function ( $pt ) {
	if ( 'product' !== $pt ) { return; }
	$v = isset( $_GET['pp_scanned'] ) ? sanitize_key( $_GET['pp_scanned'] ) : '';
	echo '<select name="pp_scanned"><option value="">כל המוצרים (סריקה)</option><option value="1"' . selected( $v, '1', false ) . '>נסרקו מהמלאי</option><option value="0"' . selected( $v, '0', false ) . '>לא נסרקו</option></select>';
} );
add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || 'product' !== $q->get( 'post_type' ) || ! isset( $_GET['pp_scanned'] ) || '' === $_GET['pp_scanned'] ) { return; }
	$mq   = (array) $q->get( 'meta_query' );
	$mq[] = array( 'key' => '_pp_scanned', 'compare' => '1' === $_GET['pp_scanned'] ? 'EXISTS' : 'NOT EXISTS' );
	$q->set( 'meta_query', $mq );
} );

/* סריקה מהמלאי של ברקוד שנמצא רק בפח: המוצר חוזר מהפח (תמיר 11.12 – "תמיד תבדוק גם בפח"). מפורסם רק אם יש לו תמונה. */
function pp_scan_restore_trash( $c, $t ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT p.ID, p.post_type, p.post_parent FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key IN ('_global_unique_id','_sku') AND m.meta_value <> '' AND ( m.meta_value = %s OR TRIM(LEADING '0' FROM m.meta_value) = %s ) AND p.post_type IN ('product','product_variation') LIMIT 5",
		$c,
		$t
	) );
	foreach ( $rows as $x ) {
		$pid = 'product_variation' === $x->post_type ? (int) $x->post_parent : (int) $x->ID;
		if ( 'trash' !== get_post_status( $pid ) ) { continue; }
		wp_untrash_post( $pid );
		if ( 'product_variation' === $x->post_type && 'trash' === get_post_status( (int) $x->ID ) ) { wp_untrash_post( (int) $x->ID ); }
		$p = wc_get_product( $pid );
		if ( ! $p ) { continue; }
		$p->set_status( $p->get_image_id() ? 'publish' : 'draft' );
		$p->save();
		pp_act( $pid, $p->get_name(), 'הוחזר מהפח בסריקת ברקוד ' . $c . ( $p->get_image_id() ? ' (פורסם בחנות)' : ' (במחסן – אין תמונה)' ) );
		return true;
	}
	return false;
}
