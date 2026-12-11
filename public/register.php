<?php
require __DIR__ . '/../src/auth.php';
if (current_user()) { header('Location: index.php'); exit; }

$count = (int)$db->query("SELECT COUNT(*) c FROM users")->fetch()['c'];
$first = ($count === 0);   // ang unang account = pasyente (owner), ang susunod = family na may invite code
$err = ''; $name = ''; $email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $name  = trim($_POST['name'] ?? '');
  $email = strtolower(trim($_POST['email'] ?? ''));
  $pw    = $_POST['password'] ?? '';
  $pw2   = $_POST['password2'] ?? '';
  $code  = strtoupper(trim($_POST['code'] ?? ''));

  if ($name === '' || mb_strlen($name) > 60)            $err = 'Please enter your name (max 60 characters).';
  elseif (!filter_var($email, FILTER_VALIDATE_EMAIL))   $err = 'Please enter a valid email.';
  elseif (strlen($pw) < 8)                              $err = 'Password must be at least 8 characters.';
  elseif ($pw !== $pw2)                                 $err = 'Passwords do not match.';
  elseif (!$first && !hash_equals(invite_code(), $code)) $err = 'Wrong invite code. Ask the patient for the code.';
  else {
    $s = $db->prepare("SELECT id FROM users WHERE email=?");
    $s->execute([$email]);
    if ($s->fetch()) {
      $err = 'That email is already registered.';
    } else {
      $role = $first ? 'owner' : 'family';
      $hash = password_hash($pw, PASSWORD_DEFAULT);
      $s = $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?,?,?,?) RETURNING id");
      $s->execute([$name, $email, $hash, $role]);
      login_user($s->fetchColumn());
      header('Location: index.php');
      exit;
    }
  }
}

page_start('Create account');
?>
<div class="card">
  <h2>Create account</h2>
  <?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <?php csrf_field(); ?>

    <label>Account type</label>
    <div class="types">
      <label class="type <?= $first ? 'on' : 'off' ?>">
        <input type="radio" name="type" value="owner" <?= $first ? 'checked' : 'disabled' ?>>
        <b>Patient</b>
        <span>Takes the medicine. Full access and settings.</span>
        <?php if (!$first): ?><em>A patient account already exists.</em><?php endif; ?>
      </label>
      <label class="type <?= $first ? 'off' : 'on' ?>">
        <input type="radio" name="type" value="family" <?= $first ? 'disabled' : 'checked' ?>>
        <b>Family member</b>
        <span>View only. Needs the patient's invite code.</span>
        <?php if ($first): ?><em>Available after the patient signs up.</em><?php endif; ?>
      </label>
    </div>

    <label>Name</label>
    <input name="name" value="<?= e($name) ?>" placeholder="Enter your name" required maxlength="60">
    <label>Email</label>
    <input name="email" type="email" value="<?= e($email) ?>" placeholder="Enter your email" required>
    <label>Password (8+ characters)</label>
    <input name="password" type="password" placeholder="Create a password" required minlength="8">
    <label>Confirm password</label>
    <input name="password2" type="password" placeholder="Repeat your password" required minlength="8">
    <?php if (!$first): ?>
      <label>Invite code</label>
      <input name="code" placeholder="Enter invite code" required style="text-transform:uppercase" maxlength="16">
    <?php endif; ?>
    <button class="full">Create account &rarr;</button>
  </form>
  <p class="center">Already have an account? <a href="login.php">Log in</a></p>
</div>
<?php page_end();