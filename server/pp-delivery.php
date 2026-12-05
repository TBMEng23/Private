
/* ---------- זמן אספקה: "זמן אספקה מהיר של 1-3 ימי עסקים" (תמיר 05.12) ---------- */
function pp_delivery_txt() { return 'זמן אספקה מהיר של 1-3 ימי עסקים'; }
function pp_delivery_box() { return '<div class="pp-delivery" style="margin:12px 0;padding:10px 14px;border-radius:10px;background:#eef7f1;border:1px solid #cfe6d8;color:#1e5b3a;font-weight:600;font-size:15px">🚚 ' . esc_html( pp_delivery_txt() ) . '</div>'; }
add_action( 'woocommerce_single_product_summary', function () { echo pp_delivery_box(); }, 31 );
add_action( 'woocommerce_before_cart', function () { echo pp_delivery_box(); } );
add_action( 'woocommerce_before_checkout_form', function () { echo pp_delivery_box(); }, 5 );
add_filter( 'render_block', function ( $html, $block ) {
	if ( is_admin() || empty( $block['blockName'] ) ) { return $html; }
	if ( in_array( $block['blockName'], array( 'woocommerce/cart', 'woocommerce/checkout' ), true ) ) { return pp_delivery_box() . $html; }
	return $html;
}, 10, 2 );
add_filter( 'woocommerce_thankyou_order_received_text', function ( $t ) { return $t . ' ' . pp_delivery_txt() . '.'; }, 20 );
add_action( 'woocommerce_email_before_order_table', function ( $order, $sent_to_admin, $plain_text ) {
	if ( $sent_to_admin ) { return; }
	echo $plain_text ? "\n" . pp_delivery_txt() . ".\n\n" : '<p style="font-weight:bold">🚚 ' . esc_html( pp_delivery_txt() ) . '.</p>';
}, 5, 3 );
