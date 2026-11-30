<?php
// Top of every page: <head>, nav bar, and any flash messages.
// Usage: require 'bootstrap.php'; ...page logic...; $page_title = 'X'; require 'header.php';
$page_title = $page_title ?? 'Lume';
$flashes = take_flashes();
$logged_in = current_member_id() !== null;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($page_title) ?> | Lume</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
<header>
  <h1 class="cinema-name"><a href="home.php">Lume</a></h1>
  <nav>
    <ul class="nav-bar">
      <li><a href="home.php">Home</a></li>
      <li><a href="movies.php">Movies</a></li>
      <?php if ($logged_in): ?>
        <li><a href="cart.php">My Bookings</a></li>
        <?php if (!empty($_SESSION['is_admin'])): ?>
          <li><a href="admin.php">Admin</a></li>
        <?php endif; ?>
        <li class="nav-user">Hi, <?= e($_SESSION['valid_user']) ?></li>
        <li>
          <!-- Logout is a POST form with a CSRF token, so other sites can't log you out -->
          <form method="post" action="logout.php" class="nav-logout">
            <?= csrf_field() ?>
            <button type="submit" class="btn">Logout</button>
          </form>
        </li>
      <?php else: ?>
        <li><a href="signup.php">Sign Up</a></li>
        <li><a class="btn" href="login.php">Login</a></li>
      <?php endif; ?>
    </ul>
  </nav>
</header>
<main>
<?php foreach ($flashes as $f): ?>
  <div class="flash flash-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div>
<?php endforeach; ?>
