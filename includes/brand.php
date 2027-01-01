<?php
/* Brand helpers: logo, payment accounts, refund notice */

/** Full logo (wordmark). Uses the logo uploaded in Admin → Settings, else the bundled one. */
function logo_url(): string
{
    $p = setting('logo');
    return url($p !== '' && is_file(ROOT . '/' . $p) ? $p : 'assets/img/logo.png');
}

/** Globe symbol only (favicon, pre-loader, small spaces). */
function logo_mark_url(): string
{
    $p = setting('logo_mark');
    return url($p !== '' && is_file(ROOT . '/' . $p) ? $p : 'assets/img/logo-mark.png');
}

/**
 * Full-screen loader shown while a page loads (put it right after <body>).
 * $home = the fuller splash with the name and tagline, shown on the home page (once per visit; later visits are quick).
 */
function preloader(bool $home = false): string
{
    $mark = e(logo_mark_url());
    $site = e(setting('site_name', '360 GLOBAL NETWORK LIMITED'));
    $tag = e(setting('tagline', 'Learn, Build and Innovate.'));
    $cls = $home ? 'preloader preloader-home' : 'preloader';
    $extra = $home ? '<div class="pl-name">' . $site . '</div><div class="pl-tag">' . $tag . '</div><div class="pl-bar"><span></span></div>' : '';
    $js = <<<'JS'
(function(){
  var p=document.getElementById('preloader'); if(!p) return;
  var home=p.classList.contains('preloader-home'), t0=Date.now(), min=home?1300:200, hidden=false, msg=document.getElementById('plMsg');
  try{ if(home && sessionStorage.getItem('th_splash')) min=250; }catch(e){}
  function hide(){ if(hidden) return; hidden=true; var w=Math.max(0,min-(Date.now()-t0));
    setTimeout(function(){ p.classList.add('done'); try{sessionStorage.setItem('th_splash','1');}catch(e){} },w); }
  function show(m){ hidden=false; if(msg) msg.textContent=m||''; p.classList.remove('done'); }
  if(document.readyState==='complete') hide(); else window.addEventListener('load',hide);
  setTimeout(hide,7000);
  window.addEventListener('pageshow',function(e){ if(e.persisted){ hidden=true; p.classList.add('done'); }});
  // loader between pages, and a message while slow forms (such as AI marking) are sent
  var timer;
  document.addEventListener('click',function(e){
    var a=e.target.closest&&e.target.closest('a[href]'); if(!a||e.defaultPrevented||e.metaKey||e.ctrlKey||e.shiftKey||e.button) return;
    if(a.target&&a.target!=='_self'||a.hasAttribute('download')||a.origin!==location.origin) return;
    if(a.pathname===location.pathname&&a.search===location.search&&a.hash) return;
    if(a.getAttribute('onclick')) return;
    min=0; clearTimeout(timer); timer=setTimeout(function(){show('');},180);
  });
  document.addEventListener('submit',function(e){
    var f=e.target; if(e.defaultPrevented||!f||f.target==='_blank') return;
    var m=f.getAttribute('data-loading'); if(m!==null){ min=0; show(m); }
  });
  window.addEventListener('pagehide',function(){clearTimeout(timer);});
})();
JS;
    return '<noscript><style>.preloader{display:none!important}</style></noscript>'
        . '<div class="' . $cls . '" id="preloader" role="status" aria-live="polite" aria-label="Loading">'
        . '<div class="pl-globe"><i class="pl-ring"></i><img src="' . $mark . '" alt="" width="112" height="112"></div>'
        . $extra . '<div class="pl-msg" id="plMsg"></div></div><script>' . $js . '</script>';
}

/** Payment accounts as saved in Settings (JSON list of bank/name/number/note). */
function payment_accounts_all(): array
{
    $list = json_decode(setting('payment_accounts', '[]'), true);
    if (!is_array($list)) $list = [];
    $out = [];
    foreach ($list as $a) {
        if (!is_array($a)) continue;
        $out[] = [
            'bank' => trim((string)($a['bank'] ?? '')), 'name' => trim((string)($a['name'] ?? '')),
            'number' => trim((string)($a['number'] ?? '')), 'note' => trim((string)($a['note'] ?? '')),
        ];
    }
    return $out;
}

/** Accounts that are filled in (a bank name or an account number), ready to print. */
function payment_accounts(): array
{
    return array_values(array_filter(payment_accounts_all(), fn($a) => $a['number'] !== '' || $a['bank'] !== ''));
}

/** HTML block listing every payment account. Falls back to the old free-text bank details if none are set. */
function accounts_html(string $class = 'acct-list'): string
{
    $accts = payment_accounts();
    if (!$accts) {
        $legacy = setting('bank_details');
        return $legacy !== '' ? '<pre class="bank">' . e($legacy) . '</pre>' : '';
    }
    $h = '<div class="' . e($class) . '">';
    foreach ($accts as $i => $a) {
        $h .= '<div class="acct"><span class="acct-no">Account ' . ($i + 1) . '</span>'
            . '<strong>' . e($a['bank'] ?: 'Bank') . '</strong>'
            . ($a['number'] !== '' ? '<span class="acct-num">' . e($a['number']) . '</span>' : '')
            . ($a['name'] !== '' ? '<span>' . e($a['name']) . '</span>' : '')
            . ($a['note'] !== '' ? '<small>' . nl2br(e($a['note'])) . '</small>' : '')
            . '</div>';
    }
    return $h . '</div>';
}

function refund_disclaimer(): string
{
    return setting('refund_disclaimer', 'All payments are final and non-refundable once paid.');
}
