<?php
/* Appended to the end of pp-store-ui/pp-store-ui.php on the live site (11.12.26).
 * Promo product 11596: customer picks how many Puffy cans of each flavor (must total 24). */

/* ===== מבצע 11596: בחירת כמות פחיות Puffy לפי טעם (תמיר 11.12) ===== */
function pp_cans_cfg() {
	return array(
		'pid'     => 11596,
		'total'   => 24,
		'flavors' => array( 'chicken' => 'עוף', 'beef' => 'בקר', 'beefliver' => 'בקר וכבד', 'lamb' => 'כבש' ),
	);
}
function pp_cans_parts( $arr ) {
	$c = pp_cans_cfg(); $parts = array();
	foreach ( (array) $arr as $k => $v ) { if ( isset( $c['flavors'][ $k ] ) && (int) $v > 0 ) { $parts[] = $c['flavors'][ $k ] . ': ' . (int) $v; } }
	return implode( ', ', $parts );
}
add_action( 'woocommerce_before_add_to_cart_button', function () {
	global $product; $c = pp_cans_cfg();
	if ( ! $product || (int) $product->get_id() !== $c['pid'] ) { return; }
	$def = (int) floor( $c['total'] / count( $c['flavors'] ) );
	echo '<div class="pp-cans" data-total="' . (int) $c['total'] . '"><div class="pp-cans-h">בחירת טעמי הפחיות (סה"כ ' . (int) $c['total'] . ' פחיות)</div>';
	foreach ( $c['flavors'] as $k => $lbl ) {
		echo '<div class="pp-cans-r"><span>' . esc_html( $lbl ) . '</span><span class="pp-cans-q"><button type="button" class="pp-cans-m" aria-label="פחות">−</button><input type="number" name="pp_cans[' . esc_attr( $k ) . ']" min="0" max="' . (int) $c['total'] . '" step="1" value="' . $def . '" inputmode="numeric" aria-label="' . esc_attr( $lbl ) . '"><button type="button" class="pp-cans-p" aria-label="יותר">+</button></span></div>';
	}
	echo '<div class="pp-cans-s">נבחרו <b class="pp-cans-n">' . (int) $c['total'] . '</b> מתוך ' . (int) $c['total'] . ' <span class="pp-cans-e">– יש להשלים בדיוק ל-' . (int) $c['total'] . '</span></div></div>';
	echo '<style>.pp-cans{border:1px solid #d6e9df;border-radius:12px;padding:12px 14px;margin:0 0 14px;background:#f6fbf8;width:100%}.pp-cans-h{font-weight:700;margin-bottom:6px}.pp-cans-r{display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px dashed #e3efe8}.pp-cans-q{display:inline-flex;align-items:center;gap:6px;direction:ltr}.pp-cans-q button{width:32px;height:32px;border:1px solid #1d815d;border-radius:8px;background:#fff;color:#1d815d;font-size:18px;line-height:1;padding:0;cursor:pointer;min-height:0}.pp-cans-q input{width:52px!important;height:32px;min-height:0;text-align:center;border:1px solid #cfd8d3;border-radius:8px;padding:0!important;-moz-appearance:textfield}.pp-cans-q input::-webkit-inner-spin-button,.pp-cans-q input::-webkit-outer-spin-button{-webkit-appearance:none;margin:0}.pp-cans-s{margin-top:8px;font-size:14px}.pp-cans-e{display:none}.pp-cans.bad .pp-cans-s{color:#c0392b;font-weight:700}.pp-cans.bad .pp-cans-e{display:inline}</style>';
	echo '<script>(function(){var w=document.querySelector(".pp-cans");if(!w)return;var T=+w.getAttribute("data-total");var ins=w.querySelectorAll("input");function sum(){var s=0;ins.forEach(function(i){var v=parseInt(i.value,10);if(isNaN(v)||v<0)v=0;s+=v;});w.querySelector(".pp-cans-n").textContent=s;w.classList.toggle("bad",s!==T);return s;}w.addEventListener("click",function(e){var b=e.target.closest("button");if(!b)return;e.preventDefault();var i=b.parentNode.querySelector("input");var v=parseInt(i.value,10)||0;v+=b.classList.contains("pp-cans-p")?1:-1;if(v<0)v=0;if(v>T)v=T;i.value=v;sum();});w.addEventListener("input",sum);var f=w.closest("form");if(f)f.addEventListener("submit",function(e){if(sum()!==T){e.preventDefault();e.stopImmediatePropagation();w.scrollIntoView({behavior:"smooth",block:"center"});}},true);sum();})();</script>';
} );
add_filter( 'woocommerce_add_to_cart_validation', function ( $ok, $pid, $qty = 1, $vid = 0 ) {
	$c = pp_cans_cfg();
	if ( (int) $pid !== $c['pid'] ) { return $ok; }
	$in = isset( $_POST['pp_cans'] ) ? (array) wp_unslash( $_POST['pp_cans'] ) : array();
	$sum = 0;
	foreach ( $c['flavors'] as $k => $l ) { $sum += max( 0, (int) ( isset( $in[ $k ] ) ? $in[ $k ] : 0 ) ); }
	if ( $sum !== (int) $c['total'] ) {
		wc_add_notice( 'יש לבחור בדיוק ' . (int) $c['total'] . ' פחיות לפי טעם (נבחרו ' . $sum . ').', 'error' );
		return false;
	}
	return $ok;
}, 10, 4 );
add_filter( 'woocommerce_add_cart_item_data', function ( $data, $pid, $vid = 0 ) {
	$c = pp_cans_cfg();
	if ( (int) $pid !== $c['pid'] || ! isset( $_POST['pp_cans'] ) ) { return $data; }
	$in = (array) wp_unslash( $_POST['pp_cans'] ); $out = array();
	foreach ( $c['flavors'] as $k => $l ) { $v = max( 0, (int) ( isset( $in[ $k ] ) ? $in[ $k ] : 0 ) ); if ( $v ) { $out[ $k ] = $v; } }
	$data['pp_cans'] = $out;
	return $data;
}, 10, 3 );
add_filter( 'woocommerce_get_item_data', function ( $items, $ci ) {
	if ( ! empty( $ci['pp_cans'] ) ) { $items[] = array( 'key' => 'פחיות Puffy', 'value' => pp_cans_parts( $ci['pp_cans'] ) ); }
	return $items;
}, 10, 2 );
add_action( 'woocommerce_checkout_create_order_line_item', function ( $item, $key, $values ) {
	if ( ! empty( $values['pp_cans'] ) ) { $item->add_meta_data( 'פחיות Puffy', pp_cans_parts( $values['pp_cans'] ), true ); }
}, 10, 3 );
/* ===== סוף מבצע 11596 ===== */
