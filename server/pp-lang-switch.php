
/* ===== כפתור החלפת שפה (Google Translate, בלי דפים נוספים) – 15.12.26 ===== */
add_action('wp_footer', function () {
	if (is_admin()) return;
	?>
<style id="pp-lang-css">
.pp-langw{position:relative;align-self:center;display:inline-block}
.pp-lang{display:inline-flex;align-items:center;gap:6px;border:1.5px solid #1d815d;color:#1d815d;background:#fff;border-radius:20px;padding:5px 12px;font-size:13px;font-weight:700;line-height:1.2;cursor:pointer;white-space:nowrap;font-family:inherit}
.pp-lang:hover,.pp-lang:focus-visible,.pp-langw.open .pp-lang{background:#1d815d;color:#fff}
.pp-lang .pp-lang-ic{font-size:15px;line-height:1}
.pp-lang-menu{display:none;position:absolute;top:calc(100% + 6px);inset-inline-start:0;z-index:9999;background:#fff;border:1px solid #d9e8e0;border-radius:12px;box-shadow:0 8px 24px rgba(0,0,0,.12);padding:6px;min-width:140px;list-style:none;margin:0}
.pp-langw.open .pp-lang-menu{display:block}
.pp-lang-menu button{display:block;width:100%;text-align:start;background:none;border:0;border-radius:8px;padding:8px 10px;font-size:14px;font-family:inherit;color:#111;cursor:pointer}
.pp-lang-menu button:hover,.pp-lang-menu button:focus-visible{background:#eef6f2}
.pp-lang-menu button[aria-current="true"]{font-weight:700;color:#1d815d}
@media (max-width:689.98px){.pp-lang{padding:4px 9px;font-size:12px}.pp-lang-menu{inset-inline-start:auto;inset-inline-end:0}}
#pp-gt,.skiptranslate iframe,.goog-te-banner-frame,#goog-gt-tt,.goog-te-balloon-frame,.VIpgJd-ZVi9od-ORHb-OEVmcd,.VIpgJd-ZVi9od-aZ2wEe-wOHMyf{display:none!important}
html.translated-ltr body,html.translated-rtl body{top:0!important;position:static!important}
.goog-text-highlight{background:none!important;box-shadow:none!important}
html.translated-ltr header .pp-badges{gap:14px}
html.translated-ltr header .pp-badge{font-size:12px;line-height:1.3;max-width:200px;white-space:normal}
html.translated-ltr header .pp-badge br{display:none}
html.translated-ltr header .header-menu-1 .menu{gap:18px!important}
html.translated-ltr header .header-menu-1 .ct-menu-link{font-size:15px;text-transform:none}
html.translated-ltr :is(p,li,h1,h2,h3,h4,h5,h6,td,th,label,blockquote,span,div,a,strong,b,em):has(> font[dir=auto]){unicode-bidi:plaintext}
.pp-badges .pp-wa b{white-space:nowrap}
@media (max-width:689.98px){header [data-device=mobile] .pp-badges{gap:10px}html.translated-ltr header .pp-badge{font-size:11px;max-width:none}}
</style>
<script id="pp-lang-js">
(function(){
	var LANGS=[['he','עברית'],['ru','Русский'],['ar','العربية'],['en','English']];
	var m=document.cookie.match(/(?:^|;\s*)googtrans=\/[a-z-]+\/([a-z-]+)/i);
	var cur=m?m[1]:'he'; if(cur==='iw')cur='he';
	function setCk(v,exp){
		var h=location.hostname, base='googtrans='+v+'; path=/; expires='+exp;
		document.cookie=base;
		document.cookie=base+'; domain='+h;
		document.cookie=base+'; domain=.'+h.replace(/^www\./,'');
	}
	function go(l){
		if(l===cur)return;
		if(l==='he'){setCk('','Thu, 01 Jan 1970 00:00:00 GMT');}
		else{setCk('','Thu, 01 Jan 1970 00:00:00 GMT');setCk('/iw/'+l,'Fri, 31 Dec 2099 23:59:59 GMT');}
		location.reload();
	}
	function label(l){for(var i=0;i<LANGS.length;i++)if(LANGS[i][0]===l)return LANGS[i][1];return 'עברית';}
	function addBtns(){
		document.querySelectorAll('.pp-badges').forEach(function(box,idx){
			if(box.querySelector('.pp-langw'))return;
			var w=document.createElement('div');w.className='pp-langw notranslate';w.setAttribute('translate','no');
			var b=document.createElement('button');b.type='button';b.className='pp-lang';
			b.setAttribute('aria-haspopup','true');b.setAttribute('aria-expanded','false');
			b.setAttribute('aria-label','שפה / Language: '+label(cur));
			b.innerHTML='<span class="pp-lang-ic" aria-hidden="true">🌐</span>'+label(cur);
			var ul=document.createElement('ul');ul.className='pp-lang-menu';
			LANGS.forEach(function(L){
				var li=document.createElement('li'),o=document.createElement('button');
				o.type='button';o.lang=L[0];o.textContent=L[1];
				if(L[0]===cur)o.setAttribute('aria-current','true');
				o.addEventListener('click',function(){go(L[0]);});
				li.appendChild(o);ul.appendChild(li);
			});
			b.addEventListener('click',function(e){e.stopPropagation();var o=!w.classList.contains('open');w.classList.toggle('open',o);b.setAttribute('aria-expanded',o?'true':'false');});
			w.appendChild(b);w.appendChild(ul);box.appendChild(w);
		});
	}
	document.addEventListener('click',function(){document.querySelectorAll('.pp-langw.open').forEach(function(w){w.classList.remove('open');w.querySelector('.pp-lang').setAttribute('aria-expanded','false');});});
	document.addEventListener('keydown',function(e){if(e.key==='Escape')document.dispatchEvent(new Event('click'));});
	if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',addBtns);else addBtns();
	if(cur!=='he'){
		var d=document.createElement('div');d.id='pp-gt';document.body.appendChild(d);
		window.ppGtInit=function(){new google.translate.TranslateElement({pageLanguage:'iw',includedLanguages:'ru,ar,en',autoDisplay:false},'pp-gt');};
		var s=document.createElement('script');s.src='https://translate.google.com/translate_a/element.js?cb=ppGtInit';s.async=true;document.body.appendChild(s);
	}
})();
</script>
	<?php
}, 99);
