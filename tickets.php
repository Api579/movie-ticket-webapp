<?php
require 'bootstrap.php';

$movie_id = (int)($_GET['id'] ?? 0);

$statement = $dbconnect->prepare("SELECT * FROM movies WHERE moviesid = ? AND is_hidden = 0");
$statement->bind_param("i", $movie_id);
$statement->execute();
$movie = $statement->get_result()->fetch_assoc();
$statement->close();

if (!$movie) {
    flash('error', 'Movie not found.');
    redirect('movies.php');
}

// Showtimes from today onwards. has_started is worked out by MySQL (same clock for every page),
// so earlier showtimes today can be shown greyed out instead of bookable.
$statement = $dbconnect->prepare(
    "SELECT showtimeid, show_date, show_time,
            TIMESTAMP(show_date, show_time) <= NOW() AS has_started
     FROM showtimes
     WHERE movie_id = ? AND show_date >= CURDATE() AND is_hidden = 0
     ORDER BY show_date, show_time"
);
$statement->bind_param("i", $movie_id);
$statement->execute();
$showtimes_by_date = [];
foreach ($statement->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
    $showtimes_by_date[$row['show_date']][] = $row;
}
$statement->close();

// Use the date from the URL only if it's one we actually have; otherwise the first date
$selected_date = $_GET['date'] ?? '';
if (!isset($showtimes_by_date[$selected_date])) {
    $selected_date = array_key_first($showtimes_by_date);
}

$page_title = $movie['movie_name'];
require 'header.php';
?>
  <section class="tickets-movie">
    <div class="tickets-overview">
      <img src="<?= e($movie['poster_path']) ?>" alt="Poster for <?= e($movie['movie_name']) ?>" class="tickets-poster">
      <div class="tickets-details">
        <h2 class="tickets-title"><?= e($movie['movie_name']) ?></h2>
        <div class="tickets-info">
          <span>Genre: <?= e($movie['genre']) ?></span>
          <span>Runtime: <?= e(format_runtime($movie['runtime_minutes'])) ?></span>
          <span>Rating: <?= e($movie['rating']) ?></span>
        </div>
      </div>
    </div>

    <section class="tickets-description">
      <div class="description-left">
        <table>
          <tr><th>SYNOPSIS</th><td><?= e($movie['synopsis']) ?></td></tr>
          <tr><th>MAIN CAST</th><td><?= e($movie['main_cast']) ?></td></tr>
        </table>
      </div>
      <div class="description-right">
        <table>
          <tr><th>LANGUAGE</th><td><?= e($movie['language']) ?></td></tr>
          <tr><th>RELEASE DATE</th>
              <td><?= $movie['release_date'] ? date('j M Y', strtotime($movie['release_date'])) : 'TBA' ?></td></tr>
        </table>
      </div>
    </section>
  </section>

  <section class="tickets-selection">
    <?php if ($showtimes_by_date): ?>
      <nav>
        <ul class="date-options">
          <?php foreach ($showtimes_by_date as $date => $showtimes): ?>
            <li>
              <a href="tickets.php?id=<?= $movie_id ?>&amp;date=<?= e($date) ?>"
                 data-date="<?= e($date) ?>"
                 class="<?= $selected_date === $date ? 'active' : '' ?>">
                <?= date('D, d M', strtotime($date)) ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </nav>

      <h4>Timings</h4>
      <div class="time-options-container">
        <?php foreach ($showtimes_by_date as $date => $showtimes): ?>
          <div class="time-options" data-date="<?= e($date) ?>" <?= $selected_date === $date ? '' : 'hidden' ?>>
            <?php foreach ($showtimes as $show): ?>
              <?php $label = date('g:i A', strtotime($show['show_time'])); ?>
              <?php if ($show['has_started']): ?>
                <span class="time-btn disabled" title="This showtime has already started"><?= $label ?></span>
              <?php else: ?>
                <a href="seats.php?showtime_id=<?= (int)$show['showtimeid'] ?>" class="time-btn"><?= $label ?></a>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p>No upcoming showtimes for this movie yet.</p>
    <?php endif; ?>
  </section>

  <script src="tickets.js"></script>
<?php require 'footer.php'; ?>
