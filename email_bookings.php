<?php
// GET  = preview the email of your upcoming bookings
// POST = actually send it to the email address on your account
require 'bootstrap.php';
require 'orders.php';

$member_id = require_login();
$member = member_contact($dbconnect, $member_id);

$upcoming = array_values(array_filter(
    fetch_orders($dbconnect, $member_id),
    fn($o) => $o['status'] === 'confirmed' && !$o['has_started']
));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();

    if (!$upcoming) {
        flash('info', 'You have no upcoming bookings to email.');
    } elseif (empty($member['email'])) {
        flash('error', 'There is no email address on your account.');
    } elseif (send_html_email($member['email'], 'Your Lume bookings', orders_email_html($member['username'], $upcoming))) {
        flash('success', 'Your bookings have been emailed to ' . $member['email'] . '.');
    } else {
        // Typical on a local XAMPP/MAMP install: PHP has no mail server configured
        flash('error', 'Sorry, the email could not be sent (the mail server is not configured).');
    }
    redirect('cart.php');
}

$page_title = 'Email My Bookings';
require 'header.php';
?>
  <div class="booking-header">
    <h1>Email My Bookings</h1>
    <?php if ($upcoming): ?>
      <p>This is the email that will be sent to <strong><?= e($member['email'] ?: 'no email on file') ?></strong>:</p>
      <div class="email-preview">
        <?= orders_email_html($member['username'], $upcoming) /* already escaped inside */ ?>
      </div>
      <form method="post" class="button-row">
        <?= csrf_field() ?>
        <button type="submit" class="return-btn">Send email</button>
        <a href="cart.php" class="return-btn">Back</a>
      </form>
    <?php else: ?>
      <p>You have no upcoming bookings. <a href="movies.php">Browse movies</a></p>
    <?php endif; ?>
  </div>
<?php require 'footer.php'; ?>
