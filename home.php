<?php
require 'bootstrap.php';

// Fixed SQL with no user input, so a plain query() is safe here
$posters = $dbconnect->query(
    "SELECT moviesid, movie_name, poster_path FROM movies WHERE is_hidden = 0 ORDER BY moviesid LIMIT 5"
)->fetch_all(MYSQLI_ASSOC);

$page_title = 'Home';
require 'header.php';
?>
  <section class="banner">
    <h1>Experience Movies Like Never Before</h1>
    <img src="media/fantastic4_banner.jpg" alt="Featured: The Fantastic Four: First Steps" class="banner-img">
  </section>

  <section class="gallery-box">
    <a href="movies.php" class="btn-browse">Browse Movies</a>
    <div class="posters">
      <?php foreach ($posters as $p): ?>
        <a href="tickets.php?id=<?= (int)$p['moviesid'] ?>">
          <img src="<?= e($p['poster_path']) ?>" alt="<?= e($p['movie_name']) ?>" class="poster">
        </a>
      <?php endforeach; ?>
      <?php if (!$posters): ?>
        <p>No movies found.</p>
      <?php endif; ?>
    </div>
  </section>
<?php require 'footer.php'; ?>
