# pp_brands shortcode patch (09.12.26) – applied in live pp-store-ui.php
- usort in [pp_brands]: featured brands (term meta pp_featured=1) first, then Latin A-Z, then Hebrew.
- Card title: adds orange ★ after the name when featured.
- Sidebar brand filter lives in widget block-10 (not in this repo): sort = featured (window.PPF_FEAT) first, then A-Z; search box #ppf-brq with Hebrew aliases (PPF_BRHE); ★ on featured.
