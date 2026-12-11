<?php
require __DIR__ . '/../src/auth.php';
if (current_user()) { header('Location: index.php'); exit; }

$err = ''; $email = '';
$_SESSION['fails'] = $_SESSION['fails'] ?? 0;
$_SESSION['lock']  = $_SESSION['lock'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $email = strtolower(trim($_POST['email'] ?? ''));
  $pw    = $_POST['password'] ?? '';

  if (time() < $_SESSION['lock']) {
    $err = 'Too many attempts. Try again in ' . ($_SESSION['lock'] - time()) . ' seconds.';
  } else {
    $s = $db->prepare("SELECT id, password_hash FROM users WHERE email=?");
    $s->execute([$email]);
    $u = $s->fetch();
    if ($u && password_verify($pw, $u['password_hash'])) {
      $_SESSION['fails'] = 0;
      login_user($u['id']);
      header('Location: index.php');
      exit;
    }
    usleep(400000);
    $_SESSION['fails']++;
    if ($_SESSION['fails'] >= 5) { $_SESSION['lock'] = time() + 60; $_SESSION['fails'] = 0; }
    $err = 'Wrong email or password.';
  }
}

page_start('Log in');
?>
<div class="card">
  <h2>Log in</h2>
  <?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>
  <form method="post">
    <?php csrf_field(); ?>
    <label>Email</label>
    <input name="email" type="email" value="<?= e($email) ?>" placeholder="Enter your email" required autofocus>
    <label>Password</label>
    <input name="password" type="password" placeholder="Enter your password" required>
    <button class="full">Log in &rarr;</button>
  </form>
  <p class="center">Don't have an account? <a href="register.php">Create account</a></p>
</div>
<?php page_end();