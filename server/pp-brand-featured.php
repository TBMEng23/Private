
/* מותגים מומלצים (כוכב) – 09.12.26
 * term meta pp_featured על product_brand. מותג מסומן מוצג ראשון עם ★ בעמוד המותגים ([pp_brands]) ובסינון המותגים בחנות (widget block-10, משתנה window.PPF_FEAT).
 * ניהול: מוצרים > מותגים – עמודת ★ (לחיצה מחליפה) או תיבת סימון במסך עריכת המותג.
 */
function pp_featured_slugs() {
	$t = get_terms( array(
		'taxonomy'   => 'product_brand',
		'hide_empty' => false,
		'fields'     => 'id=>slug',
		'meta_query' => array( array( 'key' => 'pp_featured', 'value' => '1' ) ),
	) );
	return is_wp_error( $t ) ? array() : array_values( $t );
}
add_action( 'wp_head', function () {
	echo '<script>window.PPF_FEAT=' . wp_json_encode( pp_featured_slugs() ) . ';</script>' . "\n";
}, 1 );
add_action( 'product_brand_add_form_fields', function () {
	echo '<div class="form-field"><input type="hidden" name="pp_featured_form" value="1"><label><input type="checkbox" name="pp_featured" value="1"> ★ מותג מומלץ – יוצג ראשון עם כוכב בעמוד המותגים ובסינון בחנות</label></div>';
} );
add_action( 'product_brand_edit_form_fields', function ( $term ) {
	$on = get_term_meta( $term->term_id, 'pp_featured', true );
	echo '<tr class="form-field"><th scope="row">★ מותג מומלץ</th><td><input type="hidden" name="pp_featured_form" value="1"><label><input type="checkbox" name="pp_featured" value="1"' . checked( (bool) $on, true, false ) . '> להציג ראשון עם כוכב בעמוד המותגים ובסינון בחנות</label><p class="description">מותגים שלא מסומנים מוצגים אחריהם לפי א-ב (ABC).</p></td></tr>';
} );
function pp_featured_save( $term_id ) {
	if ( empty( $_POST['pp_featured_form'] ) || ! current_user_can( 'manage_product_terms' ) ) {
		return;
	}
	if ( ! empty( $_POST['pp_featured'] ) ) {
		update_term_meta( $term_id, 'pp_featured', '1' );
	} else {
		delete_term_meta( $term_id, 'pp_featured' );
	}
}
add_action( 'created_product_brand', 'pp_featured_save' );
add_action( 'edited_product_brand', 'pp_featured_save' );
add_filter( 'manage_edit-product_brand_columns', function ( $cols ) {
	$n = array();
	foreach ( $cols as $k => $v ) {
		if ( 'name' === $k ) {
			$n['pp_feat'] = '★';
		}
		$n[ $k ] = $v;
	}
	return $n;
} );
add_filter( 'manage_product_brand_custom_column', function ( $out, $col, $term_id ) {
	if ( 'pp_feat' !== $col ) {
		return $out;
	}
	$on = get_term_meta( $term_id, 'pp_featured', true );
	return '<a href="#" class="pp-feat-t" data-id="' . (int) $term_id . '" title="מותג מומלץ – לחיצה להחלפה" style="font-size:22px;line-height:1;text-decoration:none;color:' . ( $on ? '#f5a623' : '#bbb' ) . '">' . ( $on ? '★' : '☆' ) . '</a>';
}, 10, 3 );
add_action( 'admin_footer-edit-tags.php', function () {
	if ( ! isset( $_GET['taxonomy'] ) || 'product_brand' !== $_GET['taxonomy'] ) {
		return;
	}
	echo '<style>.column-pp_feat{width:40px;text-align:center!important}</style><script>(function(){var N=' . wp_json_encode( wp_create_nonce( 'pp_feat' ) ) . ';document.addEventListener("click",function(e){var a=e.target.closest(".pp-feat-t");if(!a)return;e.preventDefault();var f=new FormData();f.append("action","pp_feat_toggle");f.append("id",a.getAttribute("data-id"));f.append("n",N);a.style.opacity=".4";fetch(ajaxurl,{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){a.style.opacity="";if(j&&j.success){a.textContent=j.data.on?"★":"☆";a.style.color=j.data.on?"#f5a623":"#bbb";}else{alert("השמירה נכשלה");}});});})();</script>';
} );
add_action( 'wp_ajax_pp_feat_toggle', function () {
	check_ajax_referer( 'pp_feat', 'n' );
	if ( ! current_user_can( 'manage_product_terms' ) ) {
		wp_send_json_error();
	}
	$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	$t  = get_term( $id, 'product_brand' );
	if ( ! $t || is_wp_error( $t ) ) {
		wp_send_json_error();
	}
	$on = ! get_term_meta( $id, 'pp_featured', true );
	if ( $on ) {
		update_term_meta( $id, 'pp_featured', '1' );
	} else {
		delete_term_meta( $id, 'pp_featured' );
	}
	wp_send_json_success( array( 'on' => $on ) );
} );
