/* =====================================================================
 * מבצעי מתנה בקנייה + באנרים (09.12.26, תמיר)
 * מעל 300 ₪ – צנצנת Maximus מתנה (שורת "מתנה" ב-0 ₪, החנות מצרפת את הצנצנת באריזה).
 * מעל 250 ₪ – חטיף לבחירה: הלקוח מוסיף לעגלה חטיף עם התגית gift-snack (נובילוס 80 גרם / פרמיו ליקוויד סטיקס),
 *   וחטיף אחד מקבל זיכוי מלא אוטומטית (שורת זיכוי). 250 ₪ נספרים בלי החטיפים האלה, אחרי הנחות ולפני משלוח.
 *   חטיף נוסף – בתשלום. להוספה/הסרה של חטיף מהמבצע: להוסיף/להסיר לו את התגית "חטיף מתנה במבצע 250".
 * מתנה אחת להזמנה (מעל 300 – הצנצנת). אין כפל מבצעים: עם קופון – בלי מתנה (תמיר 09.12).
 * באנרים: shortcode [pp_promo_banners] בדף הבית. אין תאריך סיום (תמיר 09.12) – לכיבוי: pp_promo_active ל-return false.
 * ===================================================================== */
function pp_promo_active() {
	$tz  = wp_timezone();
	$now = new DateTime( 'now', $tz );
	return $now >= new DateTime( '2026-12-09 00:00:00', $tz ); // בלי תאריך סיום – עד שתמיר יגיד (09.12)
}
function pp_promo_is_gift_snack( $it ) {
	$pid = ! empty( $it['product_id'] ) ? (int) $it['product_id'] : 0;
	return $pid && has_term( 'gift-snack', 'product_tag', $pid );
}
// סכום העגלה בלי החטיפים שבמבצע (אחרי הנחות, לפני משלוח)
function pp_promo_cart_amount( $cart ) {
	$amt = (float) $cart->get_cart_contents_total() + (float) $cart->get_cart_contents_tax();
	foreach ( $cart->get_cart() as $it ) {
		if ( pp_promo_is_gift_snack( $it ) ) {
			$amt -= (float) $it['line_total'] + (float) $it['line_tax'];
		}
	}
	return max( 0, $amt );
}
// החטיף הזול ביותר שבמבצע שיש בעגלה: array( שם, מחיר ליחידה )
function pp_promo_snack_in_cart( $cart ) {
	$best = null;
	foreach ( $cart->get_cart() as $it ) {
		$q = (int) $it['quantity'];
		if ( $q < 1 || ! pp_promo_is_gift_snack( $it ) ) { continue; }
		$unit = ( (float) $it['line_total'] + (float) $it['line_tax'] ) / $q;
		if ( $unit > 0 && ( ! $best || $unit < $best[1] ) ) {
			$best = array( $it['data']->get_name(), $unit );
		}
	}
	return $best;
}
function pp_promo_snacks_url() {
	$l = get_term_link( 'gift-snack', 'product_tag' );
	return is_wp_error( $l ) ? home_url( '/shop/' ) : $l;
}
add_action( 'woocommerce_cart_calculate_fees', function ( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() ) { return; }
	if ( ! pp_promo_active() || ! $cart || $cart->is_empty() || count( $cart->get_applied_coupons() ) ) { return; }
	$amt = pp_promo_cart_amount( $cart );
	if ( $amt >= 300 ) {
		$cart->add_fee( '🎁 מתנה: צנצנת חטיפי Maximus לכלב 400 גרם', 0, false );
	} elseif ( $amt >= 250 ) {
		$s = pp_promo_snack_in_cart( $cart );
		if ( $s ) {
			$cart->add_fee( '🎁 חטיף מתנה: ' . $s[0], -1 * round( $s[1], 2 ), false );
		}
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
	$amt  = pp_promo_cart_amount( $cart );
	$fmt  = function ( $n ) { return wc_price( ceil( $n ) ); };
	$link = '<a href="' . esc_url( pp_promo_snacks_url() ) . '">חטיף נובילוס לכלב או פרמיו ליקוויד סטיקס לחתול</a>';
	if ( $amt >= 300 ) {
		$msg = 'מעולה! צנצנת חטיפי Maximus מתנה מצטרפת להזמנה שלכם 🎉';
		$pct = 100;
	} elseif ( $amt >= 250 ) {
		$msg = pp_promo_snack_in_cart( $cart )
			? 'החטיף שבחרתם קיבל זיכוי מלא 🎉 עוד ' . $fmt( 300 - $amt ) . ' ומקבלים במקומו צנצנת חטיפי Maximus'
			: 'עברתם 250 ₪! הוסיפו לעגלה ' . $link . ' בטעם לבחירתכם, והוא יקבל זיכוי מלא 🎉';
		$pct = $amt / 300 * 100;
	} else {
		$msg = 'עוד ' . $fmt( 250 - $amt ) . ' (בלי החטיף) ומקבלים ' . $link . ' במתנה + משלוח חינם';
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
		$slides[] = '<section class="ppg a"><div class="paws"></div><div class="txt"><span class="logo"><img src="' . esc_url( $logo ) . '" alt="Pet Products"></span><br><span class="tag">מתנה בקנייה · לזמן מוגבל</span><h3>מזמינים מעל 300 ₪?<br><b>צנצנת חטיפים עלינו!</b></h3><p class="sub">צנצנת חטיפי Maximus לכלב מצטרפת להזמנה שלכם, בלי תוספת תשלום. וכמובן גם משלוח חינם.</p><a class="cta" href="' . $shop . '">לחנות ←</a></div><div class="art"><div class="stamp"><div><span>מתנה</span></div></div><div class="card"><img src="' . esc_url( $u . '2026/12/7290006750037.png' ) . '" alt="צנצנת חטיפי Maximus לכלב" loading="lazy"></div></div><p class="fine">עד גמר המלאי · בהזמנות באתר בלבד · מתנה אחת להזמנה · הסכום נספר אחרי הנחות ולפני דמי משלוח · אין כפל מבצעים.</p></section>';
		$slides[] = '<section class="ppg b"><div class="paws"></div><div class="txt"><span class="logo"><img src="' . esc_url( $logo ) . '" alt="Pet Products"></span><br><span class="tag">רק עכשיו</span><h3>עוברים את 250 ₪,<br><b>מקבלים חטיף מתנה</b></h3><p class="sub">ליקוויד סטיקס לחתול או חטיף נובילוס לכלב, לפי מה שיש לכם בבית. טעם לפי בחירתכם: תוסיפו לעגלה, וכשהעגלה תעבור 250 ₪ תקבלו זיכוי על החטיף אוטומטית.</p><a class="cta" href="' . esc_url( pp_promo_snacks_url() ) . '">לחטיפים במבצע ←</a></div><div class="art"><div class="stamp"><div><span>מתנה</span></div></div><div class="card two"><img src="' . esc_url( $u . '2026/12/7290018516058-cut.png' ) . '" alt="פרמיו ליקוויד סטיקס לחתול" loading="lazy"><img src="' . esc_url( $u . '2026/12/p2245-cut.png' ) . '" alt="נובילוס חטיף לכלב" loading="lazy"></div></div><p class="fine">עד גמר המלאי · בהזמנות באתר בלבד · זיכוי על חטיף אחד בהזמנה, חטיף נוסף בתשלום · 250 ₪ נספרים בלי החטיף, אחרי הנחות ולפני דמי משלוח · אין כפל מבצעים.</p></section>';
	}
	// מבצעים חמים: כל מוצר שמופיע בדף /sales/ (אותה רשימה כמו [sale_products]) נכנס לקרוסלה אוטומטית (תמיר 11.12)
	if ( function_exists( 'wc_get_product_ids_on_sale' ) ) {
		$sale_ids = array_slice( array_reverse( wc_get_product_ids_on_sale() ), 0, 60 );
		$seen     = array();
		foreach ( $sale_ids as $sid ) {
			$sp = wc_get_product( $sid );
			if ( ! $sp ) { continue; }
			if ( $sp->get_parent_id() ) { $sp = wc_get_product( $sp->get_parent_id() ); }
			if ( ! $sp || isset( $seen[ $sp->get_id() ] ) || 'publish' !== $sp->get_status() || ! $sp->is_visible() || ! $sp->is_on_sale() ) { continue; }
			$seen[ $sp->get_id() ] = 1;
			if ( $sp->is_type( 'variable' ) ) {
				$reg = (float) $sp->get_variation_regular_price( 'min' );
				$now = (float) $sp->get_variation_sale_price( 'min' );
			} else {
				$reg = (float) $sp->get_regular_price();
				$now = (float) $sp->get_sale_price();
			}
			if ( $now <= 0 ) { $now = (float) $sp->get_price(); }
			$fmt  = function ( $v ) { return ( floor( $v ) == $v ? number_format( $v, 0 ) : number_format( $v, 2 ) ) . ' ₪'; };
			$save = ( $reg > $now && $now > 0 ) ? '<span class="save">חוסכים ' . $fmt( $reg - $now ) . ' (' . round( ( $reg - $now ) / $reg * 100 ) . '%)</span>' : '';
			$to   = $sp->get_date_on_sale_to();
			if ( ! $to && $sp->is_type( 'variable' ) ) { foreach ( $sp->get_children() as $cid ) { $cv = wc_get_product( $cid ); if ( $cv && $cv->get_date_on_sale_to() ) { $to = $cv->get_date_on_sale_to(); break; } } }
			$fine = ( $to ? 'המבצע בתוקף עד ' . $to->date_i18n( 'd.m' ) . ' או ' : '' ) . 'עד גמר המלאי · בהזמנות באתר בלבד.';
			$img  = $sp->get_image_id() ? wp_get_attachment_image_url( $sp->get_image_id(), 'woocommerce_single' ) : '';
			$link = esc_url( get_permalink( $sp->get_id() ) );
			$slides[] = '<section class="ppg d"><div class="paws"></div><div class="txt"><span class="tag">מבצעים חמים 🔥</span><h3>' . esc_html( wp_strip_all_tags( $sp->get_name() ) ) . '</h3><p class="pr"><b>' . $fmt( $now ) . '</b>' . $save . '</p><a class="cta" href="' . $link . '">למבצע ←</a></div><div class="art">' . ( $img ? '<a class="card" href="' . $link . '"><img src="' . esc_url( $img ) . '" alt="' . esc_attr( $sp->get_name() ) . '" loading="lazy"></a>' : '' ) . '</div><p class="fine">' . esc_html( $fine ) . '</p></section>';
		}
	}
	{ // מועדון – לכולם, כמו החלון הקופץ
		$slides[] = '<section class="ppg c"><div class="paws"></div><div class="txt"><span class="logo"><img src="' . esc_url( $logo ) . '" alt="Pet Products"></span><br><span class="tag">מועדון הלקוחות</span><h3>מצטרפים למועדון,<br><b>מקבלים 10% הנחה</b></h3><p class="sub">על הרכישה הראשונה באתר. ההרשמה בחינם, וגם צוברים נקודות על כל קנייה.</p><a class="cta" href="#club" onclick="if(window.ppClubOpen){ppClubOpen();return false;}">להצטרפות ←</a></div><div class="art"><div class="big">10<small>%</small></div></div><p class="fine">ההנחה לשימוש חד־פעמי, לא כולל מוצרים במבצע.</p></section>';
	}
	if ( ! $slides ) { return ''; }
	$dots = '';
	foreach ( $slides as $i => $s ) { $dots .= '<button type="button" aria-label="באנר ' . ( $i + 1 ) . '"' . ( 0 === $i ? ' class="on"' : '' ) . '></button>'; }
	ob_start(); ?>
<style>
.ppp{max-width:1290px;margin:0 auto 22px;position:relative}
.ppp .trk{display:flex;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;gap:16px}
.ppp .ppg{border-radius:18px}
.ppp .trk::-webkit-scrollbar{display:none}
.ppp .sl{flex:0 0 calc((100% - 32px)/3);scroll-snap-align:start;container-type:inline-size;min-width:0;display:flex}
.ppp .sl>.ppg{flex:1}
@media(max-width:1000px){.ppp .sl{flex-basis:calc((100% - 16px)/2)}}
@media(max-width:640px){.ppp .sl{flex-basis:100%}}
.ppp .dots button[hidden]{display:none}
.ppp .dots{display:flex;justify-content:center;gap:8px;margin-top:10px}
.ppp .dots button{width:11px;height:11px;border-radius:50%;border:0;padding:0;background:#c5d6cc;cursor:pointer}
.ppp .dots button.on{background:#1d815d;width:26px;border-radius:9px}
.ppg{position:relative;overflow:hidden;height:100%;background:#1d815d;color:#fff;display:grid;grid-template-columns:1.25fr 1fr;align-items:center;gap:16px;padding:clamp(18px,2.4vw,30px);font-family:Assistant,Arial,sans-serif;isolation:isolate;direction:rtl;text-align:right}
.ppg::before{content:"";position:absolute;inset:auto -10% -55% 35%;height:120%;background:radial-gradient(closest-side,#2a9b70 0,transparent 100%);z-index:-1}
.ppg .paws{position:absolute;inset:0;z-index:-1;opacity:.09;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='90' height='90' viewBox='0 0 90 90'%3E%3Cg fill='%23fff'%3E%3Cellipse cx='45' cy='55' rx='12' ry='10'/%3E%3Ccircle cx='31' cy='40' r='5'/%3E%3Ccircle cx='40' cy='33' r='5'/%3E%3Ccircle cx='51' cy='33' r='5'/%3E%3Ccircle cx='60' cy='40' r='5'/%3E%3C/g%3E%3C/svg%3E");background-size:90px}
.ppg .logo{background:#fff;border-radius:10px;padding:4px 10px;display:inline-block;margin-bottom:8px}
.ppg .logo img{display:block;height:32px;width:auto}
.ppg .tag{display:inline-block;background:#141414;color:#f4c430;font:700 13px/1 Rubik,Assistant,sans-serif;padding:6px 12px;border-radius:999px;margin-bottom:8px}
.ppg h3{font:900 clamp(26px,3.2vw,40px)/1.05 Rubik,Assistant,sans-serif;margin:0 0 10px;color:#fff;text-wrap:balance}
.ppg h3 b{color:#f4c430}
.ppg .sub{font-size:clamp(15px,1.4vw,17px);margin:0 0 12px;max-width:34ch;color:#fff}
.ppg .cta{display:inline-flex;align-items:center;gap:8px;background:#fff;color:#0f5c41!important;font:800 16px/1 Assistant,sans-serif;padding:10px 20px;border-radius:10px;text-decoration:none;min-height:44px}
.ppg .cta:hover{background:#f4c430;color:#141414!important}
.ppg .fine{grid-column:1/-1;font-size:12px;opacity:.85;margin:2px 0 0;border-top:1px solid rgba(255,255,255,.25);padding-top:8px;color:#fff}
.ppg .art{position:relative;display:grid;place-items:center}
.ppg .card{background:none;padding:0;max-width:320px;width:100%;display:flex;gap:14px;justify-content:center;align-items:flex-end}
.ppg .card img{display:block;width:100%;height:180px;object-fit:contain;min-width:0;filter:drop-shadow(0 10px 12px rgba(0,0,0,.35))}
.ppg .card.two img{width:50%}
.ppg .stamp{position:absolute;z-index:2;top:2%;inset-inline-start:2%;width:74px;height:74px;border-radius:50%;background:#141414;color:#fff;display:grid;place-items:center;text-align:center;font:900 12px/1.05 Rubik,Assistant,sans-serif;transform:rotate(-10deg);border:3px dashed #f4c430}
.ppg .stamp span{display:block;font-size:22px;color:#f4c430}
.ppg.b{background:#141414}
.ppg.b::before{background:radial-gradient(closest-side,#1d815d 0,transparent 100%);opacity:.7}
.ppg.b h3 b{color:#7fe0b4}
.ppg.b .tag{background:#1d815d;color:#fff}
.ppg.b .cta{background:#1d815d;color:#fff!important}
.ppg.b .stamp{background:#1d815d}
.ppg.c{background:linear-gradient(135deg,#1d815d,#0f5c41)}
.ppg .big{font:900 clamp(80px,9vw,120px)/.9 Rubik,Assistant,sans-serif;color:#fff;text-shadow:0 10px 0 rgba(0,0,0,.25)}
.ppg .big small{font-size:.45em;color:#f4c430}
@container (max-width:700px){
 .ppg{grid-template-columns:1fr;text-align:center;gap:6px}
 .ppg .art{order:-1}.ppg .card{max-width:230px}.ppg .card img{height:130px}.ppg.b .card{padding-inline-start:44px;box-sizing:border-box;max-width:250px}.ppg .big{font-size:80px}
 .ppg h3{font-size:26px}.ppg .sub{font-size:15px;margin:0 auto 10px}.ppg .tag{font-size:12px}
 .ppg .stamp{width:62px;height:62px;font-size:11px}.ppg .stamp span{font-size:18px}
 .ppg .logo{display:none}.ppg .card img{height:110px}.ppg .fine{font-size:12px}
}
.ppg.d{background:#eef6f2;color:#0e4329;border:2px solid #1d815d}
.ppg.d::before{background:radial-gradient(closest-side,#d3ebdf 0,transparent 100%)}
.ppg.d .paws{filter:invert(1);opacity:.05}
.ppg.d .tag{background:#e8336d;color:#fff}
.ppg.d h3{color:#0e4329;font-size:clamp(19px,1.9vw,24px);line-height:1.25;margin-bottom:8px}
.ppg.d .pr{margin:0 0 12px;display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.ppg.d .pr b{font:900 clamp(30px,3vw,40px)/1 Rubik,Assistant,sans-serif;color:#1d815d}
.ppg.d .save{background:#e8336d;color:#fff;font:800 14px/1 Assistant,sans-serif;padding:6px 10px;border-radius:999px}
.ppg.d .cta{background:#1d815d;color:#fff!important}
.ppg.d .fine{color:#0e4329;border-top-color:rgba(14,67,41,.2)}
.ppg.d .card img{height:220px;filter:none;mix-blend-mode:multiply}
@container (max-width:700px){.ppg.d .card img{height:170px}.ppg.d h3{font-size:19px}.ppg.d .pr{justify-content:center}}
@media (prefers-reduced-motion:reduce){.ppp .trk{scroll-behavior:auto}}
</style>
<div class="ppp" dir="rtl"><div class="trk"><?php foreach ( $slides as $s ) { echo '<div class="sl">' . $s . '</div>'; } ?></div><?php if ( count( $slides ) > 1 ) { echo '<div class="dots">' . $dots . '</div>'; } ?></div>
<script>(function(){var r=document.currentScript.previousElementSibling,t=r.querySelector('.trk'),s=t.children,d=r.querySelectorAll('.dots button'),dw=r.querySelector('.dots'),n=s.length,i=0,tm,P=1;if(!dw)return;var rtl=getComputedStyle(t).direction==='rtl';function step(){return s.length>1?Math.abs(s[1].offsetLeft-s[0].offsetLeft):t.clientWidth;}function layout(){var v=Math.max(1,Math.round((t.clientWidth+16)/step()));P=Math.max(1,n-v+1);d.forEach(function(b,j){b.hidden=j>=P;});dw.style.display=P>1?'':'none';if(i>=P)i=0;reset();}function go(k){i=(k+P)%P;t.scrollTo({left:(rtl?-1:1)*i*step(),behavior:'smooth'});}function mark(){var k=Math.min(P-1,Math.round(Math.abs(t.scrollLeft)/step()));i=k;d.forEach(function(b,j){b.classList.toggle('on',j===k);});}d.forEach(function(b,j){b.addEventListener('click',function(){go(j);reset();});});t.addEventListener('scroll',function(){clearTimeout(t._s);t._s=setTimeout(mark,80);});function reset(){clearInterval(tm);if(P>1&&!matchMedia('(prefers-reduced-motion:reduce)').matches)tm=setInterval(function(){go(i+1);},7000);}t.addEventListener('pointerdown',reset);addEventListener('resize',function(){clearTimeout(t._r);t._r=setTimeout(layout,150);});layout();mark();})();</script>
<?php
	return ob_get_clean();
} );
