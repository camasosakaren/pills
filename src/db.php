<?php
// Connection lang. Ang mga password at key ay galing sa Environment Variables (HINDI nakasulat dito).
date_default_timezone_set('Asia/Manila');

function env($k, $default = '') {
  $v = getenv($k);
  return ($v === false || $v === '') ? $default : $v;
}

foreach (['DATABASE_URL', 'DEVICE_KEY'] as $k) {
  if (env($k) === '') {
    http_response_code(500);
    exit("Server not configured: missing $k");
  }
}

// DATABASE_URL = postgresql://user:password@host/dbname (galing sa Neon)
$u = parse_url(env('DATABASE_URL'));
$db = new PDO(
  sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=verify-full;sslrootcert=/etc/ssl/certs/ca-certificates.crt',
          $u['host'], $u['port'] ?? 5432, ltrim($u['path'], '/')),
  urldecode($u['user']), urldecode($u['pass']),
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

define('DEVICE_KEY', env('DEVICE_KEY'));
