<?php
require 'bootstrap.php';
require 'orders.php';

$member_id = require_login();

// Cancel an order (POST + CSRF, then redirect back: Post/Redirect/Get)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    csrf_require();
    $order_id = (int)($_POST['order_id'] ?? 0);

    // fetch_orders only returns the order if it belongs to this member
    $order = fetch_orders($dbconnect, $member_id, $order_id)[0] ?? null;

    if (!$order) {
        flash('error', 'Booking not found.');
    } elseif ($order['status'] === 'cancelled') {
        flash('info', 'That booking was already cancelled.');
    } elseif ($order['has_started']) {
        flash('error', 'This showtime has already started, so the booking can no longer be cancelled.');
    } else {
        // Deleting the seat rows frees the seats for other people; the order row stays as history
        $dbconnect->begin_transaction();
        $statement = $dbconnect->prepare("DELETE FROM bookings WHERE order_id = ?");
        $statement->bind_param("i", $order_id);
        $statement->execute();
        $statement->close();

        $statement = $dbconnect->prepare(
            "UPDATE orders SET status = 'cancelled', cancelled_at = NOW() WHERE orderid = ?"
        );
        $statement->bind_param("i", $order_id);
        $statement->execute();
        $statement->close();
        $dbconnect->commit();

        flash('success', 'Booking cancelled. Seats ' . $order['seat_labels'] . ' have been released.');
    }
    redirect('cart.php');
}

$orders = fetch_orders($dbconnect, $member_id);
$has_upcoming = (bool)array_filter($orders, fn($o) => $o['status'] === 'confirmed' && !$o['has_started']);

$page_title = 'My Bookings';
require 'header.php';
?>
  <div class="booking-header">
    <h1>My Bookings</h1>
    <?php if ($has_upcoming): ?>
      <a href="email_bookings.php" class="btn-tickets">Email my bookings</a>
    <?php endif; ?>
  </div>

  <div class="booking-list">
    <?php foreach ($orders as $o): ?>
      <?php
        $cancelled = $o['status'] === 'cancelled';
        $past = !$cancelled && $o['has_started'];
      ?>
      <div class="booking-card<?= $cancelled || $past ? ' is-inactive' : '' ?>">
        <img src="<?= e($o['poster_path']) ?>" alt="Poster for <?= e($o['movie_name']) ?>" class="mybooking-poster">
        <h3><?= e($o['movie_name']) ?></h3>
        <?php if ($cancelled): ?>
          <span class="status status-cancelled">Cancelled</span>
        <?php elseif ($past): ?>
          <span class="status status-past">Past</span>
        <?php endif; ?>
        <p class="mybooking-details">
          <strong>Hall:</strong> <?= e($o['hall_name']) ?><br>
          <strong>Date:</strong> <?= date('D, d M Y', strtotime($o['show_date'])) ?><br>
          <strong>Time:</strong> <?= date('g:i A', strtotime($o['show_time'])) ?><br>
          <strong>Seats:</strong> <?= e($o['seat_labels']) ?><br>
          <strong>Total:</strong> $<?= number_format((float)$o['total_amount'], 2) ?>
          <small>Booked on <?= date('d M Y, g:i A', strtotime($o['created_at'])) ?></small>
        </p>
        <?php if (!$cancelled && !$past): ?>
          <form method="post" onsubmit="return confirm('Cancel this booking? Your seats will be released.');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="order_id" value="<?= (int)$o['orderid'] ?>">
            <button type="submit" class="cancel-btn">Cancel booking</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>

    <?php if (!$orders): ?>
      <p>No bookings yet. <a href="movies.php">Browse movies</a></p>
    <?php endif; ?>
  </div>
<?php require 'footer.php'; ?>
