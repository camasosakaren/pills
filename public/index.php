<?php
// Smart Pill Dispenser - Dashboard
require __DIR__ . '/../src/auth.php';
require_login();

// ---------- CSV EXPORT ----------
if (isset($_GET['export'])) {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="medicine_log_' . date('Y-m-d') . '.csv"');
  $out = fopen('php://output', 'w');
  fputcsv($out, ['ID', 'Date/Time', 'Dose', 'Status'], ',', '"', '');
  $res = $db->query("SELECT id, created_at, dose_name, status FROM dose_log ORDER BY id DESC");
  while ($r = $res->fetch()) fputcsv($out, [$r['id'], $r['created_at'], $r['dose_name'], $r['status']], ',', '"', '');
  exit;
}

// ---------- HELPERS ----------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function ago($ts) {
  $d = time() - strtotime($ts);
  if ($d < 0) $d = 0;
  if ($d < 60) return $d . 's ago';
  if ($d < 3600) return floor($d / 60) . ' min ago';
  if ($d < 86400) return floor($d / 3600) . ' hr ago';
  return floor($d / 86400) . ' day(s) ago';
}
function label($s) {
  return ['TAKEN' => 'Taken', 'NOT_TAKEN' => 'Missed', 'DISPENSED' => 'Waiting in tray', 'PENDING' => 'Pending'][$s] ?? $s;
}
function tm($m) { return date('g:i A', mktime(intdiv($m, 60), $m % 60)); }

// ---------- FILTERS ----------
$fStatus = $_GET['status'] ?? 'ALL';
$fDose   = $_GET['dose'] ?? 'ALL';
if (!in_array($fStatus, ['ALL', 'TAKEN', 'NOT_TAKEN', 'DISPENSED'])) $fStatus = 'ALL';
if (!in_array($fDose, ['ALL', 'Morning', 'Afternoon', 'Evening'])) $fDose = 'ALL';

// ---------- TODAY STATS ----------
$cnt = ['TAKEN' => 0, 'NOT_TAKEN' => 0, 'DISPENSED' => 0];
$res = $db->query("SELECT status, COUNT(*) c FROM dose_log WHERE DATE(created_at)=(now() AT TIME ZONE 'Asia/Manila')::date GROUP BY status");
while ($r = $res->fetch()) if (isset($cnt[$r['status']])) $cnt[$r['status']] = (int)$r['c'];
$todayTotal = $cnt['TAKEN'] + $cnt['NOT_TAKEN'];
$todayRate = ($cnt['TAKEN'] + $cnt['NOT_TAKEN']) > 0 ? round($cnt['TAKEN'] / ($cnt['TAKEN'] + $cnt['NOT_TAKEN']) * 100) : null;

// ---------- TODAY SCHEDULE (huling status ng bawat dose ngayong araw) ----------
$sch = ['Morning' => 480, 'Afternoon' => 780, 'Evening' => 1140];
$rs = $db->query("SELECT dose_name, minutes FROM schedule");
while ($x = $rs->fetch()) $sch[$x['dose_name']] = (int)$x['minutes'];
$slots = [
  'Morning'   => ['time' => 'Scheduled: ' . tm($sch['Morning'])],
  'Afternoon' => ['time' => 'Scheduled: ' . tm($sch['Afternoon'])],
  'Evening'   => ['time' => 'Scheduled: ' . tm($sch['Evening'])],
];
foreach ($slots as $k => $v) { $slots[$k]['status'] = 'PENDING'; $slots[$k]['at'] = null; }
$res = $db->query("SELECT dose_name, status, created_at FROM dose_log WHERE DATE(created_at)=(now() AT TIME ZONE 'Asia/Manila')::date ORDER BY id ASC");
while ($r = $res->fetch()) {
  if (isset($slots[$r['dose_name']])) {
    $slots[$r['dose_name']]['status'] = $r['status'];
    $slots[$r['dose_name']]['at'] = $r['created_at'];
  }
}
$waiting = 0; $missed = 0;
foreach ($slots as $s) {
  if ($s['status'] === 'DISPENSED') $waiting++;
  if ($s['status'] === 'NOT_TAKEN') $missed++;
}

// ---------- 7-DAY HISTORY ----------
$days = [];
for ($i = 6; $i >= 0; $i--) {
  $d = date('Y-m-d', strtotime("-$i day"));
  $days[$d] = ['t' => 0, 'n' => 0, 'd' => 0];
}
$res = $db->query("SELECT DATE(created_at) d, COUNT(*) FILTER (WHERE status='TAKEN') t, COUNT(*) FILTER (WHERE status='NOT_TAKEN') n, COUNT(*) FILTER (WHERE status='DISPENSED') ds
                   FROM dose_log WHERE created_at >= (now() AT TIME ZONE 'Asia/Manila')::date - 6 GROUP BY DATE(created_at)");
while ($r = $res->fetch()) {
  if (isset($days[$r['d']])) $days[$r['d']] = ['t' => (int)$r['t'], 'n' => (int)$r['n'], 'd' => (int)$r['ds']];
}
$wTaken = 0; $wMissed = 0;
foreach ($days as $v) { $wTaken += $v['t']; $wMissed += $v['n']; }
$weekRate = ($wTaken + $wMissed) > 0 ? round($wTaken / ($wTaken + $wMissed) * 100) : null;

// ---------- LAST ACTIVITY ----------
$last = $db->query("SELECT created_at, dose_name, status FROM dose_log ORDER BY id DESC LIMIT 1")->fetch();

// ---------- LOG TABLE ----------
$where = []; $types = ''; $params = [];
if ($fStatus !== 'ALL') { $where[] = "status=?";    $types .= 's'; $params[] = $fStatus; }
if ($fDose !== 'ALL')   { $where[] = "dose_name=?"; $types .= 's'; $params[] = $fDose; }
$sql = "SELECT id, dose_name, status, created_at FROM dose_log"
     . ($where ? " WHERE " . implode(" AND ", $where) : "")
     . " ORDER BY id DESC LIMIT 50";
$stmt = $db->prepare($sql);
if ($params) $stmt->execute($params);
$rows = $stmt;

function qs($over = []) {
  $q = array_merge(['status' => $_GET['status'] ?? 'ALL', 'dose' => $_GET['dose'] ?? 'ALL'], $over);
  return '?' . http_build_query($q);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Smart Pill Dispenser</title>
<?php theme_head_script(); ?>
<style>
  <?= theme_css() ?>
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--text);font-family:"Segoe UI",system-ui,Arial,sans-serif;line-height:1.45}
  .wrap{max-width:1000px;margin:0 auto;padding:0 16px 40px}
  header{background:linear-gradient(120deg,var(--hdr1),var(--hdr2));color:#fff;padding:22px 0 60px}
  header .wrap{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
  .user-nav{background:var(--bar);color:var(--barfg);font:13px "Segoe UI",Arial,sans-serif;padding:9px 16px;display:flex;gap:10px;flex-wrap:wrap;justify-content:flex-end;align-items:center}
  .user-nav-link{display:inline-flex;align-items:center;min-height:34px;padding:5px 12px;border:1px solid rgba(255,255,255,.3);border-radius:999px;color:var(--barfg);text-decoration:none;font-weight:700;transition:background .15s,border-color .15s}
  .user-nav-link:hover{background:rgba(255,255,255,.14);border-color:rgba(255,255,255,.65)}
  .user-nav-link:focus-visible{outline:3px solid #fff;outline-offset:2px}
  .logo{display:flex;align-items:center;gap:12px}
  .logo .ic{width:46px;height:46px;border-radius:14px;background:rgba(255,255,255,.2);display:grid;place-items:center;font-size:24px}
  .logo h1{margin:0;font-size:1.25rem}
  .logo small{opacity:.85}
  .right{text-align:right}
  #clock{font-size:1.6rem;font-weight:700;letter-spacing:.5px}
  #date{opacity:.85;font-size:.9rem}
  .tools{display:flex;gap:10px;justify-content:flex-end;align-items:center;margin-top:8px}
  .btn{display:inline-flex;align-items:center;justify-content:center;min-height:42px;border:1px solid rgba(255,255,255,.75);background:#f4f8f5;color:#244f49;padding:8px 16px;border-radius:999px;cursor:pointer;font-size:.9rem;font-weight:700;text-decoration:none;box-shadow:0 2px 6px rgba(0,0,0,.12);transition:background .15s,transform .1s,box-shadow .15s}
  .btn:hover{background:#fff;box-shadow:0 4px 10px rgba(0,0,0,.18)}
  .btn:focus-visible,.chip:focus-visible{outline:3px solid var(--brand2);outline-offset:3px}
  .btn:active,.chip:active{transform:translateY(1px)}
  main{margin-top:-40px}
  .alert{border-radius:14px;padding:14px 16px;margin-bottom:16px;display:flex;gap:12px;align-items:center;font-weight:600;box-shadow:var(--shadow)}
  .alert.warn{background:var(--warnbg);color:var(--warn)}
  .alert.bad{background:var(--badbg);color:var(--bad)}
  .alert.ok{background:var(--okbg);color:var(--ok)}
  .grid4{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:16px}
  .card{background:var(--card);border-radius:16px;padding:16px;box-shadow:var(--shadow);border:1px solid var(--line)}
  .stat .n{font-size:2rem;font-weight:800;line-height:1.1}
  .stat .l{color:var(--muted);font-size:.85rem;margin-top:2px}
  .stat.ok .n{color:var(--ok)} .stat.bad .n{color:var(--bad)} .stat.warn .n{color:var(--warn)}
  h2{font-size:1.05rem;margin:22px 0 10px}
  .slots{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
  .slot{display:flex;flex-direction:column;gap:6px}
  .slot .top{display:flex;justify-content:space-between;align-items:center}
  .slot .nm{font-weight:700;font-size:1.05rem}
  .slot .tm{color:var(--muted);font-size:.8rem}
  .slot .at{color:var(--muted);font-size:.8rem;min-height:1.2em}
  .badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:.78rem;font-weight:700;white-space:nowrap}
  .TAKEN{background:var(--okbg);color:var(--ok)}
  .NOT_TAKEN{background:var(--badbg);color:var(--bad)}
  .DISPENSED{background:var(--warnbg);color:var(--warn)}
  .PENDING{background:var(--pendbg);color:var(--pend)}
  .two{display:grid;grid-template-columns:2fr 1fr;gap:14px}
  .bars{display:flex;align-items:flex-end;gap:10px;height:150px;margin-top:8px}
  .bar{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;gap:4px}
  .bar .col{width:100%;max-width:44px;border-radius:8px 8px 4px 4px;background:var(--line);position:relative;overflow:hidden;height:100%;display:flex;flex-direction:column;justify-content:flex-end}
  .bar .t{background:var(--brand2);width:100%}
  .bar .m{background:var(--bad);width:100%}
  .bar .v{font-size:.72rem;color:var(--muted)}
  .legend{display:flex;gap:14px;font-size:.78rem;color:var(--muted);margin-top:10px}
  .legend i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:5px}
  .ring{--p:0;width:130px;height:130px;border-radius:50%;margin:6px auto 8px;display:grid;place-items:center;
        background:conic-gradient(var(--brand2) calc(var(--p)*1%), var(--line) 0)}
  .ring div{width:100px;height:100px;border-radius:50%;background:var(--card);display:grid;place-items:center;font-size:1.6rem;font-weight:800}
  .center{text-align:center;color:var(--muted);font-size:.85rem}
  .filters{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px}
  .chip{display:inline-flex;align-items:center;min-height:38px;padding:7px 14px;border-radius:999px;background:var(--card);border:1px solid var(--line);color:var(--text);text-decoration:none;font-size:.86rem;font-weight:600;transition:background .15s,border-color .15s,transform .1s}
  .chip:hover{background:var(--bg);border-color:var(--brand2)}
  .chip.on{background:var(--brand);color:var(--onbrand);border-color:var(--brand);box-shadow:0 2px 5px rgba(25,55,45,.14)}
  .tbl{overflow-x:auto}
  table{width:100%;border-collapse:collapse}
  th{color:var(--muted);font-size:.78rem;text-transform:uppercase;letter-spacing:.5px}
  th,td{padding:11px 10px;border-bottom:1px solid var(--line);text-align:left;font-size:.92rem}
  tr:last-child td{border-bottom:0}
  .empty{text-align:center;color:var(--muted);padding:24px}
  footer{text-align:center;color:var(--muted);font-size:.8rem;margin-top:26px}
  .live{display:inline-block;width:8px;height:8px;border-radius:50%;background:#22c55e;margin-right:6px;animation:p 1.6s infinite}
  @keyframes p{50%{opacity:.3}}
  @media(max-width:760px){
    .grid4{grid-template-columns:repeat(2,1fr)}
    .slots,.two{grid-template-columns:1fr}
    .right{text-align:left}.tools{justify-content:flex-start}
  }
  <?= theme_polish_css() ?>
</style>
</head>
<body>
<?php include __DIR__ . '/../src/userbar.php'; ?>
<header>
  <div class="wrap">
    <div class="logo">
      <div class="ic"><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M9 3h6v6h6v6h-6v6H9v-6H3V9h6z"/></svg></div>
      <div>
        <h1>Smart Pill Dispenser</h1>
        <small>IoT-Based Secure &amp; Traceable Medicine Dispensing</small>
        <?= ecg_line() ?>
      </div>
    </div>
    <div class="right">
      <div id="clock">--:--:--</div>
      <div id="date"></div>
      <div class="tools">
        <?php theme_switch_html(); ?>
        <a class="btn" href="?export=1">Export CSV</a>
      </div>
    </div>
  </div>
</header>

<div class="wrap">
<main>
<div id="app">

  <?php if ($missed > 0): ?>
    <div class="alert bad"><?= $missed ?> dose(s) were not taken today.</div>
  <?php elseif ($waiting > 0): ?>
    <div class="alert warn">Medicine is waiting in the tray — not yet taken.</div>
  <?php elseif ($cnt['TAKEN'] > 0): ?>
    <div class="alert ok">All dispensed doses today have been taken.</div>
  <?php endif; ?>

  <div class="grid4">
    <div class="card stat warn"><div class="n"><?= $cnt['DISPENSED'] ?></div><div class="l">Dispensed today</div></div>
    <div class="card stat ok"><div class="n"><?= $cnt['TAKEN'] ?></div><div class="l">Taken today</div></div>
    <div class="card stat bad"><div class="n"><?= $cnt['NOT_TAKEN'] ?></div><div class="l">Missed today</div></div>
    <div class="card stat"><div class="n"><?= $todayRate === null ? '—' : $todayRate . '%' ?></div><div class="l">Adherence today</div></div>
  </div>

  <h2>Today's Schedule</h2>
  <div class="slots">
    <?php foreach ($slots as $name => $s): ?>
      <div class="card slot">
        <div class="top"><span class="nm"><?= h($name) ?></span>
          <span class="badge <?= h($s['status']) ?>"><?= h(label($s['status'])) ?></span></div>
        <div class="tm"><?= h($s['time']) ?></div>
        <div class="at"><?= $s['at'] ? 'Last update: ' . h(date('h:i A', strtotime($s['at']))) : 'No activity yet' ?></div>
      </div>
    <?php endforeach; ?>
  </div>

  <h2>Last 7 Days</h2>
  <div class="two">
    <div class="card">
      <div class="bars">
        <?php
          $max = 1;
          foreach ($days as $v) $max = max($max, $v['t'] + $v['n']);
          foreach ($days as $d => $v):
            $tot = $v['t'] + $v['n'];
            $th = $tot ? $v['t'] / $max * 100 : 0;
            $mh = $tot ? $v['n'] / $max * 100 : 0;
        ?>
          <div class="bar" title="<?= h($d) ?>: <?= $v['t'] ?> taken, <?= $v['n'] ?> missed">
            <div class="v"><?= $tot ?: '' ?></div>
            <div class="col"><div class="m" style="height:<?= $mh ?>%"></div><div class="t" style="height:<?= $th ?>%"></div></div>
            <div class="v"><?= h(date('D', strtotime($d))) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="legend"><span><i style="background:var(--brand2)"></i>Taken</span><span><i style="background:var(--bad)"></i>Missed</span></div>
    </div>
    <div class="card">
      <div class="ring" style="--p:<?= (int)($weekRate ?? 0) ?>"><div><?= $weekRate === null ? '—' : $weekRate . '%' ?></div></div>
      <div class="center">7-day adherence<br><?= $wTaken ?> taken · <?= $wMissed ?> missed</div>
    </div>
  </div>

  <h2>Medicine Intake Log</h2>
  <div class="card">
    <div class="filters">
      <?php foreach (['ALL' => 'All', 'DISPENSED' => 'Dispensed', 'TAKEN' => 'Taken', 'NOT_TAKEN' => 'Missed'] as $k => $v): ?>
        <a class="chip <?= $fStatus === $k ? 'on' : '' ?>" href="<?= h(qs(['status' => $k])) ?>"><?= $v ?></a>
      <?php endforeach; ?>
      <span style="flex:1"></span>
      <?php foreach (['ALL' => 'Any dose', 'Morning' => 'Morning', 'Afternoon' => 'Afternoon', 'Evening' => 'Evening'] as $k => $v): ?>
        <a class="chip <?= $fDose === $k ? 'on' : '' ?>" href="<?= h(qs(['dose' => $k])) ?>"><?= $v ?></a>
      <?php endforeach; ?>
    </div>
    <div class="tbl">
      <table>
        <tr><th>Date / Time</th><th>Dose</th><th>Status</th></tr>
        <?php $any = false; while ($r = $rows->fetch()): $any = true; ?>
          <tr>
            <td><?= h(date('M d, Y · h:i:s A', strtotime($r['created_at']))) ?>
                <div style="color:var(--muted);font-size:.75rem"><?= h(ago($r['created_at'])) ?></div></td>
            <td><?= h($r['dose_name']) ?></td>
            <td><span class="badge <?= h($r['status']) ?>"><?= h(label($r['status'])) ?></span></td>
          </tr>
        <?php endwhile; ?>
        <?php if (!$any): ?><tr><td colspan="3" class="empty">No records found.</td></tr><?php endif; ?>
      </table>
    </div>
  </div>

  <footer>
    <span class="live"></span>Live — auto-updates every 5 seconds
    <?php if ($last): ?> · Last device activity: <?= h(ago($last['created_at'])) ?> (<?= h($last['dose_name']) ?> – <?= h(label($last['status'])) ?>)<?php endif; ?>
    <br>Capstone Project · PLM CITCS · BSIT
  </footer>
</div>
</main>
</div>

<?php theme_switch_js(); ?>
<script>
  // Live clock
  function tick() {
    var n = new Date();
    document.getElementById('clock').textContent = n.toLocaleTimeString('en-US');
    document.getElementById('date').textContent = n.toLocaleDateString('en-US', {weekday:'long', month:'long', day:'numeric', year:'numeric'});
  }
  tick(); setInterval(tick, 1000);

  // Auto-update nang hindi nire-reload ang buong page
  setInterval(function () {
    fetch(location.href, {cache: 'no-store'})
      .then(function (r) { return r.text(); })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var fresh = doc.getElementById('app');
        if (fresh) document.getElementById('app').innerHTML = fresh.innerHTML;
      })
      .catch(function () {});
  }, 5000);
</script>
</body>
</html>