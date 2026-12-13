<?php
/* Appended to pp-store-ui/pp-store-ui.php on the live site (11.12.26, generalized 13.12.26).
 * Promo bundles: customer picks how many of each flavor. Config per product id in pp_cans_all():
 * 11596 = 24 Puffy cans, 11661 = 4 Puffy cans, 11662 = 10 Belly Welly trays. */

/* ===== מבצעי מארזים: בחירת כמות לפי טעם (11596 תמיר 11.12; 11661, 11662 תמיר 13.12) ===== */
function pp_cans_all() {
	return array(
		11596 => array( 'total' => 24, 'unit' => 'פחיות', 'meta' => 'פחיות Puffy', 'head' => 'בחירת טעמי הפחיות',
			'flavors' => array( 'chicken' => 'עוף', 'beef' => 'בקר', 'beefliver' => 'בקר וכבד', 'lamb' => 'כבש' ) ),
		11661 => array( 'total' => 4, 'unit' => 'פחיות', 'meta' => 'פחיות Puffy', 'head' => 'בחירת טעמי הפחיות',
			'flavors' => array( 'chicken' => 'עוף', 'beef' => 'בקר', 'beefliver' => 'בקר וכבד', 'lamb' => 'כבש' ) ),
		11662 => array( 'total' => 10, 'unit' => 'מגשים', 'meta' => 'מגשי Belly Welly', 'head' => 'בחירת טעמי המגשים',
			'flavors' => array( 'beef' => 'בקר', 'fish' => 'דגים', 'chicken' => 'עוף' ) ),
	);
}
function pp_cans_cfg( $pid ) {
	$all = pp_cans_all(); $pid = (int) $pid;
	return isset( $all[ $pid ] ) ? $all[ $pid ] : null;
}
function pp_cans_parts( $arr, $pid = 11596 ) {
	$c = pp_cans_cfg( $pid ); if ( ! $c ) { $c = pp_cans_cfg( 11596 ); }
	$parts = array();
	foreach ( (array) $arr as $k => $v ) { if ( isset( $c['flavors'][ $k ] ) && (int) $v > 0 ) { $parts[] = $c['flavors'][ $k ] . ': ' . (int) $v; } }
	return implode( ', ', $parts );
}
add_action( 'woocommerce_before_add_to_cart_button', function () {
	global $product;
	if ( ! $product ) { return; }
	$c = pp_cans_cfg( $product->get_id() );
	if ( ! $c ) { return; }
	$T = (int) $c['total']; $n = count( $c['flavors'] ); $base = (int) floor( $T / $n ); $rest = $T - $base * $n; $i = 0;
	echo '<div class="pp-cans" data-total="' . $T . '"><div class="pp-cans-h">' . esc_html( $c['head'] ) . ' (סה"כ ' . $T . ' ' . esc_html( $c['unit'] ) . ')</div>';
	foreach ( $c['flavors'] as $k => $lbl ) {
		$def = $base + ( $i < $rest ? 1 : 0 ); $i++;
		echo '<div class="pp-cans-r"><span>' . esc_html( $lbl ) . '</span><span class="pp-cans-q"><button type="button" class="pp-cans-m" aria-label="פחות">−</button><input type="number" name="pp_cans[' . esc_attr( $k ) . ']" min="0" max="' . $T . '" step="1" value="' . $def . '" inputmode="numeric" aria-label="' . esc_attr( $lbl ) . '"><button type="button" class="pp-cans-p" aria-label="יותר">+</button></span></div>';
	}
	echo '<div class="pp-cans-s">נבחרו <b class="pp-cans-n">' . $T . '</b> מתוך ' . $T . ' <span class="pp-cans-e">– יש להשלים בדיוק ל-' . $T . '</span></div></div>';
	echo '<style>.pp-cans{border:1px solid #d6e9df;border-radius:12px;padding:12px 14px;margin:0 0 14px;background:#f6fbf8;width:100%}.pp-cans-h{font-weight:700;margin-bottom:6px}.pp-cans-r{display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px dashed #e3efe8}.pp-cans-q{display:inline-flex;align-items:center;gap:6px;direction:ltr}.pp-cans-q button{width:32px;height:32px;border:1px solid #1d815d;border-radius:8px;background:#fff;color:#1d815d;font-size:18px;line-height:1;padding:0;cursor:pointer;min-height:0}.pp-cans-q input{width:52px!important;height:32px;min-height:0;text-align:center;border:1px solid #cfd8d3;border-radius:8px;padding:0!important;-moz-appearance:textfield}.pp-cans-q input::-webkit-inner-spin-button,.pp-cans-q input::-webkit-outer-spin-button{-webkit-appearance:none;margin:0}.pp-cans-s{margin-top:8px;font-size:14px}.pp-cans-e{display:none}.pp-cans.bad .pp-cans-s{color:#c0392b;font-weight:700}.pp-cans.bad .pp-cans-e{display:inline}</style>';
	echo '<script>(function(){var w=document.querySelector(".pp-cans");if(!w)return;var T=+w.getAttribute("data-total");var ins=w.querySelectorAll("input");function sum(){var s=0;ins.forEach(function(i){var v=parseInt(i.value,10);if(isNaN(v)||v<0)v=0;s+=v;});w.querySelector(".pp-cans-n").textContent=s;w.classList.toggle("bad",s!==T);return s;}w.addEventListener("click",function(e){var b=e.target.closest("button");if(!b)return;e.preventDefault();var i=b.parentNode.querySelector("input");var v=parseInt(i.value,10)||0;v+=b.classList.contains("pp-cans-p")?1:-1;if(v<0)v=0;if(v>T)v=T;i.value=v;sum();});w.addEventListener("input",sum);var f=w.closest("form");if(f)f.addEventListener("submit",function(e){if(sum()!==T){e.preventDefault();e.stopImmediatePropagation();w.scrollIntoView({behavior:"smooth",block:"center"});}},true);sum();})();</script>';
} );
add_filter( 'woocommerce_add_to_cart_validation', function ( $ok, $pid, $qty = 1, $vid = 0 ) {
	$c = pp_cans_cfg( $pid );
	if ( ! $c ) { return $ok; }
	$in = isset( $_POST['pp_cans'] ) ? (array) wp_unslash( $_POST['pp_cans'] ) : array();
	$sum = 0;
	foreach ( $c['flavors'] as $k => $l ) { $sum += max( 0, (int) ( isset( $in[ $k ] ) ? $in[ $k ] : 0 ) ); }
	if ( $sum !== (int) $c['total'] ) {
		wc_add_notice( 'יש לבחור בדיוק ' . (int) $c['total'] . ' ' . $c['unit'] . ' לפי טעם (נבחרו ' . $sum . ').', 'error' );
		return false;
	}
	return $ok;
}, 10, 4 );
add_filter( 'woocommerce_add_cart_item_data', function ( $data, $pid, $vid = 0 ) {
	$c = pp_cans_cfg( $pid );
	if ( ! $c || ! isset( $_POST['pp_cans'] ) ) { return $data; }
	$in = (array) wp_unslash( $_POST['pp_cans'] ); $out = array();
	foreach ( $c['flavors'] as $k => $l ) { $v = max( 0, (int) ( isset( $in[ $k ] ) ? $in[ $k ] : 0 ) ); if ( $v ) { $out[ $k ] = $v; } }
	$data['pp_cans'] = $out;
	return $data;
}, 10, 3 );
add_filter( 'woocommerce_get_item_data', function ( $items, $ci ) {
	if ( ! empty( $ci['pp_cans'] ) ) {
		$pid = isset( $ci['product_id'] ) ? (int) $ci['product_id'] : 11596; $c = pp_cans_cfg( $pid );
		$items[] = array( 'key' => $c ? $c['meta'] : 'טעמים', 'value' => pp_cans_parts( $ci['pp_cans'], $pid ) );
	}
	return $items;
}, 10, 2 );
add_action( 'woocommerce_checkout_create_order_line_item', function ( $item, $key, $values ) {
	if ( ! empty( $values['pp_cans'] ) ) {
		$pid = isset( $values['product_id'] ) ? (int) $values['product_id'] : 11596; $c = pp_cans_cfg( $pid );
		$item->add_meta_data( $c ? $c['meta'] : 'טעמים', pp_cans_parts( $values['pp_cans'], $pid ), true );
	}
}, 10, 3 );
/* ===== סוף מבצעי מארזים ===== */
