<?php
// Kinukuha ng ESP32 ang schedule dito: "480,780,1140"
require __DIR__ . '/../src/db.php';

if (!hash_equals(DEVICE_KEY, (string)($_GET['key'] ?? ''))) {
  http_response_code(403);
  exit("Forbidden");
}

$r = $db->query("SELECT dose_name, minutes FROM schedule");
$o = [];
while ($x = $r->fetch()) $o[$x['dose_name']] = (int)$x['minutes'];
echo ($o['Morning'] ?? 480) . "," . ($o['Afternoon'] ?? 780) . "," . ($o['Evening'] ?? 1140);