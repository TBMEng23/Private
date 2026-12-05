

/* ---------- כפתור צף: מועדון הלקוחות ---------- */
add_action( 'wp_footer', function () {
	if ( is_admin() || is_checkout() || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) {
		return;
	}
	$acc  = wc_get_page_permalink( 'myaccount' );
	$in   = is_user_logged_in();
	$per  = (int) PP_RW_SHEKELS_PER_POINT;
	$rp   = (int) PP_RW_POINTS_PER_REVIEW;
	$cp   = (int) PP_RW_COUPON_PCT;
	$max  = (int) round( PP_RW_MAX_SHARE * 100 );
	$head = '';
	if ( $in ) {
		$u    = wp_get_current_user();
		$pts  = pp_rw_points( $u->ID );
		$name = $u->first_name ? $u->first_name : $u->display_name;
		$head = '<div class="ppc-card ppc-bal"><div class="ppc-hi">שלום ' . esc_html( $name ) . '</div><div class="ppc-num">' . esc_html( $pts ) . '</div><div>נקודות · שווי ' . esc_html( $pts ) . ' ₪ למימוש בקופה</div><a class="ppc-btn" href="' . esc_url( wc_get_account_endpoint_url( 'my-points' ) ) . '">הנקודות וההטבות שלי</a></div>';
	} else {
		$head = '<div class="ppc-card"><h4>הצטרפו למועדון</h4><p>פותחים חשבון בחינם וצוברים נקודות על כל קנייה, באתר ובחנות.</p><a class="ppc-btn" href="' . esc_url( $acc ) . '#ppc-register">הצטרפו עכשיו</a><div class="ppc-sm">כבר יש לך חשבון? <a href="' . esc_url( $acc ) . '">כניסה</a></div></div>';
	}
	?>
	<button type="button" class="ppc-fab" id="ppc-fab" aria-expanded="false" aria-controls="ppc-panel"><span aria-hidden="true">🎁</span><b>מועדון הלקוחות</b></button>
	<div class="ppc-panel" id="ppc-panel" role="dialog" aria-label="מועדון הלקוחות" hidden>
		<div class="ppc-top"><button type="button" class="ppc-x" id="ppc-x" aria-label="סגירה">✕</button><small>ברוכים הבאים ל-Pet Products</small><strong>מועדון הלקוחות שלנו</strong></div>
		<div class="ppc-body">
			<?php echo $head; // phpcs:ignore ?>
			<div class="ppc-card"><h4>נקודות</h4>
				<details><summary>⭐ איך צוברים?</summary><ul>
					<li>נקודה על כל <?php echo esc_html( $per ); ?> ₪ בהזמנה, באתר וגם בקנייה בחנות.</li>
					<li>חוות דעת על מוצר שקניתם: <?php echo esc_html( $rp ); ?> נקודות וגם קופון <?php echo esc_html( $cp ); ?>% לקנייה הבאה.</li>
				</ul></details>
				<details><summary>🎁 איך מממשים?</summary><ul>
					<li>כל נקודה שווה 1 ₪ הנחה.</li>
					<li>בעגלה או בקופה מסמנים "לממש נקודות" וההנחה יורדת מהסכום.</li>
					<li>אפשר לממש עד <?php echo esc_html( $max ); ?>% מסכום המוצרים בהזמנה.</li>
				</ul></details>
			</div>
		</div>
	</div>
	<style>
	.ppc-fab{position:fixed;left:20px;bottom:92px;z-index:9998;display:flex;align-items:center;gap:8px;background:#0e4329;color:#fff;border:3px solid #fff;border-radius:999px;padding:10px 16px;font:inherit;font-size:15px;box-shadow:0 6px 18px rgba(0,0,0,.25);cursor:pointer;direction:rtl}
	.ppc-fab span{font-size:20px;line-height:1}
	.ppc-panel{position:fixed;left:16px;bottom:156px;z-index:99997;width:340px;max-width:calc(100vw - 32px);max-height:calc(100vh - 190px);overflow:auto;background:#f4f6f5;border-radius:20px;box-shadow:0 14px 44px rgba(0,0,0,.3);direction:rtl;text-align:right}
	.ppc-panel[hidden]{display:none}
	.ppc-top{position:relative;background:#0e4329;color:#fff;padding:18px 20px 34px;display:flex;flex-direction:column;gap:6px}
	.ppc-top small{font-size:14px;opacity:.9}
	.ppc-top strong{font-size:21px}
	.ppc-x{position:absolute;left:14px;top:12px;background:none;border:0;color:#fff;font-size:20px;cursor:pointer;padding:4px}
	.ppc-body{padding:0 14px 14px;margin-top:-20px;display:flex;flex-direction:column;gap:12px}
	.ppc-card{background:#fff;border:1px solid #e1e7e4;border-radius:16px;padding:16px;text-align:center}
	.ppc-card h4{margin:0 0 8px;font-size:17px;color:#0e4329}
	.ppc-card p{margin:0 0 12px;color:#444;font-size:15px;line-height:1.5}
	.ppc-btn{display:block;background:#0e4329;color:#fff!important;border-radius:10px;padding:11px;font-weight:700;text-decoration:none!important;margin:8px 0}
	.ppc-sm{font-size:14px;color:#555}
	.ppc-sm a{color:#1d815d;font-weight:700}
	.ppc-bal .ppc-hi{font-weight:700;color:#0e4329}
	.ppc-bal .ppc-num{font-size:42px;font-weight:800;color:#0e4329;line-height:1.1}
	.ppc-card details{text-align:right;border-top:1px solid #eef1ef;padding:10px 0}
	.ppc-card summary{cursor:pointer;font-weight:700;color:#222;list-style:none}
	.ppc-card summary::-webkit-details-marker{display:none}
	.ppc-card summary::after{content:"‹";float:left;color:#888;transition:transform .2s}
	.ppc-card details[open] summary::after{transform:rotate(-90deg)}
	.ppc-card ul{margin:8px 0 0;padding-inline-start:18px;color:#444;font-size:14px;line-height:1.6}
	@media (max-width:600px){.ppc-fab{left:16px;bottom:88px;padding:9px 13px;font-size:14px}.ppc-panel{left:12px;right:12px;width:auto;max-width:none;bottom:146px;max-height:calc(100vh - 170px)}}
	</style>
	<script>
	(function(){var f=document.getElementById('ppc-fab'),p=document.getElementById('ppc-panel'),x=document.getElementById('ppc-x');if(!f||!p)return;
	function set(o){p.hidden=!o;f.setAttribute('aria-expanded',o?'true':'false');}
	f.addEventListener('click',function(){set(p.hidden);});x.addEventListener('click',function(){set(false);});
	document.addEventListener('keydown',function(e){if(e.key==='Escape')set(false);});
	document.addEventListener('click',function(e){if(!p.hidden&&!p.contains(e.target)&&!f.contains(e.target))set(false);});
	if(location.hash==='#ppc-register'){var r=document.querySelector('.woocommerce-form-register');if(r){setTimeout(function(){r.scrollIntoView({behavior:'smooth',block:'start'});var i=r.querySelector('input:not([type=hidden])');if(i)i.focus({preventScroll:true});},300);}}
	})();
	</script>
	<?php
}, 30 );
