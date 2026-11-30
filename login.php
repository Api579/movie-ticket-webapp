<?php
require 'bootstrap.php';

if (current_member_id() !== null) {
    redirect('home.php');  // already logged in
}

// Where to go after logging in (e.g. back to the seats page). Checked by safe_next().
$next = safe_next($_POST['next'] ?? $_GET['next'] ?? null);

// Brute-force protection: after too many wrong passwords in a short time, stop checking passwords
// for a while. Counted in a sliding window: old failures expire on their own.
//
// Two limits:
//  1. Per username + IP pair (5): one connection gets 5 guesses at one account. We deliberately do
//     NOT lock by username alone: then anyone could lock you out of YOUR account just by typing
//     wrong passwords for your username. With the pair, an attacker only locks themselves out,
//     and you can still log in from your own connection.
//  2. Per IP (50): a backstop so one connection can't try many different accounts.
//
// Known trade-offs (good to mention if asked "what are the downsides?"):
//  - An attacker with many IP addresses (a botnet) gets 5 guesses per IP per account. Big sites add
//    CAPTCHAs or growing delays instead of (or as well as) lockouts; overkill for this project.
//  - AFTER DEPLOYING: check that $_SERVER['REMOTE_ADDR'] shows YOUR real IP. Some hosts put a proxy
//    in front of PHP, so every visitor appears to have the proxy's IP. Then limit 2 would lock out
//    everyone at once: raise or remove MAX_FAILURES_PER_IP. (The real IP may be in X-Forwarded-For,
//    but only trust that header if your host documents that its proxy sets it: visitors can fake it.)
const LOCKOUT_WINDOW_MINUTES = 15;
const MAX_FAILURES_PER_USERNAME_AND_IP = 5;
const MAX_FAILURES_PER_IP = 50;

// Returns how many minutes until this username/IP may try again, or 0 if not locked out.
// Rule: you're locked out while your Nth most recent failure (N = the limit) is still inside the
// window, and you're free again the moment it expires.
function lockout_minutes(mysqli $db, string $username, string $ip): int
{
    $checks = [
        // [WHERE condition (fixed text, never from the user), values for its ?s, limit]
        ['username = ? AND ip = ?', [$username, $ip], MAX_FAILURES_PER_USERNAME_AND_IP],
        ['ip = ?',                  [$ip],            MAX_FAILURES_PER_IP],
    ];
    $seconds_left = 0;
    foreach ($checks as [$condition, $values, $limit]) {
        $statement = $db->prepare(
            "SELECT TIMESTAMPDIFF(SECOND, NOW(), attempted_at + INTERVAL " . LOCKOUT_WINDOW_MINUTES . " MINUTE)
             FROM login_attempts
             WHERE $condition
             ORDER BY attempted_at DESC
             LIMIT 1 OFFSET " . ($limit - 1)
        );
        $statement->execute($values);
        $row = $statement->get_result()->fetch_row();
        $statement->close();
        if ($row) {
            $seconds_left = max($seconds_left, (int)$row[0]);
        }
    }
    return $seconds_left > 0 ? (int)ceil($seconds_left / 60) : 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();

    $username = trim($_POST['username'] ?? '');
    // NOT trimmed: signup stores the password exactly as typed, so login must compare it exactly too
    $password = $_POST['password'] ?? '';
   
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    // On Render, every request arrives through Cloudflare, so REMOTE_ADDR is the server itself (::1).
    // Cloudflare puts the visitor's real IP in CF-Connecting-IP and rejects requests that try to fake it.
    // Only trust it where TRUST_CF_CONNECTING_IP=true is set (on Render), never locally.
    if (getenv('TRUST_CF_CONNECTING_IP') === 'true') {
        $cf_ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
        if (filter_var($cf_ip, FILTER_VALIDATE_IP)) {
            $ip = $cf_ip;
        }
    }

    $wait = lockout_minutes($dbconnect, $username, $ip);
    if ($wait > 0) {
        // Don't even check the password while locked out, so guessing gains nothing
        flash('error', "Too many failed login attempts. Please try again in $wait minute" . ($wait === 1 ? '' : 's') . '.');
        $_SESSION['old_username'] = $username;
        redirect('login.php?next=' . urlencode($next));
    }

    $statement = $dbconnect->prepare("SELECT membersid, username, password, is_admin FROM members WHERE username = ?");
    $statement->bind_param("s", $username);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();

    if ($row && password_verify($password, $row['password'])) {
        // Successful login clears the failures from THIS connection only, so an attacker's
        // failures (from their own IP) still count against them
        $statement = $dbconnect->prepare("DELETE FROM login_attempts WHERE username = ? AND ip = ?");
        $statement->bind_param("ss", $username, $ip);
        $statement->execute();
        $statement->close();

        session_regenerate_id(true);     // new session ID, so a planted one is useless
        unset($_SESSION['csrf_token']);  // fresh CSRF token for the logged-in session

        $_SESSION['valid_user'] = $row['username'];
        $_SESSION['member_id'] = (int)$row['membersid'];
        $_SESSION['is_admin'] = (bool)$row['is_admin'];  // only used to show the Admin link

        flash('success', 'Welcome back, ' . $row['username'] . '!');
        redirect($next);
    }

    // Record the failure (also for usernames that don't exist, so the lockout behaves the same
    // either way), and tidy away records too old to matter
    $statement = $dbconnect->prepare("INSERT INTO login_attempts (username, ip) VALUES (?, ?)");
    $statement->bind_param("ss", $username, $ip);
    $statement->execute();
    $statement->close();
    $dbconnect->query("DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY");

    // Same message whether the username or the password was wrong, so attackers
    // can't use this form to discover which usernames exist
    flash('error', 'Invalid username or password.');
    $_SESSION['old_username'] = $username;
    redirect('login.php?next=' . urlencode($next));
}

$old_username = $_SESSION['old_username'] ?? '';
unset($_SESSION['old_username']);

$page_title = 'Login';
require 'header.php';
?>
  <div class="login-signup">
    <h1>Login</h1>

    <form method="post" action="login.php">
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">

      <label for="username">Username:</label>
      <input type="text" name="username" id="username" required autocomplete="username"
             value="<?= e($old_username) ?>" placeholder="Enter your username">

      <label for="password">Password:</label>
      <input type="password" name="password" id="password" required autocomplete="current-password"
             placeholder="Enter your password">

      <input type="submit" value="Login" class="btn">
    </form>

    <div class="bottom">
      <p>Don't have an account? <a href="signup.php">Sign up</a></p>
    </div>
  </div>
<?php require 'footer.php'; ?>
