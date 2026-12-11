<?php
require __DIR__ . '/../src/auth.php';
$me = require_owner();

$names = ['Morning', 'Afternoon', 'Evening'];
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = $_POST['action'] ?? '';

  if ($action === 'schedule') {
    $vals = [];
    foreach ($names as $n) {
      $v = $_POST[$n] ?? '';
      if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $v, $m)) { $err = "Invalid time for $n."; break; }
      $vals[$n] = (int)$m[1] * 60 + (int)$m[2];
    }
    if (!$err) {
      $s = $db->prepare("INSERT INTO schedule (dose_name, minutes) VALUES (?,?) ON CONFLICT (dose_name) DO UPDATE SET minutes=EXCLUDED.minutes");
      foreach ($vals as $n => $min) { $s->execute([$n, $min]); }
      $msg = 'Schedule saved. The device will update within 1 minute.';
    }
  } elseif ($action === 'regen') {
    set_setting('invite_code', new_invite_code());
    $msg = 'New invite code created. The old code no longer works.';
  } elseif ($action === 'remove') {
    $id = (int)($_POST['id'] ?? 0);
    $s = $db->prepare("DELETE FROM users WHERE id=? AND role='family'");
    $s->execute([$id]);
    $msg = 'Family member removed.';
  }
}

$t = ['Morning' => 480, 'Afternoon' => 780, 'Evening' => 1140];
$r = $db->query("SELECT dose_name, minutes FROM schedule");
while ($x = $r->fetch()) $t[$x['dose_name']] = (int)$x['minutes'];

$family = $db->query("SELECT id, name, email, created_at FROM users WHERE role='family' ORDER BY id");
$code = invite_code();

page_start('Settings', true);
?>
<p><a href="index.php">← Back to dashboard</a></p>
<?php if ($msg): ?><div class="msg"><?= e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>

<div class="card">
  <h2>⏰ Medicine schedule</h2>
  <form method="post">
    <?php csrf_field(); ?>
    <input type="hidden" name="action" value="schedule">
    <?php foreach ($names as $n): ?>
      <label><?= e($n) ?></label>
      <input type="time" name="<?= e($n) ?>" value="<?= sprintf('%02d:%02d', intdiv($t[$n], 60), $t[$n] % 60) ?>" required>
    <?php endforeach; ?>
    <button>Save schedule</button>
    <div class="muted" style="margin-top:8px">The dispenser checks for changes every minute.</div>
  </form>
</div>

<div class="card">
  <h2>Disk calibration</h2>
  <div class="muted">Set where the disk starts (the SPACE slot at the hole). Rotate the disk from this website and the real disk follows.</div>
  <a class="btn" href="calibrate.php">Open disk calibration</a>
</div>

<div class="card">
  <h2>👨‍👩‍👧 Family access</h2>
  <div class="muted" style="margin-bottom:8px">Give this code to family members. They create an account at <b>register.php</b> and can only <b>view</b> your medicine record.</div>
  <div class="code"><?= e($code) ?></div>
  <form method="post" onsubmit="return confirm('Create a new code? The old one will stop working.')">
    <?php csrf_field(); ?>
    <input type="hidden" name="action" value="regen">
    <button class="ghost">Generate new code</button>
  </form>

  <h2 style="margin-top:22px">Family members</h2>
  <table>
    <?php $any = false; while ($f = $family->fetch()): $any = true; ?>
      <tr>
        <td><b><?= e($f['name']) ?></b><div class="muted"><?= e($f['email']) ?></div></td>
        <td style="text-align:right">
          <form method="post" onsubmit="return confirm('Remove this person?')">
            <?php csrf_field(); ?>
            <input type="hidden" name="action" value="remove">
            <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
            <button class="danger">Remove</button>
          </form>
        </td>
      </tr>
    <?php endwhile; ?>
    <?php if (!$any): ?><tr><td class="muted">No family members yet.</td></tr><?php endif; ?>
  </table>
</div>
<?php page_end();