<?php
require __DIR__ . '/../src/auth.php';
$me = require_owner();

// ---- live status (JSON) ----
if (isset($_GET['status'])) {
  header('Content-Type: application/json');
  header('Cache-Control: no-store');
  $seen = (int)get_setting('device_seen');
  echo json_encode([
    'seen_ago' => $seen ? time() - $seen : null,
    'pos'      => (int)get_setting('disk_pos'),
    'abs'      => (int)get_setting('disk_abs'),
    'homed'    => get_setting('disk_homed') === '1',
  ]);
  exit;
}

// ---- magpadala ng utos sa ESP32 ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  header('Content-Type: application/json');
  $type = $_POST['type'] ?? '';
  $val  = (int)($_POST['value'] ?? 0);
  if (!in_array($type, ['move', 'home', 'next'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false]);
    exit;
  }
  if ($type === 'move') {
    $val = max(-4200, min(4200, $val));
    if ($val === 0) { echo json_encode(['ok' => true]); exit; }
  } else {
    $val = 0;
  }
  $db->query("DELETE FROM device_cmd WHERE created_at < ((now() AT TIME ZONE 'Asia/Manila') - INTERVAL '1 day')");
  $s = $db->prepare("INSERT INTO device_cmd (type, value) VALUES (?, ?)");
  $s->execute([$type, $val]);
  echo json_encode(['ok' => true]);
  exit;
}

page_start('Disk calibration', true);
?>
<style>
  .cal{display:grid;grid-template-columns:minmax(0,330px) 1fr;gap:22px;align-items:start}
  @media(max-width:700px){.cal{grid-template-columns:1fr}}
  #diskSvg{width:100%;max-width:330px;height:auto;display:block;margin:0 auto;cursor:grab;touch-action:none;user-select:none;-webkit-user-select:none}
  #diskSvg.drag{cursor:grabbing}
  #disk{transform-origin:160px 160px;transition:transform 1s ease-out}
  #disk.nodelay{transition:none}
  .jog{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:10px}
  .jog button{margin-top:0;flex:1 1 130px}
  select{padding:11px 12px;border-radius:12px;border:1.5px solid var(--line);background:var(--input);color:var(--text);font-size:1rem}
  ol.how{padding-left:20px;margin:8px 0 0;color:var(--muted);font-size:.9rem}
  ol.how li{margin-bottom:4px}
  .chk{display:flex;gap:8px;align-items:center;margin:14px 0 0;font-weight:400;color:var(--muted);font-size:.88rem}
  .chk input{width:auto}
</style>

<p><a href="settings.php">&larr; Back to settings</a></p>

<div class="card">
  <h2>Disk calibration</h2>
  <div id="st" class="err">Connecting to device...</div>
  <div class="muted" id="ps"></div>

  <div class="cal" style="margin-top:14px">
    <div>
      <svg id="diskSvg" viewBox="0 0 320 326" aria-label="Medicine disk">
        <g id="disk">
          <circle cx="160" cy="160" r="128" style="fill:var(--card);stroke:var(--brand2);stroke-width:3"/>
          <circle cx="160" cy="160" r="30" style="fill:var(--bg);stroke:var(--line);stroke-width:2"/>
        </g>
        <circle cx="160" cy="265" r="19" style="fill:none;stroke:var(--brand);stroke-width:3;stroke-dasharray:5 4"/>
        <path d="M160 292L152 304L168 304Z" style="fill:var(--brand)"/>
        <text x="160" y="320" text-anchor="middle" style="fill:var(--brand);font:700 12px Segoe UI,Arial,sans-serif">HOLE</text>
      </svg>
      <div class="muted" style="text-align:center;margin-top:6px">Drag the disk to rotate it, or use the buttons.</div>
    </div>

    <div>
      <b>How to set the start position</b>
      <ol class="how">
        <li>Rotate the disk until the <b>SPACE slot (#22, red)</b> is exactly over the hole.</li>
        <li>Check on the real disk that the empty slot is at the hole.</li>
        <li>Press <b>Set as START</b>. The ESP32 remembers it, even after a power off.</li>
      </ol>

      <div class="jog">
        <button type="button" class="ghost" id="bBack">&laquo; 1 slot back</button>
        <button type="button" class="ghost" id="bFwd">1 slot forward &raquo;</button>
      </div>
      <div class="jog">
        <button type="button" class="ghost" id="fBack">&lsaquo; Fine</button>
        <select id="fine" aria-label="Fine step size">
          <option value="5">5 steps</option>
          <option value="10" selected>10 steps</option>
          <option value="20">20 steps</option>
          <option value="40">40 steps</option>
        </select>
        <button type="button" class="ghost" id="fFwd">Fine &rsaquo;</button>
      </div>

      <button type="button" class="full" id="bHome">Set as START (SPACE at the hole)</button>
      <button type="button" class="full ghost" id="bNext">Test: dispense next slot</button>

      <label class="chk"><input type="checkbox" id="rev"> The picture turns the opposite way from the real disk (reverse direction)</label>
    </div>
  </div>
</div>

<script>
(function () {
  var CSRF = <?= json_encode(csrf_token()) ?>;
  var STEPS_REV = 4096, SLOTS = 22, SLOT_STEPS = Math.round(STEPS_REV / SLOTS);
  var NS = 'http://www.w3.org/2000/svg';
  var svg = document.getElementById('diskSvg'), disk = document.getElementById('disk');
  var st = document.getElementById('st'), ps = document.getElementById('ps');
  var rev = document.getElementById('rev');
  var rot = 0, lastSend = 0, lastAbs = 0, dragging = false;

  try { rev.checked = localStorage.getItem('cal_rev') === '1'; } catch (e) {}
  function dirSign() { return rev.checked ? -1 : 1; }

  // Iguhit ang 22 slot. Sa R=0, ang slot 22 (SPACE) ay nasa butas (ibaba).
  for (var j = 1; j <= SLOTS; j++) {
    var th = (180 - j * (360 / SLOTS)) * Math.PI / 180;
    var x = 160 + 100 * Math.sin(th), y = 160 - 100 * Math.cos(th);
    var c = document.createElementNS(NS, 'circle');
    c.setAttribute('cx', x); c.setAttribute('cy', y); c.setAttribute('r', 12);
    var space = (j === SLOTS);
    c.setAttribute('style', 'fill:' + (space ? 'var(--badbg)' : 'var(--bg)') +
      ';stroke:' + (space ? 'var(--bad)' : 'var(--line)') + ';stroke-width:' + (space ? 2.5 : 1.5) +
      (space ? ';stroke-dasharray:4 3' : ''));
    var t = document.createElementNS(NS, 'text');
    t.setAttribute('x', x); t.setAttribute('y', y);
    t.setAttribute('text-anchor', 'middle'); t.setAttribute('dominant-baseline', 'central');
    t.setAttribute('style', 'font:700 10px Segoe UI,Arial,sans-serif;fill:' + (space ? 'var(--bad)' : 'var(--text)'));
    t.textContent = j;
    disk.appendChild(c); disk.appendChild(t);
  }

  function setRot(v) { rot = v; disk.style.transform = 'rotate(' + v + 'deg)'; }
  function sync(abs) {
    var target = dirSign() * abs * 360 / STEPS_REV;
    var d = (((target - rot) % 360) + 540) % 360 - 180;
    if (Math.abs(d) > 0.4) setRot(rot + d);
  }

  function send(type, value) {
    lastSend = Date.now();
    var b = new URLSearchParams();
    b.set('csrf', CSRF); b.set('type', type); b.set('value', value || 0);
    return fetch('calibrate.php', { method: 'POST', body: b })
      .then(function (r) { return r.json(); })
      .catch(function () { return { ok: false }; });
  }
  function jog(steps) {
    setRot(rot + dirSign() * steps * 360 / STEPS_REV);
    send('move', steps);
  }

  document.getElementById('bBack').onclick = function () { jog(-SLOT_STEPS); };
  document.getElementById('bFwd').onclick  = function () { jog(SLOT_STEPS); };
  document.getElementById('fBack').onclick = function () { jog(-parseInt(document.getElementById('fine').value, 10)); };
  document.getElementById('fFwd').onclick  = function () { jog(parseInt(document.getElementById('fine').value, 10)); };
  document.getElementById('bHome').onclick = function () {
    if (!confirm('Is the SPACE slot (#22) exactly at the hole of the real disk?')) return;
    setRot(0); send('home');
  };
  document.getElementById('bNext').onclick = function () {
    if (!confirm('Dispense (turn) to the next slot now?')) return;
    send('next');
  };
  rev.onchange = function () {
    try { localStorage.setItem('cal_rev', rev.checked ? '1' : '0'); } catch (e) {}
    sync(lastAbs);
  };

  // ---- drag para paikutin ----
  var lastA = 0, acc = 0, baseRot = 0;
  function ang(e) {
    var r = svg.getBoundingClientRect();
    var dx = e.clientX - (r.left + r.width / 2), dy = e.clientY - (r.top + r.height / 2);
    return Math.atan2(dx, -dy) * 180 / Math.PI;
  }
  svg.addEventListener('pointerdown', function (e) {
    dragging = true; svg.setPointerCapture(e.pointerId);
    disk.classList.add('nodelay'); svg.classList.add('drag');
    lastA = ang(e); acc = 0; baseRot = rot;
  });
  svg.addEventListener('pointermove', function (e) {
    if (!dragging) return;
    var a = ang(e), d = a - lastA;
    if (d > 180) d -= 360; if (d < -180) d += 360;
    acc += d; lastA = a; setRot(baseRot + acc);
  });
  function endDrag() {
    if (!dragging) return;
    dragging = false; disk.classList.remove('nodelay'); svg.classList.remove('drag');
    var steps = Math.round(dirSign() * acc / 360 * STEPS_REV);
    steps = Math.max(-STEPS_REV, Math.min(STEPS_REV, steps));
    if (Math.abs(steps) >= 3) send('move', steps); else setRot(baseRot);
  }
  svg.addEventListener('pointerup', endDrag);
  svg.addEventListener('pointercancel', endDrag);

  // ---- live monitor ----
  function refresh() {
    fetch('calibrate.php?status=1', { cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (s) {
        var on = s.seen_ago !== null && s.seen_ago <= 8;
        st.className = on ? 'msg' : 'err';
        st.textContent = on ? 'Device online.' :
          'Device offline' + (s.seen_ago !== null ? ' (last seen ' + s.seen_ago + ' s ago)' : '') +
          '. Check the ESP32 power, WiFi and the server address.';
        if (s.homed) {
          ps.textContent = 'Disk position: ' + (s.pos === 0 ? 'slot 22 (SPACE) is at the hole' : 'slot ' + s.pos + ' is at the hole') + '.';
        } else {
          ps.textContent = 'START position not set yet. Align the SPACE slot with the hole, then press "Set as START".';
        }
        lastAbs = s.abs;
        if (!dragging && Date.now() - lastSend > 5000) sync(s.abs);
      })
      .catch(function () {});
  }
  setInterval(refresh, 1500); refresh();
})();
</script>
<?php page_end();