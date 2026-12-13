<?php
/* Live in pp-store-ui.php, just before pp_scanned_label(). pp_prices_row() also got 'nofood' => pp_food_missing( $p ),
   and the app JS tags(p) in pp-app.php shows the badge "🍽 חסר פירוט מזון: ...". (Tamir 13.12: show it only in the app.) */
function pp_food_missing( $p ) {
	/* מוצרי מזון וחטיפים בלי פירוט (רכיבים / ערכים / כמה לתת) – סימון באפליקציה בלבד (תמיר 13.12) */
	$food = array( 17, 18, 19, 20, 30, 31, 32, 33 );
	if ( ! $p || ! array_intersect( $food, array_map( 'intval', (array) $p->get_category_ids() ) ) ) { return ''; }
	$d = (string) $p->get_description();
	$m = array();
	if ( ! preg_match( '/<h[2-5][^>]*>\s*(רכיבים|הרכב)\s*</u', $d ) ) { $m[] = 'i'; }
	if ( ! preg_match( '/<h[2-5][^>]*>\s*(ערכים תזונתיים|רכיבים אנליטיים|ערכים)/u', $d ) ) { $m[] = 'a'; }
	if ( ! preg_match( '/<h[2-5][^>]*>\s*(כמה לתת|אופן שימוש|הוראות האכלה)[\s\S]*?(?=<h[2-5]|$)/u', $d, $f ) || preg_match( '/לפי (טבלת ההאכלה|ההוראות|ההנחיות) ש?על/u', $f[0] ) ) { $m[] = 'f'; }
	return implode( ',', $m );
}
