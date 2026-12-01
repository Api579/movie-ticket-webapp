<?php
require 'bootstrap.php';

$admin = require_admin($dbconnect);   // checks members.is_admin in the database on every request
$admin_id = (int)$admin['membersid'];

/* ---------- small helpers for reading and checking form fields ---------- */
function field(string $key): string
{
    return trim($_POST[$key] ?? '');
}

// Optional movie fields are stored as 'N/A' when left empty
function optional_field(string $key): string
{
    $value = field($key);
    return $value === '' ? 'N/A' : $value;
}

function valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;   // also rejects impossible dates like 2025-02-31
}

function valid_time(string $time): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time);
}

function valid_password(string $password): bool
{
    return strlen($password) >= 10 && preg_match('/[A-Za-z]/', $password) && preg_match('/\d/', $password);
}

// Asks MySQL (same clock as the rest of the site) whether a date + time has already passed
function is_in_past(mysqli $db, string $date, string $time): bool
{
    $statement = $db->prepare("SELECT TIMESTAMP(?, ?) <= NOW()");
    $statement->bind_param("ss", $date, $time);
    $statement->execute();
    $past = (bool)$statement->get_result()->fetch_row()[0];
    $statement->close();
    return $past;
}

// How many orders (confirmed + cancelled) belong to a showtime, movie or member.
// Orders are kept forever as history, so anything that has them can't be deleted.
function order_history(mysqli $db, string $type, int $id): array
{
    $where = ['showtime' => 'o.showtime_id = ?', 'movie' => 's.movie_id = ?', 'member' => 'o.members_id = ?'][$type];
    $statement = $db->prepare(
        "SELECT COUNT(*) AS total, COALESCE(SUM(o.status = 'confirmed'), 0) AS confirmed
         FROM orders o JOIN showtimes s ON s.showtimeid = o.showtime_id
         WHERE $where"
    );
    $statement->bind_param("i", $id);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    return ['total' => (int)$row['total'], 'confirmed' => (int)$row['confirmed']];
}

function cant_delete_message(string $what, array $history, bool $can_hide): string
{
    $cancelled = $history['total'] - $history['confirmed'];
    $orders = $history['total'] === 1 ? '1 order' : "{$history['total']} orders";
    return "This $what can't be deleted: it has $orders in its booking history "
         . "({$history['confirmed']} confirmed, $cancelled cancelled), which must be kept."
         . ($can_hide ? ' Use "Hide" to remove it from the site instead.' : '');
}

/* ---------- POST: do the action, flash a message, redirect (Post/Redirect/Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();   // every admin action must carry the session's CSRF token
    $action = $_POST['action'] ?? '';
    $back = 'admin.php';

    try {
        switch ($action) {
            /* ----- movies ----- */
            case 'movie_add':
            case 'movie_update':
                $id = (int)($_POST['moviesid'] ?? 0);
                $back = $action === 'movie_update' ? "admin.php?edit_movie=$id#movies" : 'admin.php#movies';

                $movie_name = field('movie_name');
                $synopsis   = field('synopsis');
                $release    = field('release_date');
                if ($movie_name === '' || $synopsis === '' || !valid_date($release)) {
                    flash('error', 'Required: Movie Name, Synopsis and a valid Release Date.');
                    break;
                }
                // bind_param needs real variables (not function results), so store them first
                $main_cast   = optional_field('main_cast');
                $language    = optional_field('language');
                $genre       = optional_field('genre');
                $runtime_text = field('runtime_minutes');
                $runtime     = $runtime_text === '' ? null : (int)$runtime_text;   // NULL = not known yet
                if ($runtime !== null && ($runtime < 1 || $runtime > 600 || !ctype_digit($runtime_text))) {
                    flash('error', 'Runtime must be a whole number of minutes between 1 and 600.');
                    break;
                }
                $rating      = optional_field('rating');
                $poster_path = optional_field('poster_path');

                if ($action === 'movie_add') {
                    $statement = $dbconnect->prepare(
                        "INSERT INTO movies
                         (movie_name, synopsis, main_cast, `language`, release_date, genre, runtime_minutes, rating, poster_path)
                         VALUES (?,?,?,?,?,?,?,?,?)"
                    );
                    $statement->bind_param("ssssssiss", $movie_name, $synopsis, $main_cast, $language,
                                           $release, $genre, $runtime, $rating, $poster_path);
                    $statement->execute();
                    flash('success', "Movie \"$movie_name\" added.");
                } else {
                    $statement = $dbconnect->prepare(
                        "UPDATE movies SET movie_name=?, synopsis=?, main_cast=?, `language`=?, release_date=?,
                                genre=?, runtime_minutes=?, rating=?, poster_path=?
                         WHERE moviesid=?"
                    );
                    $statement->bind_param("ssssssissi", $movie_name, $synopsis, $main_cast, $language,
                                           $release, $genre, $runtime, $rating, $poster_path, $id);
                    $statement->execute();
                    flash('success', "Movie \"$movie_name\" updated.");
                }
                $statement->close();
                $back = 'admin.php#movies';
                break;

            case 'movie_delete':
                $id = (int)($_POST['moviesid'] ?? 0);
                $back = 'admin.php#movies';
                $history = order_history($dbconnect, 'movie', $id);
                if ($history['total'] > 0) {
                    flash('error', cant_delete_message('movie', $history, true));
                    break;
                }
                $statement = $dbconnect->prepare("DELETE FROM movies WHERE moviesid=?");
                $statement->bind_param("i", $id);
                flash_after_execute($statement, 'Movie deleted.');
                break;

            case 'movie_toggle_hidden':
                $id = (int)($_POST['moviesid'] ?? 0);
                $statement = $dbconnect->prepare("UPDATE movies SET is_hidden = NOT is_hidden WHERE moviesid=?");
                $statement->bind_param("i", $id);
                flash_after_execute($statement, 'Movie visibility updated. Existing bookings are not affected.');
                $back = 'admin.php#movies';
                break;

            /* ----- members ----- */
            case 'member_add':
            case 'member_update':
                $id = (int)($_POST['membersid'] ?? 0);
                $back = $action === 'member_update' ? "admin.php?edit_member=$id#members" : 'admin.php#members';

                $username = field('username');
                $email    = strtolower(field('email'));   // stored lower-case: one account per email
                $password = $_POST['password'] ?? '';   // never trimmed
                $is_admin = isset($_POST['is_admin']) ? 1 : 0;
                $email_param = $email !== '' ? $email : null;

                if (!preg_match('/^[A-Za-z0-9_]{3,32}$/', $username)) {
                    flash('error', 'Username must be 3-32 characters: letters, numbers or underscore.');
                    break;
                }
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    flash('error', 'Invalid email address.');
                    break;
                }
                if (($action === 'member_add' || $password !== '') && !valid_password($password)) {
                    flash('error', 'Password must be at least 10 characters with both letters and numbers.');
                    break;
                }
                if ($action === 'member_update' && $id === $admin_id && !$is_admin) {
                    flash('error', "You can't remove your own admin access.");
                    break;
                }

                if ($action === 'member_add') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $statement = $dbconnect->prepare(
                        "INSERT INTO members (username, password, email, is_admin) VALUES (?,?,?,?)"
                    );
                    $statement->bind_param("sssi", $username, $hash, $email_param, $is_admin);
                    flash_after_execute($statement, "Member \"$username\" added.");
                } elseif ($password !== '') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $statement = $dbconnect->prepare(
                        "UPDATE members SET username=?, email=?, password=?, is_admin=? WHERE membersid=?"
                    );
                    $statement->bind_param("sssii", $username, $email_param, $hash, $is_admin, $id);
                    flash_after_execute($statement, "Member \"$username\" updated.");
                } else {
                    $statement = $dbconnect->prepare(
                        "UPDATE members SET username=?, email=?, is_admin=? WHERE membersid=?"
                    );
                    $statement->bind_param("ssii", $username, $email_param, $is_admin, $id);
                    flash_after_execute($statement, "Member \"$username\" updated.");
                }
                $back = 'admin.php#members';
                break;

            case 'member_delete':
                $id = (int)($_POST['membersid'] ?? 0);
                $back = 'admin.php#members';
                if ($id === $admin_id) {
                    flash('error', "You can't delete your own account while logged in.");
                    break;
                }
                $history = order_history($dbconnect, 'member', $id);
                if ($history['total'] > 0) {
                    flash('error', cant_delete_message('member', $history, false));
                    break;
                }
                $statement = $dbconnect->prepare("DELETE FROM members WHERE membersid=?");
                $statement->bind_param("i", $id);
                flash_after_execute($statement, 'Member deleted.');
                break;

            /* ----- showtimes ----- */
            case 'showtime_add':
            case 'showtime_update':
                $showtimeid = (int)($_POST['showtimeid'] ?? 0);
                $back = $action === 'showtime_update' ? "admin.php?edit_showtime=$showtimeid#showtimes" : 'admin.php#showtimes';

                $movie_id  = (int)($_POST['movie_id'] ?? 0);
                $hall_id   = (int)($_POST['hall_id'] ?? 0);
                $show_date = field('show_date');
                $show_time = field('show_time');

                if ($movie_id <= 0 || $hall_id <= 0 || !valid_date($show_date) || !valid_time($show_time)) {
                    flash('error', 'Please choose a movie, a hall, a valid date and a valid time.');
                    break;
                }

                if ($action === 'showtime_add') {
                    if (is_in_past($dbconnect, $show_date, $show_time)) {
                        flash('error', "A showtime can't be scheduled in the past.");
                        break;
                    }
                    // No more pre-filling a showtime_seats table: a seat is free unless a booking exists
                    $statement = $dbconnect->prepare(
                        "INSERT INTO showtimes (movie_id, show_date, show_time, hall_id) VALUES (?,?,?,?)"
                    );
                    $statement->bind_param("issi", $movie_id, $show_date, $show_time, $hall_id);
                    flash_after_execute($statement, 'Showtime added.');
                } else {
                    $statement = $dbconnect->prepare(
                        "SELECT movie_id, show_date, show_time, hall_id,
                                (SELECT COUNT(*) FROM bookings WHERE showtime_id = ?) AS booked_seats
                         FROM showtimes WHERE showtimeid = ?"
                    );
                    $statement->bind_param("ii", $showtimeid, $showtimeid);
                    $statement->execute();
                    $current = $statement->get_result()->fetch_assoc();
                    $statement->close();

                    if (!$current) {
                        flash('error', 'Showtime not found.');
                        $back = 'admin.php#showtimes';
                        break;
                    }

                    $changed = (int)$current['movie_id'] !== $movie_id
                            || (int)$current['hall_id'] !== $hall_id
                            || $current['show_date'] !== $show_date
                            || substr($current['show_time'], 0, 5) !== substr($show_time, 0, 5);
                    if (!$changed) {
                        flash('info', 'No changes to save.');
                        $back = 'admin.php#showtimes';
                        break;
                    }

                    // Customers bought tickets for THIS movie, date, time and hall, so none of it can change
                    // under them. (Hide it and create a new showtime instead.)
                    if ($current['booked_seats'] > 0) {
                        flash('error', "This showtime has {$current['booked_seats']} booked seat(s), so its movie, "
                            . "date, time and hall can't be changed. Hide it and add a new showtime instead.");
                        break;
                    }
                    if (is_in_past($dbconnect, $show_date, $show_time)) {
                        flash('error', "A showtime can't be moved into the past.");
                        break;
                    }

                    $statement = $dbconnect->prepare(
                        "UPDATE showtimes SET movie_id=?, show_date=?, show_time=?, hall_id=? WHERE showtimeid=?"
                    );
                    $statement->bind_param("issii", $movie_id, $show_date, $show_time, $hall_id, $showtimeid);
                    flash_after_execute($statement, 'Showtime updated.');
                }
                $back = 'admin.php#showtimes';
                break;

            case 'showtime_delete':
                $id = (int)($_POST['showtimeid'] ?? 0);
                $back = 'admin.php#showtimes';
                $history = order_history($dbconnect, 'showtime', $id);
                if ($history['total'] > 0) {
                    flash('error', cant_delete_message('showtime', $history, true));
                    break;
                }
                $statement = $dbconnect->prepare("DELETE FROM showtimes WHERE showtimeid=?");
                $statement->bind_param("i", $id);
                flash_after_execute($statement, 'Showtime deleted.');
                break;

            case 'showtime_toggle_hidden':
                $id = (int)($_POST['showtimeid'] ?? 0);
                $statement = $dbconnect->prepare("UPDATE showtimes SET is_hidden = NOT is_hidden WHERE showtimeid=?");
                $statement->bind_param("i", $id);
                flash_after_execute($statement, 'Showtime visibility updated. Existing bookings are not affected.');
                $back = 'admin.php#showtimes';
                break;

            default:
                flash('error', 'Unknown action.');
        }
    } catch (mysqli_sql_exception $e) {
        // Turn the database errors we expect into friendly messages; anything else is a real bug,
        // so let dbconnect.php log it and show the generic error page.
        $friendly = [
            1062 => duplicate_message($e->getMessage()),
            1451 => "This can't be deleted because other records (such as booking history) still refer to it.",
            1452 => 'The selected movie or hall does not exist.',
        ];
        if (!isset($friendly[$e->getCode()])) {
            throw $e;
        }
        flash('error', $friendly[$e->getCode()]);
    }
    redirect($back);
}

// 1062 = duplicate entry. The message names the unique key that was hit, e.g.
// "Duplicate entry 'x' for key 'uniq_members_email'" (TiDB adds the table: 'members.uniq_members_email').
function duplicate_message(string $error): string
{
    preg_match("/for key '(?:\\w+\\.)?(\\w+)'/", $error, $match);
    return match ($match[1] ?? '') {
        'uniq_members_email' => 'That email address is already used by another account.',
        'uniq_hall_slot'     => 'That hall already has a showtime starting at that date and time.',
        default              => 'That username is already taken.',
    };
}

function flash_after_execute(mysqli_stmt $statement, string $success_message): void
{
    $statement->execute();   // throws on error; caught above
    $statement->close();
    flash('success', $success_message);
}

/* ---------- GET: load the record being edited (if any) ---------- */
function find_by_id(mysqli $db, string $sql, string $param): ?array
{
    $id = (int)($_GET[$param] ?? 0);
    if ($id <= 0) {
        return null;
    }
    $statement = $db->prepare($sql);
    $statement->bind_param("i", $id);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    return $row ?: null;
}

$movie_editing    = find_by_id($dbconnect, "SELECT * FROM movies WHERE moviesid=?", 'edit_movie');
$member_editing   = find_by_id($dbconnect, "SELECT membersid, username, email, is_admin FROM members WHERE membersid=?", 'edit_member');
$showtime_editing = find_by_id($dbconnect, "SELECT * FROM showtimes WHERE showtimeid=?", 'edit_showtime');

/* ---------- lists (fixed SQL, no user input) ---------- */
$movie_list  = $dbconnect->query("SELECT moviesid, movie_name, release_date, genre, runtime_minutes, rating, is_hidden FROM movies ORDER BY moviesid")->fetch_all(MYSQLI_ASSOC);
$member_list = $dbconnect->query("SELECT membersid, username, email, is_admin FROM members ORDER BY membersid")->fetch_all(MYSQLI_ASSOC);
$all_movies  = $dbconnect->query("SELECT moviesid, movie_name, is_hidden FROM movies ORDER BY movie_name")->fetch_all(MYSQLI_ASSOC);
$all_halls   = $dbconnect->query("SELECT hallsid, hall_name FROM halls ORDER BY hallsid")->fetch_all(MYSQLI_ASSOC);
$showtime_list = $dbconnect->query(
    "SELECT s.showtimeid, s.show_date, s.show_time, s.is_hidden, m.movie_name, h.hall_name,
            COUNT(b.bookingid) AS booked,
            (SELECT COUNT(*) FROM seats WHERE hall_id = s.hall_id) AS capacity,
            TIMESTAMP(s.show_date, s.show_time) <= NOW() AS has_started
     FROM showtimes s
     JOIN movies m ON s.movie_id = m.moviesid
     JOIN halls h ON s.hall_id = h.hallsid
     LEFT JOIN bookings b ON b.showtime_id = s.showtimeid
     GROUP BY s.showtimeid, s.show_date, s.show_time, s.is_hidden, m.movie_name, h.hall_name, s.hall_id
     ORDER BY s.show_date, s.show_time"
)->fetch_all(MYSQLI_ASSOC);

/* ---------- reports (from the report_* views in database.sql) ---------- */
$report_movies    = $dbconnect->query("SELECT * FROM report_movie_sales ORDER BY revenue DESC, movie_name")->fetch_all(MYSQLI_ASSOC);
$report_halls     = $dbconnect->query("SELECT * FROM report_hall_occupancy ORDER BY hallsid")->fetch_all(MYSQLI_ASSOC);
$report_customers = $dbconnect->query("SELECT * FROM report_customer_spend ORDER BY total_spent DESC, username LIMIT 10")->fetch_all(MYSQLI_ASSOC);
$report_totals = ['tickets' => 0, 'revenue' => 0.0];
foreach ($report_movies as $r) {
    $report_totals['tickets'] += (int)$r['tickets_sold'];
    $report_totals['revenue'] += (float)$r['revenue'];
}

// Value for a form field: the record being edited, or empty for the "Add" form
function val(?array $row, string $key): string
{
    return e($row[$key] ?? '');
}

$page_title = 'Admin';
require 'header.php';
?>
<div class="admin-body">
  <h1>Admin</h1>
  <p>Logged in as <strong><?= e($admin['username']) ?></strong></p>

  <!-- ===================== MOVIES ===================== -->
  <section id="movies">
    <h2>Movies</h2>
    <div class="admin-wrap">
      <div>
        <h3><?= $movie_editing ? 'Edit Movie #' . (int)$movie_editing['moviesid'] : 'Add Movie' ?></h3>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="<?= $movie_editing ? 'movie_update' : 'movie_add' ?>">
          <?php if ($movie_editing): ?>
            <input type="hidden" name="moviesid" value="<?= (int)$movie_editing['moviesid'] ?>">
          <?php endif; ?>

          <label>Movie Name <input name="movie_name" required value="<?= val($movie_editing, 'movie_name') ?>"></label>
          <label>Synopsis <textarea name="synopsis" rows="4" required><?= val($movie_editing, 'synopsis') ?></textarea></label>
          <label>Main Cast (comma-separated) <input name="main_cast" value="<?= val($movie_editing, 'main_cast') ?>"></label>

          <div class="admin-row">
            <label>Language <input name="language" value="<?= val($movie_editing, 'language') ?>"></label>
            <label>Genre <input name="genre" value="<?= val($movie_editing, 'genre') ?>"></label>
          </div>
          <div class="admin-row">
            <label>Release Date <input type="date" name="release_date" required value="<?= val($movie_editing, 'release_date') ?>"></label>
            <label>Runtime (minutes, e.g., 135) <input type="number" name="runtime_minutes" min="1" max="600" step="1" value="<?= val($movie_editing, 'runtime_minutes') ?>"></label>
          </div>
          <div class="admin-row">
            <label>Rating (e.g., PG-13, NC-16, M18) <input name="rating" value="<?= val($movie_editing, 'rating') ?>"></label>
            <label>Poster Path (e.g., media/file.jpg) <input name="poster_path" value="<?= val($movie_editing, 'poster_path') ?>"></label>
          </div>

          <button type="submit"><?= $movie_editing ? 'Update Movie' : 'Add Movie' ?></button>
          <?php if ($movie_editing): ?><a class="btn" href="admin.php#movies">Cancel</a><?php endif; ?>
        </form>
      </div>

      <div>
        <h3>All Movies</h3>
        <?php if (!$movie_list): ?>
          <p>No movies yet.</p>
        <?php else: ?>
          <div class="table-scroll">
            <table class="movies-table">
              <thead>
                <tr><th>ID</th><th>Title</th><th>Release</th><th>Genre</th><th>Runtime</th><th>Rating</th><th>Actions</th></tr>
              </thead>
              <tbody>
                <?php foreach ($movie_list as $m): ?>
                  <tr>
                    <td><?= (int)$m['moviesid'] ?></td>
                    <td><?= e($m['movie_name']) ?><?= $m['is_hidden'] ? ' <span class="status status-past">Hidden</span>' : '' ?></td>
                    <td><?= $m['release_date'] ? date('j M Y', strtotime($m['release_date'])) : 'TBA' ?></td>
                    <td><?= e($m['genre']) ?></td>
                    <td><?= e(format_runtime($m['runtime_minutes'])) ?></td>
                    <td><?= e($m['rating']) ?></td>
                    <td>
                      <a class="btn edit-btn" href="admin.php?edit_movie=<?= (int)$m['moviesid'] ?>#movies">Edit</a>
                      <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="movie_toggle_hidden">
                        <input type="hidden" name="moviesid" value="<?= (int)$m['moviesid'] ?>">
                        <button type="submit" class="btn"><?= $m['is_hidden'] ? 'Unhide' : 'Hide' ?></button>
                      </form>
                      <form method="post" onsubmit="return confirm('Delete this movie and all its showtimes?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="movie_delete">
                        <input type="hidden" name="moviesid" value="<?= (int)$m['moviesid'] ?>">
                        <button type="submit" class="btn delete-btn">Delete</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <!-- ===================== MEMBERS ===================== -->
  <section id="members" class="admin-section">
    <h2>Members</h2>
    <div class="admin-wrap">
      <div>
        <h3><?= $member_editing ? 'Edit Member #' . (int)$member_editing['membersid'] : 'Add Member' ?></h3>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="<?= $member_editing ? 'member_update' : 'member_add' ?>">
          <?php if ($member_editing): ?>
            <input type="hidden" name="membersid" value="<?= (int)$member_editing['membersid'] ?>">
          <?php endif; ?>

          <label>Username <input name="username" required value="<?= val($member_editing, 'username') ?>"></label>
          <label>Email <input type="email" name="email" value="<?= val($member_editing, 'email') ?>"></label>
          <label>Password <?= $member_editing ? '(leave blank to keep current)' : '' ?>
            <input type="password" name="password" autocomplete="new-password" <?= $member_editing ? '' : 'required' ?>>
          </label>
          <label class="checkbox-label">
            <input type="checkbox" name="is_admin" value="1" <?= !empty($member_editing['is_admin']) ? 'checked' : '' ?>>
            Admin
          </label>

          <button type="submit"><?= $member_editing ? 'Update Member' : 'Add Member' ?></button>
          <?php if ($member_editing): ?><a class="btn" href="admin.php#members">Cancel</a><?php endif; ?>
        </form>
      </div>

      <div>
        <h3>All Members</h3>
        <?php if (!$member_list): ?>
          <p>No members yet.</p>
        <?php else: ?>
          <div class="table-scroll">
            <table>
              <thead>
                <tr><th>ID</th><th>Username</th><th>Email</th><th>Admin</th><th>Actions</th></tr>
              </thead>
              <tbody>
                <?php foreach ($member_list as $m): ?>
                  <tr>
                    <td><?= (int)$m['membersid'] ?></td>
                    <td><?= e($m['username']) ?></td>
                    <td><?= e($m['email']) ?></td>
                    <td><?= $m['is_admin'] ? 'Yes' : '' ?></td>
                    <td>
                      <a class="btn edit-btn" href="admin.php?edit_member=<?= (int)$m['membersid'] ?>#members">Edit</a>
                      <?php if ((int)$m['membersid'] !== $admin_id): ?>
                        <form method="post" onsubmit="return confirm('Delete this member?');">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="member_delete">
                          <input type="hidden" name="membersid" value="<?= (int)$m['membersid'] ?>">
                          <button type="submit" class="btn delete-btn">Delete</button>
                        </form>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <!-- ===================== SHOWTIMES ===================== -->
  <section id="showtimes" class="admin-section">
    <h2>Showtimes</h2>
    <div class="admin-wrap">
      <div>
        <h3><?= $showtime_editing ? 'Edit Showtime #' . (int)$showtime_editing['showtimeid'] : 'Add Showtime' ?></h3>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="<?= $showtime_editing ? 'showtime_update' : 'showtime_add' ?>">
          <?php if ($showtime_editing): ?>
            <input type="hidden" name="showtimeid" value="<?= (int)$showtime_editing['showtimeid'] ?>">
          <?php endif; ?>

          <label>Movie
            <select name="movie_id" required>
              <option value="">-- select movie --</option>
              <?php foreach ($all_movies as $mv): ?>
                <option value="<?= (int)$mv['moviesid'] ?>"
                  <?= (int)($showtime_editing['movie_id'] ?? 0) === (int)$mv['moviesid'] ? 'selected' : '' ?>>
                  <?= e($mv['movie_name']) ?><?= $mv['is_hidden'] ? ' (hidden)' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <label>Hall
            <select name="hall_id" required>
              <option value="">-- select hall --</option>
              <?php foreach ($all_halls as $hl): ?>
                <option value="<?= (int)$hl['hallsid'] ?>"
                  <?= (int)($showtime_editing['hall_id'] ?? 0) === (int)$hl['hallsid'] ? 'selected' : '' ?>>
                  <?= e($hl['hall_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <div class="admin-row">
            <label>Show Date <input type="date" name="show_date" required value="<?= val($showtime_editing, 'show_date') ?>"></label>
            <label>Show Time <input type="time" name="show_time" required
                   value="<?= e(substr($showtime_editing['show_time'] ?? '', 0, 5)) ?>"></label>
          </div>

          <button type="submit"><?= $showtime_editing ? 'Update Showtime' : 'Add Showtime' ?></button>
          <?php if ($showtime_editing): ?><a class="btn" href="admin.php#showtimes">Cancel</a><?php endif; ?>
        </form>
      </div>

      <div>
        <h3>All Showtimes</h3>
        <?php if (!$showtime_list): ?>
          <p>No showtimes yet.</p>
        <?php else: ?>
          <div class="table-scroll">
            <table>
              <thead>
                <tr><th>ID</th><th>Movie</th><th>Hall</th><th>Date</th><th>Time</th><th>Booked</th><th>Actions</th></tr>
              </thead>
              <tbody>
                <?php foreach ($showtime_list as $s): ?>
                  <tr class="<?= $s['has_started'] ? 'is-past' : '' ?>">
                    <td><?= (int)$s['showtimeid'] ?></td>
                    <td><?= e($s['movie_name']) ?><?= $s['is_hidden'] ? ' <span class="status status-past">Hidden</span>' : '' ?></td>
                    <td><?= e($s['hall_name']) ?></td>
                    <td><?= date('j M Y', strtotime($s['show_date'])) ?></td>
                    <td><?= date('g:i A', strtotime($s['show_time'])) ?></td>
                    <td><?= (int)$s['booked'] ?>/<?= (int)$s['capacity'] ?></td>
                    <td>
                      <a class="btn edit-btn" href="admin.php?edit_showtime=<?= (int)$s['showtimeid'] ?>#showtimes">Edit</a>
                      <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="showtime_toggle_hidden">
                        <input type="hidden" name="showtimeid" value="<?= (int)$s['showtimeid'] ?>">
                        <button type="submit" class="btn"><?= $s['is_hidden'] ? 'Unhide' : 'Hide' ?></button>
                      </form>
                      <form method="post" onsubmit="return confirm('Delete this showtime?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="showtime_delete">
                        <input type="hidden" name="showtimeid" value="<?= (int)$s['showtimeid'] ?>">
                        <button type="submit" class="btn delete-btn">Delete</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <!-- ===================== REPORTS ===================== -->
  <section id="reports">
    <h2>Reports</h2>
    <p>
      <strong><?= (int)$report_totals['tickets'] ?></strong> tickets sold,
      <strong>$<?= number_format($report_totals['revenue'], 2) ?></strong> revenue (confirmed bookings only).
    </p>

    <h3>Sales by Movie</h3>
    <div class="table-scroll">
      <table>
        <thead>
          <tr><th>Movie</th><th>Showtimes</th><th>Tickets Sold</th><th>Revenue</th><th>Cancelled Orders</th></tr>
        </thead>
        <tbody>
          <?php foreach ($report_movies as $r): ?>
            <tr>
              <td><?= e($r['movie_name']) ?><?= $r['is_hidden'] ? ' <span class="status status-past">Hidden</span>' : '' ?></td>
              <td><?= (int)$r['showtimes'] ?></td>
              <td><?= (int)$r['tickets_sold'] ?></td>
              <td>$<?= number_format((float)$r['revenue'], 2) ?></td>
              <td><?= (int)$r['cancelled_orders'] ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <h3>Hall Occupancy</h3>
    <div class="table-scroll">
      <table>
        <thead>
          <tr><th>Hall</th><th>Seats</th><th>Showtimes</th><th>Seats Booked</th><th>Occupancy</th></tr>
        </thead>
        <tbody>
          <?php foreach ($report_halls as $r):
              $capacity = (int)$r['seat_count'] * (int)$r['showtimes']; ?>
            <tr>
              <td><?= e($r['hall_name']) ?></td>
              <td><?= (int)$r['seat_count'] ?></td>
              <td><?= (int)$r['showtimes'] ?></td>
              <td><?= (int)$r['seats_booked'] ?></td>
              <td><?= $capacity > 0 ? number_format(100 * (int)$r['seats_booked'] / $capacity, 1) . '%' : '–' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <h3>Top Customers</h3>
    <?php if (!$report_customers): ?>
      <p>No bookings yet.</p>
    <?php else: ?>
      <div class="table-scroll">
        <table>
          <thead>
            <tr><th>Username</th><th>Bookings</th><th>Cancelled</th><th>Tickets</th><th>Total Spent</th></tr>
          </thead>
          <tbody>
            <?php foreach ($report_customers as $r): ?>
              <tr>
                <td><?= e($r['username']) ?></td>
                <td><?= (int)$r['confirmed_orders'] ?></td>
                <td><?= (int)$r['cancelled_orders'] ?></td>
                <td><?= (int)$r['tickets'] ?></td>
                <td>$<?= number_format((float)$r['total_spent'], 2) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
<?php require 'footer.php'; ?>
