<?php
require 'bootstrap.php';

$category = ($_GET['category'] ?? '') === 'coming_soon' ? 'coming_soon' : 'now_showing';

// release_date is a real DATE column now, so comparing with CURDATE() just works
// (no more parsing text like 'Fri, 5 Sept 2025'). Two fixed queries, no user input in the SQL.
if ($category === 'now_showing') {
    $sql = "SELECT moviesid, movie_name, synopsis, poster_path FROM movies
            WHERE is_hidden = 0 AND release_date <= CURDATE()
            ORDER BY release_date DESC, movie_name";
} else {
    $sql = "SELECT moviesid, movie_name, synopsis, poster_path FROM movies
            WHERE is_hidden = 0 AND (release_date > CURDATE() OR release_date IS NULL)
            ORDER BY release_date IS NULL, release_date, movie_name";
}
$movies = $dbconnect->query($sql)->fetch_all(MYSQLI_ASSOC);

$page_title = 'Movies';
require 'header.php';
?>
  <nav>
    <ul class="movie-nav">
      <li><a href="movies.php?category=now_showing" class="<?= $category === 'now_showing' ? 'active' : '' ?>">Now Showing</a></li>
      <li><a href="movies.php?category=coming_soon" class="<?= $category === 'coming_soon' ? 'active' : '' ?>">Coming Soon</a></li>
    </ul>
  </nav>

  <?php foreach ($movies as $movie): ?>
    <div class="movie-box">
      <img src="<?= e($movie['poster_path'] ?: 'media/placeholder.jpg') ?>"
           alt="Poster for <?= e($movie['movie_name']) ?>" class="movie-poster">
      <div>
        <h3 class="movie-title"><?= e($movie['movie_name']) ?></h3>
        <p class="movie-description"><?= e($movie['synopsis']) ?></p>
        <a href="tickets.php?id=<?= (int)$movie['moviesid'] ?>" class="btn-tickets">Get Tickets</a>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if (!$movies): ?>
    <p class="empty-state">No movies found in this category.</p>
  <?php endif; ?>
<?php require 'footer.php'; ?>
