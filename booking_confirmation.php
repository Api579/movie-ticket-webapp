<?php
require 'bootstrap.php';
require 'orders.php';

// ---------------------------------------------------------------------------------------------
// POST: process the checkout, then REDIRECT to the GET version of this page (Post/Redirect/Get).
// Refreshing the confirmation page then just reloads the GET page; it never re-submits the booking.
// ---------------------------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $showtime_id = (int)($_POST['showtime_id'] ?? 0);
    $member_id = require_login('seats.php?showtime_id=' . $showtime_id);
    csrf_require();

    $seat_ids = array_map('intval', explode(',', $_POST['selected_seats'] ?? ''));
    $seat_ids = array_values(array_unique(array_filter($seat_ids, fn($id) => $id > 0)));
    $back_to_seats = 'seats.php?showtime_id=' . $showtime_id;

    $statement = $dbconnect->prepare(
        "SELECT st.hall_id, TIMESTAMP(st.show_date, st.show_time) <= NOW() AS has_started
         FROM showtimes st JOIN movies m ON m.moviesid = st.movie_id
         WHERE st.showtimeid = ? AND st.is_hidden = 0 AND m.is_hidden = 0"
    );
    $statement->bind_param('i', $showtime_id);
    $statement->execute();
    $show = $statement->get_result()->fetch_assoc();
    $statement->close();

    if (!$show) {
        flash('error', 'Showtime not found.');
        redirect('movies.php');
    }
    if ($show['has_started']) {
        flash('error', 'This showtime has already started and can no longer be booked.');
        redirect($back_to_seats);
    }
    if (!$seat_ids) {
        flash('error', 'Please select at least one seat.');
        redirect($back_to_seats);
    }

    // Every seat must belong to this showtime's hall
    $placeholders = implode(',', array_fill(0, count($seat_ids), '?'));
    $statement = $dbconnect->prepare(
        "SELECT seatsid, row_label, seat_number FROM seats
         WHERE hall_id = ? AND seatsid IN ($placeholders)
         ORDER BY row_label, seat_number"
    );
    $statement->execute([$show['hall_id'], ...$seat_ids]);
    $valid_seats = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();

    if (count($valid_seats) !== count($seat_ids)) {
        flash('error', 'One or more selected seats are not valid for this showtime.');
        redirect($back_to_seats);
    }

    $seat_labels = implode(', ', array_map(fn($s) => $s['row_label'] . $s['seat_number'], $valid_seats));
    $ticket_count = count($valid_seats);
    $total = $ticket_count * TICKET_PRICE;   // price decided by the server, never the form

    // All-or-nothing: the order and all its seats are saved together, or nothing is.
    // UNIQUE(showtime_id, seat_id) on bookings rejects seats someone else already holds.
    $dbconnect->begin_transaction();
    try {
        $statement = $dbconnect->prepare(
            "INSERT INTO orders (members_id, showtime_id, ticket_count, total_amount, seat_labels)
             VALUES (?, ?, ?, ?, ?)"
        );
        $statement->bind_param('iiids', $member_id, $showtime_id, $ticket_count, $total, $seat_labels);
        $statement->execute();
        $order_id = $dbconnect->insert_id;
        $statement->close();

        $statement = $dbconnect->prepare(
            "INSERT INTO bookings (order_id, members_id, showtime_id, seat_id) VALUES (?, ?, ?, ?)"
        );
        foreach ($seat_ids as $seat_id) {
            $statement->bind_param('iiii', $order_id, $member_id, $showtime_id, $seat_id);
            $statement->execute();
        }
        $statement->close();
        $dbconnect->commit();
    } catch (mysqli_sql_exception $e) {
        $dbconnect->rollback();
        if ($e->getCode() !== 1062) {  // 1062 = duplicate key = seat already booked
            throw $e;                  // anything else: let dbconnect.php log it and show a generic error
        }
        flash('error', 'Sorry, one or more of those seats have just been booked. Please choose different seats.');
        redirect($back_to_seats);
    }

    flash('success', 'Your seats have been successfully booked!');

    // Best-effort confirmation email: the booking is already saved, so a mail failure is not an error
    $member = member_contact($dbconnect, $member_id);
    $orders = fetch_orders($dbconnect, $member_id, $order_id);
    if ($member && $member['email'] &&
        send_html_email($member['email'], 'Your Lume booking confirmation', orders_email_html($member['username'], $orders))) {
        flash('info', 'A confirmation email has been sent to ' . $member['email'] . '.');
    }

    redirect('booking_confirmation.php?order=' . $order_id);
}

// ---------------------------------------------------------------------------------------------
// GET: show one of the logged-in member's orders (fetch_orders checks it belongs to them)
// ---------------------------------------------------------------------------------------------
$member_id = require_login();
$orders = fetch_orders($dbconnect, $member_id, (int)($_GET['order'] ?? 0));
if (!$orders) {
    redirect('cart.php');
}
$order = $orders[0];

$page_title = 'Booking Confirmation';
require 'header.php';
?>
  <div class="booking-header">
    <h1>Booking Confirmation</h1>
    <p>Order #<?= (int)$order['orderid'] ?></p>
  </div>

  <div class="booking-details">
    <img src="<?= e($order['poster_path']) ?>" alt="Poster for <?= e($order['movie_name']) ?>" class="booking-poster">
    <div>
      <h3 class="movie-title"><?= e($order['movie_name']) ?></h3>
      <p class="booking-description">
        <span><strong><?= e($order['hall_name']) ?></strong></span>
        <span><strong>Date:</strong> <?= date('D, d M Y', strtotime($order['show_date'])) ?></span>
        <span><strong>Time:</strong> <?= date('g:i A', strtotime($order['show_time'])) ?></span>
        <span><strong>Seats:</strong> <?= e($order['seat_labels']) ?></span>
        <span><strong>Quantity:</strong> <?= (int)$order['ticket_count'] ?></span>
        <span><strong>Total:</strong> $<?= number_format((float)$order['total_amount'], 2) ?></span>
        <?php if ($order['status'] === 'cancelled'): ?>
          <span class="status status-cancelled">Cancelled</span>
        <?php endif; ?>
      </p>
    </div>
  </div>

  <div class="button-row">
    <a href="cart.php" class="return-btn">My Bookings</a>
    <a href="home.php" class="return-btn">Return to Home</a>
  </div>
<?php require 'footer.php'; ?>
