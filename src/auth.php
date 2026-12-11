<?php
// Login/session helpers para sa mga page ng tao (index, settings, login, register)
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session.php';

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
      || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');   // Vercel
session_set_cookie_params([
  'lifetime' => 0, 'path' => '/', 'secure' => $https,
  'httponly' => true, 'samesite' => 'Lax',
]);
session_set_save_handler(new DbSessionHandler($db), true);
session_start();

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function current_user() {
  global $db;
  static $u = false;
  if ($u !== false) return $u;
  $u = null;
  if (!empty($_SESSION['uid'])) {
    $s = $db->prepare("SELECT id, name, email, role FROM users WHERE id=?");
    $s->execute([$_SESSION['uid']]);
    $u = $s->fetch() ?: null;
    if (!$u) unset($_SESSION['uid']);
  }
  return $u;
}

function require_login() {
  $u = current_user();
  if (!$u) { header('Location: login.php'); exit; }
  return $u;
}

function require_owner() {
  $u = require_login();
  if ($u['role'] !== 'owner') { http_response_code(403); exit('Only the patient account can open this page.'); }
  return $u;
}

function login_user($id) {
  session_regenerate_id(true);
  $_SESSION['uid'] = (int)$id;
}

// ---- CSRF ----
function csrf_token() {
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
  return $_SESSION['csrf'];
}
function csrf_field() { echo '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check() {
  if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
    http_response_code(400);
    exit('Invalid request. Go back, refresh the page and try again.');
  }
}

// ---- settings (invite code) ----
function get_setting($k) {
  global $db;
  $s = $db->prepare("SELECT v FROM settings WHERE k=?");
  $s->execute([$k]);
  $r = $s->fetch();
  return $r ? $r['v'] : null;
}
function set_setting($k, $v) {
  global $db;
  $s = $db->prepare("INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT (k) DO UPDATE SET v=EXCLUDED.v");
  $s->execute([$k, $v]);
}
function new_invite_code() { return strtoupper(bin2hex(random_bytes(4))); }
function invite_code() {
  $c = get_setting('invite_code');
  if (!$c) { $c = new_invite_code(); set_setting('invite_code', $c); }
  return $c;
}

// =====================================================================
//  THEME (iisa ang kulay at switch ng dashboard, login, register, settings)
// =====================================================================
function theme_css() {
  return <<<'CSS'
@import url('https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap');
:root{
  --bg:#eef6f7; --card:#fbfefe; --text:#213b47; --muted:#5b7480; --line:#d5e6e9; --input:#ffffff;
  --brand:#1d7488; --brand2:#46a6a0; --onbrand:#ffffff; --hdr1:#1d6478; --hdr2:#3b948f;
  --ok:#25714f; --okbg:#e0f3e9; --warn:#82601c; --warnbg:#f9efd8;
  --bad:#a24550; --badbg:#fae8ea; --pend:#526a75; --pendbg:#e6eff1;
  --bar:#174a5a; --barfg:#eefafa; --barlink:#c8eeea;
  --shadow:0 6px 20px rgba(29,100,120,.09);
}
:root[data-theme="dark"]{
  color-scheme:dark;
  --bg:#152329; --card:#1e3038; --text:#e1eef0; --muted:#9cb5bc; --line:#31474f; --input:#192a31;
  --brand:#7cc7cf; --brand2:#62b5ac; --onbrand:#0f2a31; --hdr1:#1b4b59; --hdr2:#2c6b68;
  --ok:#9fd9ba; --okbg:#21433a; --warn:#e2c88a; --warnbg:#443c28;
  --bad:#eaa7ad; --badbg:#46303a; --pend:#bccfd4; --pendbg:#2c424a;
  --bar:#10303a; --barfg:#e1eef0; --barlink:#b4e4df;
  --shadow:0 6px 20px rgba(0,0,0,.28);
}
button,a.btn{transition:filter .15s,transform .1s,box-shadow .15s}
button:focus-visible,a:focus-visible{outline:3px solid var(--brand2);outline-offset:3px}
button:active,a.btn:active{transform:translateY(1px)}
.switch{display:inline-block;position:relative;width:60px;height:30px;flex:none}
.switch input{position:absolute;inset:0;width:100%;height:100%;margin:0;opacity:0;cursor:pointer;z-index:2}
.switch .track{position:absolute;inset:0;border-radius:999px;background:rgba(255,255,255,.28);display:flex;align-items:center;justify-content:space-between;padding:0 7px;transition:background .2s}
.switch .track svg{width:15px;height:15px;stroke:#fff;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.switch .knob{position:absolute;top:3px;left:3px;width:24px;height:24px;border-radius:50%;background:#fff;box-shadow:0 2px 6px rgba(0,0,0,.25);transition:transform .22s}
.switch input:checked + .track .knob{transform:translateX(30px)}
.switch input:focus-visible + .track{outline:2px solid #fff;outline-offset:2px}
CSS;
}

// Huling patong ng design: font, hugis, at animation (ilagay sa dulo ng <style>)
function theme_polish_css() {
  return <<<'CSS'

body{font-family:Nunito,"Segoe UI",system-ui,sans-serif}
button,input,select{font-family:inherit}
.card{border-radius:18px;transition:transform .25s,box-shadow .25s,border-color .25s}
.stat,.slot{border-top:4px solid var(--brand2)}
.stat.ok{border-top-color:var(--ok)}.stat.bad{border-top-color:var(--bad)}.stat.warn{border-top-color:var(--warn)}
.stat:hover,.slot:hover{transform:translateY(-4px);box-shadow:0 12px 26px rgba(29,100,120,.18)}
button:not(.eye),.btn,.chip,.user-nav-link{position:relative;overflow:hidden;transition:transform .18s,box-shadow .18s,filter .18s,background-color .18s}
button:not(.eye):hover,.btn:hover,.chip:hover,.user-nav-link:hover{transform:translateY(-2px)}
button:not(.eye):active,.btn:active,.chip:active,.user-nav-link:active{transform:scale(.96)}
.ripple{position:absolute;border-radius:50%;background:currentColor;opacity:.25;pointer-events:none;transform:scale(0);animation:ripple .6s ease-out forwards}
input,select{transition:border-color .2s,box-shadow .2s}
tr{transition:background-color .2s}tr:hover td{background:var(--pendbg)}
.badge{transition:transform .2s}.badge:hover{transform:scale(1.08)}
.badge.DISPENSED,.alert.warn,.alert.bad{animation:glow 1.8s ease-in-out infinite}
.ecg{display:block;width:100%;max-width:260px;height:28px;margin:6px auto 0;fill:none;stroke:#bdeee7;stroke-width:2.5;stroke-linecap:round;stroke-linejoin:round;stroke-dasharray:60 340;animation:ecg 3s linear infinite}
.logo .ecg{width:150px;height:22px;margin:4px 0 0}
.logo .ic{animation:beat 2.4s ease-in-out infinite}
.logo .ic svg{width:28px;height:28px}
.intro .card,.intro .alert{animation:rise .5s ease-out both}
.intro .grid4 .card:nth-child(2),.intro .slot:nth-child(2){animation-delay:.08s}
.intro .grid4 .card:nth-child(3),.intro .slot:nth-child(3){animation-delay:.16s}
.intro .grid4 .card:nth-child(4){animation-delay:.24s}
.intro .bar .col>div{animation:grow .8s ease-out both;transform-origin:bottom}
.intro .ring{animation:beat .8s ease-out}
@keyframes rise{from{opacity:0;transform:translateY(14px)}}
@keyframes grow{from{transform:scaleY(0)}}
@keyframes ripple{to{transform:scale(1);opacity:0}}
@keyframes glow{50%{box-shadow:0 0 0 5px rgba(205,150,80,.18)}}
@keyframes beat{15%{transform:scale(1.08)}30%{transform:scale(1)}}
@keyframes ecg{from{stroke-dashoffset:400}to{stroke-dashoffset:0}}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important}.ecg{stroke-dasharray:none}}
CSS;
}

function ecg_line() {
  return '<svg class="ecg" viewBox="0 0 200 30" aria-hidden="true"><path d="M0 15H60l8-6 8 6h10l7-13 10 25 8-12h14l9-5 9 5h57"/></svg>';
}

function theme_head_script() {
  echo "<script>(function(r){r.classList.add('intro');setTimeout(function(){r.classList.remove('intro')},1200)})(document.documentElement);</script>";
  echo "<script>try{var t=localStorage.getItem('theme');"
     . "if(!t)t=(window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light';"
     . "document.documentElement.setAttribute('data-theme',t);}catch(e){}</script>";
}

function theme_switch_html() {
  echo '<label class="switch" title="Light / Dark mode"><input type="checkbox" id="themeSwitch" aria-label="Dark mode">'
     . '<span class="track">'
     . '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>'
     . '<svg viewBox="0 0 24 24"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>'
     . '<span class="knob"></span></span></label>';
}

function theme_switch_js() {
  // ripple kapag pinindot ang button (gumagana rin pagkatapos ng auto-update)
  echo "<script>document.addEventListener('pointerdown',function(e){var b=e.target.closest('button:not(.eye),.btn,.chip,.user-nav-link');if(!b)return;"
     . "var r=b.getBoundingClientRect(),d=Math.max(r.width,r.height)*2,s=document.createElement('span');s.className='ripple';"
     . "s.style.cssText='width:'+d+'px;height:'+d+'px;left:'+(e.clientX-r.left-d/2)+'px;top:'+(e.clientY-r.top-d/2)+'px';"
     . "b.appendChild(s);setTimeout(function(){s.remove()},650);});</script>";
  echo "<script>(function(){var r=document.documentElement,s=document.getElementById('themeSwitch');if(!s)return;"
     . "s.checked=r.getAttribute('data-theme')==='dark';"
     . "s.addEventListener('change',function(){var t=s.checked?'dark':'light';r.setAttribute('data-theme',t);"
     . "try{localStorage.setItem('theme',t)}catch(e){}});})();</script>";
}

// ---- layout para sa login/register/settings ----
function page_start($title, $wide = false) {
  $hasVideo = file_exists(__DIR__ . '/../public/logo.mp4');   // kung may logo.mp4 sa folder, iyon ang gagamitin
  echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
     . '<meta name="viewport" content="width=device-width, initial-scale=1">'
     . '<title>' . e($title) . ' · Smart Pill Dispenser</title>';
  theme_head_script();
  echo '<style>' . theme_css();
  echo <<<'CSS'
*{box-sizing:border-box}
body{margin:0;min-height:100vh;background:var(--bg);color:var(--text);font-family:"Segoe UI",system-ui,Arial,sans-serif;line-height:1.45}
.hero{position:relative;overflow:hidden;background:linear-gradient(120deg,var(--hdr1),var(--hdr2));color:#fff;text-align:center;padding:24px 16px 96px}
.hero::before,.hero::after{content:"";position:absolute;z-index:0;border-radius:50%;background:rgba(255,255,255,.08)}
.hero::before{width:300px;height:300px;top:-150px;left:-90px}
.hero::after{width:380px;height:380px;bottom:-250px;right:-120px}
.hero > *{position:relative;z-index:1}
.hero .sw{position:absolute;top:14px;right:14px;z-index:2}
.hero h1{margin:6px 0 4px;font-size:clamp(1.6rem,6.5vw,2.2rem);font-weight:800;letter-spacing:-.4px}
.hero small{opacity:.9;font-size:.95rem}
.pillsvg{display:block;margin:0 auto;animation:bob 3.2s ease-in-out infinite;filter:drop-shadow(0 8px 12px rgba(0,0,0,.22))}
.pillsvg .cap{transform-origin:60px 50px;transform:rotate(-45deg);animation:tilt 3.2s ease-in-out infinite}
.pillsvg .badge{transform-box:fill-box;transform-origin:center;animation:pulse 1.8s ease-in-out infinite}
@keyframes bob{50%{transform:translateY(-7px)}}
@keyframes tilt{0%,100%{transform:rotate(-49deg)}50%{transform:rotate(-40deg)}}
@keyframes pulse{50%{transform:scale(1.18)}}
.logovid{display:block;margin:0 auto;height:130px;max-width:100%;border-radius:18px}
.box{position:relative;max-width:460px;margin:-62px auto 0;padding:0 14px 40px}
.box.wide{max-width:660px}
.card{background:var(--card);border-radius:20px;padding:24px;margin-bottom:16px;border:1px solid var(--line);box-shadow:var(--shadow)}
h2{font-size:1.4rem;font-weight:800;color:var(--text);margin:0 0 12px}
label{display:block;font-size:.92rem;font-weight:600;color:var(--text);margin:14px 0 6px}
input{width:100%;padding:13px 14px;border-radius:12px;border:1.5px solid var(--line);background:var(--input);color:var(--text);font-size:1rem}
input:focus{outline:none;border-color:var(--brand2);box-shadow:0 0 0 4px rgba(27,168,153,.18)}
input::placeholder{color:var(--muted);opacity:.8}
input::-ms-reveal,input::-ms-clear{display:none}
.pw{position:relative}.pw input{padding-right:50px}
button.eye{position:absolute;right:6px;top:50%;transform:translateY(-50%);margin:0;padding:8px;background:none;border:0;box-shadow:none;color:var(--muted);display:grid;place-items:center;cursor:pointer}
button.eye:hover{color:var(--text);background:none}
button,a.btn{display:inline-block;border:0;background:var(--brand);color:var(--onbrand);padding:13px 20px;border-radius:12px;font-size:1.02rem;font-weight:700;cursor:pointer;text-decoration:none;margin-top:18px;box-shadow:0 2px 5px rgba(25,55,45,.14)}
button:hover,a.btn:hover{filter:brightness(1.08);box-shadow:0 4px 10px rgba(25,55,45,.2)}
button:active,a.btn:active{transform:translateY(1px)}
button.full{width:100%}
button.danger{background:#a94343;color:#fff;margin:0;padding:9px 14px;font-size:.88rem}
button.ghost{background:var(--card);color:var(--brand);border:1.5px solid var(--brand);box-shadow:none}
.err{background:var(--badbg);color:var(--bad);padding:10px 12px;border-radius:12px;margin-bottom:12px;font-size:.92rem}
.msg{background:var(--okbg);color:var(--ok);padding:10px 12px;border-radius:12px;margin-bottom:12px;font-size:.92rem}
.muted{color:var(--muted);font-size:.88rem}
.center{text-align:center;margin:18px 0 0;color:var(--muted)}
.code{font:700 1.6rem/1 Consolas,monospace;letter-spacing:3px;padding:14px;background:var(--bg);border:1.5px dashed var(--line);border-radius:12px;text-align:center}
table{width:100%;border-collapse:collapse}td{padding:8px 4px;border-bottom:1px solid var(--line);font-size:.92rem}
a{color:var(--brand);font-weight:600}
.row{display:flex;gap:12px;align-items:center;justify-content:space-between}
.types{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:6px 0 4px}
.type{position:relative;display:block;margin:0;padding:12px;border:1.5px solid var(--line);border-radius:14px;font-weight:400;cursor:pointer}
.type input{position:absolute;opacity:0;pointer-events:none}
.type b{display:block;font-size:.98rem}
.type span{display:block;font-size:.8rem;color:var(--muted);margin-top:2px}
.type em{display:block;font-size:.76rem;color:var(--warn);font-style:normal;margin-top:6px}
.type.on{border-color:var(--brand2);box-shadow:0 0 0 3px rgba(27,168,153,.16)}
.type.off{opacity:.55;cursor:not-allowed}
@media(max-width:420px){.types{grid-template-columns:1fr}}
@media(prefers-reduced-motion:reduce){*{animation:none!important}}
CSS;
  echo theme_polish_css();
  echo '</style></head><body><div class="hero"><div class="sw">';
  theme_switch_html();
  echo '</div>';
  if ($hasVideo) {
    echo '<video class="logovid" src="logo.mp4" autoplay muted loop playsinline></video>';
  } else {
    echo <<<'SVG'
<svg class="pillsvg" width="140" height="108" viewBox="0 0 130 100" aria-hidden="true">
  <g class="cap">
    <rect x="20" y="35" width="80" height="30" rx="15" fill="#fff"/>
    <path d="M60 35H85A15 15 0 0 1 85 65H60Z" fill="#46a6a0"/>
    <path d="M68 43H85" stroke="#fff" stroke-opacity=".4" stroke-width="4" stroke-linecap="round"/>
    <rect x="20" y="35" width="80" height="30" rx="15" fill="none" stroke="#14505f" stroke-width="5"/>
  </g>
  <g class="badge" fill="#fff">
    <rect x="108" y="12" width="9" height="26" rx="2"/>
    <rect x="99.5" y="20.5" width="26" height="9" rx="2"/>
  </g>
</svg>
SVG;
  }
  echo '<h1>Smart Pill Dispenser</h1><small>IoT-Based Secure &amp; Traceable Medicine Dispensing</small>' . ecg_line() . '</div>'
     . '<div class="box' . ($wide ? ' wide' : '') . '">';
}

function page_end() {
  echo '</div>';
  theme_switch_js();
  echo <<<'JS'
<script>
(function () {
  var EYE = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var EYE_OFF = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 19c-6 0-10-7-10-7a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 5c6 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19M14.12 14.12A3 3 0 1 1 9.88 9.88"/><path d="M1 1l22 22"/></svg>';
  document.querySelectorAll('input[type=password]').forEach(function (i) {
    var w = document.createElement('div'); w.className = 'pw';
    i.parentNode.insertBefore(w, i); w.appendChild(i);
    var b = document.createElement('button'); b.type = 'button'; b.className = 'eye';
    b.setAttribute('aria-label', 'Show password'); b.innerHTML = EYE;
    b.onclick = function () {
      var show = i.type === 'password';
      i.type = show ? 'text' : 'password';
      b.innerHTML = show ? EYE_OFF : EYE;
      b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    };
    w.appendChild(b);
  });
})();
</script>
JS;
  echo '</body></html>';
}