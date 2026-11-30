<?php
require 'bootstrap.php';

$showtime_id = (int)($_GET['showtime_id'] ?? 0);

// Showtime, movie and hall in one query; has_started tells us if booking is still allowed
$statement = $dbconnect->prepare(
    "SELECT st.movie_id, st.show_date, st.show_time, st.hall_id,
            TIMESTAMP(st.show_date, st.show_time) <= NOW() AS has_started,
            m.movie_name, m.poster_path, h.hall_name
     FROM showtimes st
     JOIN movies m ON st.movie_id = m.moviesid
     JOIN halls h ON st.hall_id = h.hallsid
     WHERE st.showtimeid = ? AND st.is_hidden = 0 AND m.is_hidden = 0"
);
$statement->bind_param("i", $showtime_id);
$statement->execute();
$show = $statement->get_result()->fetch_assoc();
$statement->close();

if (!$show) {
    flash('error', 'Showtime not found.');
    redirect('movies.php');
}

// Every seat in the hall, plus whether it's booked for THIS showtime.
// A seat is booked exactly when a row exists in `bookings` (no separate showtime_seats table).
$statement = $dbconnect->prepare(
    "SELECT s.seatsid, s.row_label, s.seat_number, (b.bookingid IS NOT NULL) AS is_booked
     FROM seats s
     LEFT JOIN bookings b ON b.seat_id = s.seatsid AND b.showtime_id = ?
     WHERE s.hall_id = ?
     ORDER BY s.row_label, s.seat_number"
);
$statement->bind_param("ii", $showtime_id, $show['hall_id']);
$statement->execute();
$seats_by_row = [];
foreach ($statement->get_result()->fetch_all(MYSQLI_ASSOC) as $seat) {
    $seats_by_row[$seat['row_label']][] = $seat;
}
$statement->close();

$can_book = !$show['has_started'];
$logged_in = current_member_id() !== null;
$login_url = 'login.php?next=' . urlencode('seats.php?showtime_id=' . $showtime_id);

$page_title = 'Choose Seats';
require 'header.php';
?>
  <section>
    <div class="selection-overview">
      <img src="<?= e($show['poster_path']) ?>" alt="Poster for <?= e($show['movie_name']) ?>" class="selection-poster">
      <div>
        <h3 class="movie-title"><?= e($show['movie_name']) ?></h3>
        <p class="selection-description">
          <span><?= e($show['hall_name']) ?></span>
          <span><?= date('D, d M', strtotime($show['show_date'])) ?></span>
          <span><?= date('g:i A', strtotime($show['show_time'])) ?></span>
        </p>
      </div>
    </div>
  </section>

  <?php if (!$can_book): ?>
    <div class="flash flash-error">
      This showtime has already started, so it can no longer be booked.
      <a href="tickets.php?id=<?= (int)$show['movie_id'] ?>">See other showtimes</a>
    </div>
  <?php endif; ?>

  <section class="seat-selection">
    <div class="screen">Screen</div>
    <div class="seats-grid">
      <?php foreach ($seats_by_row as $row_label => $row_seats): ?>
        <div class="row" data-row="<?= e($row_label) ?>">
          <?php foreach ($row_seats as $seat): ?>
            <?php
              $label = $seat['row_label'] . $seat['seat_number'];
              $unavailable = $seat['is_booked'] || !$can_book;
            ?>
            <button type="button"
                    class="seat<?= $unavailable ? ' unavailable' : '' ?>"
                    data-seat-id="<?= (int)$seat['seatsid'] ?>"
                    data-seat-label="<?= e($label) ?>"
                    aria-label="Seat <?= e($label) ?><?= $seat['is_booked'] ? ' (booked)' : '' ?>"
                    <?= $unavailable ? 'disabled' : '' ?>><?= e($label) ?></button>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="seat-legend">
      <h4>Legend</h4>
      <div class="legend-items">
        <div><span class="available"></span> Available</div>
        <div><span class="selected"></span> Selected</div>
        <div><span class="unavailable"></span> Unavailable</div>
      </div>
    </div>
  </section>

  <?php if ($can_book): ?>
    <div class="seat-summary">
      <!-- data-price comes from TICKET_PRICE in bootstrap.php: seats.js only DISPLAYS it,
           the server works out the real total at checkout -->
      <form action="booking_confirmation.php" method="post" id="bookingForm"
            data-price="<?= number_format(TICKET_PRICE, 2, '.', '') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="showtime_id" value="<?= $showtime_id ?>">
        <input type="hidden" name="selected_seats" id="selected_seats">

        <h3>Booking Summary</h3>
        <table>
          <tr>
            <th>Selected Seats</th>
            <th>Quantity</th>
            <th>Total ($)</th>
          </tr>
          <tr>
            <td id="seats">-</td>
            <td id="qty_seats">0</td>
            <td id="total">0.00</td>
          </tr>
        </table>

        <?php if ($logged_in): ?>
          <button type="submit" class="checkout-button" id="checkoutButton" disabled>Checkout</button>
        <?php else: ?>
          <a href="<?= e($login_url) ?>" class="checkout-button">Log in to book</a>
        <?php endif; ?>
      </form>
    </div>
    <script src="seats.js"></script>
  <?php endif; ?>
<?php require 'footer.php'; ?>
