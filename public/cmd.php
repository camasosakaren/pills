<?php
// Tinatawag ng ESP32 kada ilang segundo:
//  - nag-uulat ng posisyon ng disk (pos, abs, homed)
//  - kinukuha ang susunod na utos mula sa website ("id,type,value" o "0")
require __DIR__ . '/../src/db.php';

if (!hash_equals(DEVICE_KEY, (string)($_GET['key'] ?? ''))) {
  http_response_code(403);
  exit("Forbidden");
}

function put($db, $k, $v) {
  $s = $db->prepare("INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT (k) DO UPDATE SET v=EXCLUDED.v");
  $v = (string)$v;
  $s->execute([$k, $v]);
}

// Natapos na ng ESP32 ang mga utos hanggang sa ack
$ack = (int)($_GET['ack'] ?? 0);
if ($ack > 0) {
  $s = $db->prepare("UPDATE device_cmd SET done=1 WHERE id<=?");
  $s->execute([$ack]);
}

// Ulat ng device
put($db, 'device_seen', time());
if (isset($_GET['pos']))   put($db, 'disk_pos',   (int)$_GET['pos']);
if (isset($_GET['abs']))   put($db, 'disk_abs',   (int)$_GET['abs']);
if (isset($_GET['homed'])) put($db, 'disk_homed', (int)$_GET['homed'] ? '1' : '0');

// Susunod na utos (hindi lalampas ng 30 segundo, para walang lumang utos na biglang tatakbo)
$r = $db->query("SELECT id, type, value FROM device_cmd
                 WHERE done=0 AND created_at >= ((now() AT TIME ZONE 'Asia/Manila') - INTERVAL '30 seconds')
                 ORDER BY id ASC LIMIT 1")->fetch();
echo $r ? ($r['id'] . ',' . $r['type'] . ',' . $r['value']) : '0';