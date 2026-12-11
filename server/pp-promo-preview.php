<?php
/* Appended to the end of pp-store-ui.php on the live site (11.12.2026). */
/* ===== מבצע 11596: תצוגה מקדימה בלחיצה על טעם בבלוק "מה במארז" (תמיר 11.12) – להסיר כשהמבצע נגמר ===== */
add_action('wp_footer', function () {
	if ( ! function_exists('is_product') || ! is_product() || (int) get_queried_object_id() !== 11596 ) { return; }
	?>
<style>#ppbqv{position:fixed;inset:0;z-index:100002;background:rgba(10,30,20,.6);display:none;align-items:center;justify-content:center;padding:16px;direction:rtl}#ppbqv.on{display:flex}#ppbqv .bx{background:#fff;border-radius:16px;max-width:420px;width:100%;max-height:88vh;overflow:auto;padding:18px 16px 16px;position:relative;text-align:center;color:#0e4329}#ppbqv .x{position:absolute;top:8px;left:10px;border:0;background:#eef6f2;color:#0e4329;width:32px;height:32px;border-radius:50%;font-size:20px;line-height:1;cursor:pointer}#ppbqv img{width:100%;max-width:260px;aspect-ratio:1/1;object-fit:contain;display:block;margin:0 auto 8px}#ppbqv h3{font-size:16px;margin:0 0 6px;line-height:1.35}#ppbqv .pr{font-weight:800;font-size:17px;color:#1d815d;margin-bottom:8px}#ppbqv .ds{font-size:13.5px;color:#4b6b5c;text-align:right;line-height:1.5}#ppbqv .ds p{margin:0 0 6px}#ppbqv .go{display:inline-block;margin-top:10px;background:#1d815d;color:#fff;border-radius:10px;padding:8px 18px;font-weight:700;text-decoration:none}#ppbqv .ld{padding:40px 0;color:#4b6b5c}</style>
<script>(function(){var M,C={};function close(){M.classList.remove('on')}
function box(){if(M)return;M=document.createElement('div');M.id='ppbqv';M.innerHTML='<div class="bx"><button type="button" class="x" aria-label="סגירה">×</button><div class="ct"></div></div>';document.body.appendChild(M);M.addEventListener('click',function(e){if(e.target===M||e.target.classList.contains('x'))close()});document.addEventListener('keydown',function(e){if(e.key==='Escape')close()})}
function money(p){var d=p.prices||{},u=Math.pow(10,d.currency_minor_unit||0),v=parseInt(d.price||0,10)/u;return '⁦₪ '+(v%1?v.toFixed(2):v)+'⁩'}
function draw(p){var ct=M.querySelector('.ct');var img=(p.images&&p.images[0])?p.images[0].src:'';var t=document.createElement('div');t.innerHTML=p.name||'';ct.innerHTML=(img?'<img src="'+img+'" alt="">':'')+'<h3></h3><div class="pr">'+money(p)+'</div><div class="ds">'+(p.short_description||'')+'</div><a class="go" href="'+p.permalink+'">לדף המוצר</a>';ct.querySelector('h3').textContent=t.textContent}
function open(id){box();M.classList.add('on');var ct=M.querySelector('.ct');if(C[id]){draw(C[id]);return}ct.innerHTML='<div class="ld">טוען…</div>';fetch('/wp-json/wc/store/v1/products/'+id).then(function(r){return r.json()}).then(function(p){C[id]=p;draw(p)}).catch(function(){close();location.href='/?p='+id})}
document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('.ppb-f');if(!a)return;var m=(a.getAttribute('href')||'').match(/[?&]p=(\d+)/);if(!m)return;e.preventDefault();open(m[1])});})();</script>
	<?php
}, 99 );
