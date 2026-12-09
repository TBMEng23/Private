<?php
// מקטע "מבצעי מתנה בקנייה + באנרים" – מודבק בסוף pp-store-ui.php

/* =====================================================================
 * מבצעי מתנה בקנייה + באנרים (09.12.26, תמיר)
 * מעל 300 ₪ – צנצנת Maximus מתנה; מעל 250 ₪ – חטיף מתנה (חתול: פרמיו ליקוויד סטיקס, כלב: נובילוס).
 * הסכום נספר אחרי הנחות ולפני משלוח. מתנה אחת להזמנה. אין כפל מבצעים (עם קופון – בלי מתנה).
 * המתנה נרשמת בהזמנה כשורת "מתנה" ב-0 ₪ (fee) – החנות מצרפת את המוצר באריזה.
 * באנרים: shortcode [pp_promo_banners] בראש דף הבית; מבצעי המתנה מוצגים רק בתאריכי המבצע.
 * ===================================================================== */
function pp_promo_active() {
	$tz  = wp_timezone();
	$now = new DateTime( 'now', $tz );
	return $now >= new DateTime( '2026-12-09 00:00:00', $tz ) && $now <= new DateTime( '2026-12-31 23:59:59', $tz );
}
function pp_promo_tiers() {
	return array(
		array( 'min' => 300, 'key' => 'jar',   'label' => 'צנצנת חטיפי Maximus לכלב 400 גרם' ),
		array( 'min' => 250, 'key' => 'snack', 'label' => '' ), // נקבע לפי החיה בסל
	);
}
function pp_promo_cart_amount( $cart ) {
	return (float) $cart->get_cart_contents_total() + (float) $cart->get_cart_contents_tax();
}
function pp_promo_cart_pet( $cart ) {
	$cats = 0; $dogs = 0;
	foreach ( $cart->get_cart() as $it ) {
		$pid = ! empty( $it['product_id'] ) ? $it['product_id'] : 0;
		if ( ! $pid ) { continue; }
		$q = (int) $it['quantity'];
		$terms = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'ids' ) );
		foreach ( (array) $terms as $t ) {
			$anc = array_merge( array( (int) $t ), array_map( 'intval', get_ancestors( $t, 'product_cat' ) ) );
			if ( in_array( 29, $anc, true ) ) { $cats += $q; break; }
			if ( in_array( 16, $anc, true ) ) { $dogs += $q; break; }
		}
	}
	return $cats > $dogs ? 'cat' : 'dog';
}
function pp_promo_gift_for_cart( $cart ) {
	if ( ! pp_promo_active() || ! $cart || $cart->is_empty() ) { return null; }
	if ( count( $cart->get_applied_coupons() ) ) { return null; }
	$amt = pp_promo_cart_amount( $cart );
	foreach ( pp_promo_tiers() as $t ) {
		if ( $amt >= $t['min'] ) {
			if ( 'snack' === $t['key'] ) {
				$t['label'] = 'cat' === pp_promo_cart_pet( $cart ) ? 'חטיף פרמיו ליקוויד סטיקס לחתול' : 'חטיף נובילוס לכלב 80 גרם';
			}
			return $t;
		}
	}
	return null;
}
add_action( 'woocommerce_cart_calculate_fees', function ( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() ) { return; }
	$g = pp_promo_gift_for_cart( $cart );
	if ( $g ) {
		$cart->add_fee( '🎁 מתנה: ' . $g['label'], 0, false );
	}
}, 20 );
// הודעה בסל ובקופה: כמה חסר למתנה
function pp_promo_progress_notice() {
	if ( ! pp_promo_active() || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) { return; }
	$cart = WC()->cart;
	if ( count( $cart->get_applied_coupons() ) ) {
		echo '<div class="pp-gift-bar"><span>🎁 מבצעי המתנה לא חלים יחד עם קופון הנחה (אין כפל מבצעים).</span></div>';
		return;
	}
	$amt = pp_promo_cart_amount( $cart );
	$fmt = function ( $n ) { return wc_price( ceil( $n ) ); };
	if ( $amt >= 300 ) {
		$msg = 'מעולה! צנצנת חטיפי Maximus מתנה מצטרפת להזמנה שלכם 🎉';
		$pct = 100;
	} elseif ( $amt >= 250 ) {
		$msg = 'חטיף מתנה כבר בסל 🎉 עוד ' . $fmt( 300 - $amt ) . ' ומקבלים במקומו צנצנת חטיפי Maximus';
		$pct = $amt / 300 * 100;
	} else {
		$msg = 'עוד ' . $fmt( 250 - $amt ) . ' ומקבלים חטיף מתנה + משלוח חינם';
		$pct = $amt / 250 * 100;
	}
	echo '<div class="pp-gift-bar"><span>' . wp_kses_post( $msg ) . '</span><i style="--p:' . esc_attr( round( $pct ) ) . '%"></i></div>';
}
add_action( 'woocommerce_before_cart', 'pp_promo_progress_notice', 5 );
add_action( 'woocommerce_before_checkout_form', 'pp_promo_progress_notice', 5 );
add_action( 'wp_head', function () {
	if ( ! function_exists( 'is_cart' ) || ! ( is_cart() || is_checkout() ) ) { return; }
	echo '<style>.pp-gift-bar{background:#eaf5ef;border:2px solid #1d815d;border-radius:12px;padding:12px 16px;margin:0 0 18px;font:600 16px/1.5 Assistant,Arial,sans-serif;color:#0f5c41}.pp-gift-bar i{display:block;height:8px;border-radius:9px;background:#cfe3d8;margin-top:8px;position:relative;overflow:hidden}.pp-gift-bar i::after{content:"";position:absolute;inset:0;inset-inline-end:auto;width:var(--p);background:linear-gradient(90deg,#1d815d,#f4c430);border-radius:9px}</style>';
} );

// באנרים בדף הבית
add_shortcode( 'pp_promo_banners', function () {
	$u    = content_url( 'uploads/' );
	$logo = $u . '2026/11/pet-products-logo.png';
	$shop = esc_url( home_url( '/shop/' ) );
	$slides = array();
	if ( pp_promo_active() ) {
		$slides[] = '<section class="ppg a"><div class="paws"></div><div class="txt"><span class="logo"><img src="' . esc_url( $logo ) . '" alt="Pet Products"></span><br><span class="tag">מתנה בקנייה · לזמן מוגבל</span><h3>מזמינים מעל 300 ₪?<br><b>צנצנת חטיפים עלינו!</b></h3><p class="sub">צנצנת חטיפי Maximus לכלב מצטרפת להזמנה שלכם, בלי תוספת תשלום. וכמובן גם משלוח חינם.</p><a class="cta" href="' . $shop . '">לחנות ←</a></div><div class="art"><div class="stamp"><div><span>0 ₪</span>במתנה</div></div><div class="card"><img src="' . esc_url( $u . '2026/11/ppn-max-duck-dumbbell.jpg' ) . '" alt="צנצנת חטיפי Maximus לכלב" loading="lazy"></div></div><p class="fine">בתוקף עד 31.12.26 או עד גמר המלאי · בהזמנות באתר בלבד · מתנה אחת להזמנה · הסכום נספר אחרי הנחות ולפני דמי משלוח · אין כפל מבצעים.</p></section>';
		$slides[] = '<section class="ppg b"><div class="paws"></div><div class="txt"><span class="logo"><img src="' . esc_url( $logo ) . '" alt="Pet Products"></span><br><span class="tag">רק עכשיו</span><h3>עוברים את 250 ₪,<br><b>מקבלים חטיף מתנה</b></h3><p class="sub">ליקוויד סטיקס לחתול או חטיף נובילוס לכלב, לפי מה שיש לכם בבית. ומעל 250 ₪ גם המשלוח עלינו.</p><a class="cta" href="' . $shop . '">לקנות עכשיו ←</a></div><div class="art"><div class="stamp"><div><span dir="ltr">+1</span>חטיף</div></div><div class="card two"><img src="' . esc_url( $u . '2026/12/7290020160133.webp' ) . '" alt="פרמיו ליקוויד סטיקס לחתול" loading="lazy"><img src="' . esc_url( $u . '2026/12/D7A1D795D7A9D799-D7A1D79CD79ED795D79F.jpg' ) . '" alt="נובילוס חטיף לכלב" loading="lazy"></div></div><p class="fine">בתוקף עד 31.12.26 או עד גמר המלאי · בהזמנות באתר בלבד · חטיף אחד להזמנה, לפי סוג החיה · הסכום נספר אחרי הנחות ולפני דמי משלוח · אין כפל מבצעים.</p></section>';
	}
	{ // מועדון – לכולם, כמו החלון הקופץ
		$slides[] = '<section class="ppg c"><div class="paws"></div><div class="txt"><span class="logo"><img src="' . esc_url( $logo ) . '" alt="Pet Products"></span><br><span class="tag">מועדון הלקוחות</span><h3>מצטרפים למועדון,<br><b>מקבלים 10% הנחה</b></h3><p class="sub">על הרכישה הראשונה באתר. ההרשמה בחינם, וגם צוברים נקודות על כל קנייה.</p><a class="cta" href="#club" onclick="if(window.ppClubOpen){ppClubOpen();return false;}">להצטרפות ←</a></div><div class="art"><div class="big">10<small>%</small></div></div><p class="fine">ההנחה לשימוש חד־פעמי, לא כולל מוצרים במבצע.</p></section>';
	}
	if ( ! $slides ) { return ''; }
	$dots = '';
	foreach ( $slides as $i => $s ) { $dots .= '<button type="button" aria-label="באנר ' . ( $i + 1 ) . '"' . ( 0 === $i ? ' class="on"' : '' ) . '></button>'; }
	ob_start(); ?>
<style>
.ppp{max-width:1200px;margin:0 auto 22px;position:relative}
.ppp .trk{display:flex;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;border-radius:18px;gap:0}
.ppp .trk::-webkit-scrollbar{display:none}
.ppp .sl{flex:0 0 100%;scroll-snap-align:start;container-type:inline-size;min-width:0}
.ppp .dots{display:flex;justify-content:center;gap:8px;margin-top:10px}
.ppp .dots button{width:11px;height:11px;border-radius:50%;border:0;padding:0;background:#c5d6cc;cursor:pointer}
.ppp .dots button.on{background:#1d815d;width:26px;border-radius:9px}
.ppg{position:relative;overflow:hidden;height:100%;background:#1d815d;color:#fff;display:grid;grid-template-columns:1.25fr 1fr;align-items:center;gap:20px;padding:clamp(22px,3.4vw,46px);font-family:Assistant,Arial,sans-serif;isolation:isolate;direction:rtl;text-align:right}
.ppg::before{content:"";position:absolute;inset:auto -10% -55% 35%;height:120%;background:radial-gradient(closest-side,#2a9b70 0,transparent 100%);z-index:-1}
.ppg .paws{position:absolute;inset:0;z-index:-1;opacity:.09;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='90' height='90' viewBox='0 0 90 90'%3E%3Cg fill='%23fff'%3E%3Cellipse cx='45' cy='55' rx='12' ry='10'/%3E%3Ccircle cx='31' cy='40' r='5'/%3E%3Ccircle cx='40' cy='33' r='5'/%3E%3Ccircle cx='51' cy='33' r='5'/%3E%3Ccircle cx='60' cy='40' r='5'/%3E%3C/g%3E%3C/svg%3E");background-size:90px}
.ppg .logo{background:#fff;border-radius:12px;padding:6px 12px;display:inline-block;margin-bottom:14px}
.ppg .logo img{display:block;height:44px;width:auto}
.ppg .tag{display:inline-block;background:#141414;color:#f4c430;font:700 15px/1 Rubik,Assistant,sans-serif;padding:8px 14px;border-radius:999px;margin-bottom:12px}
.ppg h3{font:900 clamp(30px,4.4vw,56px)/1.05 Rubik,Assistant,sans-serif;margin:0 0 10px;color:#fff;text-wrap:balance}
.ppg h3 b{color:#f4c430}
.ppg .sub{font-size:clamp(17px,1.7vw,21px);margin:0 0 18px;max-width:34ch;color:#fff}
.ppg .cta{display:inline-flex;align-items:center;gap:8px;background:#fff;color:#0f5c41!important;font:800 18px/1 Assistant,sans-serif;padding:14px 26px;border-radius:10px;text-decoration:none;min-height:48px}
.ppg .cta:hover{background:#f4c430;color:#141414!important}
.ppg .fine{grid-column:1/-1;font-size:13px;opacity:.85;margin:4px 0 0;border-top:1px solid rgba(255,255,255,.25);padding-top:10px;color:#fff}
.ppg .art{position:relative;display:grid;place-items:center}
.ppg .card{background:#fff;border-radius:22px;padding:18px;box-shadow:0 18px 30px rgba(0,0,0,.28);transform:rotate(-3deg);max-width:320px;width:100%;display:flex;gap:10px;justify-content:center}
.ppg .card img{display:block;width:100%;height:240px;object-fit:contain;min-width:0}
.ppg .card.two img{width:50%}
.ppg .stamp{position:absolute;z-index:2;top:2%;inset-inline-start:2%;width:96px;height:96px;border-radius:50%;background:#141414;color:#fff;display:grid;place-items:center;text-align:center;font:900 15px/1.05 Rubik,Assistant,sans-serif;transform:rotate(-10deg);border:3px dashed #f4c430}
.ppg .stamp span{display:block;font-size:30px;color:#f4c430}
.ppg.b{background:#141414}
.ppg.b::before{background:radial-gradient(closest-side,#1d815d 0,transparent 100%);opacity:.7}
.ppg.b h3 b{color:#7fe0b4}
.ppg.b .tag{background:#1d815d;color:#fff}
.ppg.b .cta{background:#1d815d;color:#fff!important}
.ppg.b .stamp{background:#1d815d}
.ppg.c{background:linear-gradient(135deg,#1d815d,#0f5c41)}
.ppg .big{font:900 clamp(90px,12vw,170px)/.9 Rubik,Assistant,sans-serif;color:#fff;text-shadow:0 10px 0 rgba(0,0,0,.25)}
.ppg .big small{font-size:.45em;color:#f4c430}
@container (max-width:700px){
 .ppg{grid-template-columns:1fr;text-align:center;gap:6px}
 .ppg .art{order:-1}.ppg .card{max-width:230px;padding:12px}.ppg .card img{height:150px}.ppg .big{font-size:96px}
 .ppg h3{font-size:30px}.ppg .sub{font-size:16px;margin:0 auto 14px}.ppg .tag{font-size:13px}
 .ppg .stamp{width:70px;height:70px;font-size:12px}.ppg .stamp span{font-size:20px}
 .ppg .logo{display:none}.ppg .card img{height:130px}.ppg .fine{font-size:12px}
}
@media (prefers-reduced-motion:reduce){.ppp .trk{scroll-behavior:auto}}
</style>
<div class="ppp" dir="rtl"><div class="trk"><?php foreach ( $slides as $s ) { echo '<div class="sl">' . $s . '</div>'; } ?></div><?php if ( count( $slides ) > 1 ) { echo '<div class="dots">' . $dots . '</div>'; } ?></div>
<script>(function(){var r=document.currentScript.previousElementSibling,t=r.querySelector('.trk'),d=r.querySelectorAll('.dots button'),n=d.length,i=0,tm;if(!n)return;function go(k){i=(k+n)%n;t.scrollTo({left:-i*t.clientWidth*(getComputedStyle(t).direction==='rtl'?1:-1),behavior:'smooth'});}function mark(){var k=Math.round(Math.abs(t.scrollLeft)/t.clientWidth);i=k;d.forEach(function(b,j){b.classList.toggle('on',j===k);});}d.forEach(function(b,j){b.addEventListener('click',function(){go(j);reset();});});t.addEventListener('scroll',function(){clearTimeout(t._s);t._s=setTimeout(mark,80);});function reset(){clearInterval(tm);if(!matchMedia('(prefers-reduced-motion:reduce)').matches)tm=setInterval(function(){go(i+1);},7000);}t.addEventListener('pointerdown',reset);reset();})();</script>
<?php
	return ob_get_clean();
} );
