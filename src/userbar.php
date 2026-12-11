<?php $__u = current_user(); if ($__u): ?>
<nav class="user-nav" aria-label="Account navigation">
  <span><?= e($__u['name']) ?> · <?= $__u['role'] === 'owner' ? 'Patient' : 'Family (view only)' ?></span>
  <?php if ($__u['role'] === 'owner'): ?><a class="user-nav-link" href="settings.php">Settings</a><a class="user-nav-link" href="calibrate.php">Calibrate</a><?php endif; ?>
  <a class="user-nav-link" href="logout.php">Logout</a>
</nav>
<?php endif; ?>