<?php
/* Appended to the end of pp-store-ui/pp-store-ui.php on the live site (11.12.26).
 * Product pages (incl. promo bundles such as 11596): a line under "הוספה לסל" showing how many
 * club points this purchase earns, linked to the customer club. Uses the existing points system
 * (PP_RW_SHEKELS_PER_POINT, pp_rw_points). Updates live with quantity and chosen variation. */

/* ===== שורת נקודות מועדון ליד "הוספה לסל" (תמיר 11.12) ===== */
add_action( 'woocommerce_after_add_to_cart_form', function () {
	global $product;
	if ( ! $product || ! defined( 'PP_RW_SHEKELS_PER_POINT' ) || ! $product->is_purchasable() ) { return; }
	$per = (float) PP_RW_SHEKELS_PER_POINT;
	if ( $per <= 0 ) { return; }
	$price = (float) wc_get_price_to_display( $product );
	if ( $price <= 0 ) { return; }
	$in   = is_user_logged_in();
	$link = $in ? wc_get_account_endpoint_url( 'my-points' ) : wc_get_page_permalink( 'myaccount' ) . '#ppc-register';
	$cta  = $in ? 'הנקודות שלי' : 'הצטרפות חינם למועדון';
	echo '<div class="pp-pts" data-per="' . esc_attr( $per ) . '" data-price="' . esc_attr( $price ) . '">'
		. '<span class="pp-pts-i" aria-hidden="true">⭐</span>'
		. '<span class="pp-pts-t"></span>'
		. '<a class="pp-pts-a" href="' . esc_url( $link ) . '"' . ( $in ? '' : ' data-club="1"' ) . '>' . esc_html( $cta ) . ' ←</a>'
		. '</div>';
	echo '<style>.pp-pts{display:flex;flex-wrap:wrap;align-items:center;gap:6px 8px;margin:12px 0 0;padding:10px 14px;border-radius:10px;background:#fff8e6;border:1px solid #f1dca4;color:#5a4410;font-size:15px;line-height:1.45;width:100%;box-sizing:border-box}.pp-pts-t{flex:1 1 0;min-width:0}@media(max-width:600px){.pp-pts-a{flex-basis:100%;padding-inline-start:26px}}.pp-pts-t b{color:#0e4329}.pp-pts-a{color:#1d815d;font-weight:700;text-decoration:underline;white-space:nowrap}.pp-pts+.pp-delivery{margin-top:10px}</style>';
	echo '<script>(function(){var w=document.currentScript.previousElementSibling.previousElementSibling;if(!w||!w.classList.contains("pp-pts"))return;var per=+w.getAttribute("data-per"),price=+w.getAttribute("data-price"),t=w.querySelector(".pp-pts-t");'
		. 'function qty(){var q=document.querySelector("form.cart input.qty");var v=q?parseInt(q.value,10):1;return isNaN(v)||v<1?1:v;}'
		. 'function draw(){var n=Math.floor(price*qty()/per+1e-9);if(n>0){t.innerHTML="ברכישה הזו תצברו <b>"+(n===1?"נקודה אחת":n+" נקודות")+"</b> במועדון הלקוחות (שווי "+n+" ₪ הנחה בקנייה הבאה)";}else{t.innerHTML="במועדון הלקוחות צוברים <b>נקודה על כל "+per+" ₪</b> בהזמנה, וכל נקודה שווה 1 ₪ הנחה";}}'
		. 'document.addEventListener("input",function(e){if(e.target.matches&&e.target.matches("form.cart input.qty"))draw();});document.addEventListener("change",function(e){if(e.target.matches&&e.target.matches("form.cart input.qty"))draw();});document.addEventListener("click",function(e){if(e.target.closest&&e.target.closest("form.cart .quantity"))setTimeout(draw,0);});'
		. 'if(window.jQuery){jQuery(document).on("found_variation","form.variations_form",function(e,v){if(v&&v.display_price){price=+v.display_price;draw();}});}'
		. 'var a=w.querySelector(".pp-pts-a");if(a.getAttribute("data-club")){a.addEventListener("click",function(e){var f=document.getElementById("ppc-fab");if(f){e.preventDefault();f.click();}});}'
		. 'draw();})();</script>';
} );
