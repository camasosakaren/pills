<?php
// Tinatawag ng ESP32 para i-record ang DISPENSED / TAKEN / NOT_TAKEN
require __DIR__ . '/../src/db.php';

if (!hash_equals(DEVICE_KEY, (string)($_POST['key'] ?? ''))) {
  http_response_code(403);
  exit("Forbidden");
}

$dose   = $_POST['dose']   ?? '';
$status = $_POST['status'] ?? '';
if (in_array($dose, ['Morning', 'Afternoon', 'Evening'], true) &&
    in_array($status, ['DISPENSED', 'TAKEN', 'NOT_TAKEN'], true)) {
  $stmt = $db->prepare("INSERT INTO dose_log (dose_name, status) VALUES (?, ?)");
  $stmt->execute([$dose, $status]);
  echo "OK";
} else {
  http_response_code(400);
  echo "Missing or invalid data";
}