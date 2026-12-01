<?php
// Loaded at the very top of EVERY page, before any HTML is sent.
// One place for: session settings, database, CSRF, and small shared helpers.

// True when the site is being served over HTTPS
$is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || getenv('FORCE_HTTPS') === 'true';

session_set_cookie_params([
    'httponly' => true,      // JavaScript can't read the session cookie (limits damage from XSS)
    'samesite' => 'Lax',     // browser won't send the cookie on cross-site form POSTs (extra CSRF defence)
    'secure'   => $is_https, // under HTTPS, never send the cookie over plain http (where it could be sniffed).
                             // Automatic, so local XAMPP on http:// keeps working.
]);
session_start();

require __DIR__ . '/dbconnect.php';
require __DIR__ . '/csrf.php';

// Single source of truth for the ticket price. seats.php passes it to seats.js for display;
// booking_confirmation.php uses it to charge. Change it here and everything follows.
const TICKET_PRICE = 12.00;

// Escape text for safe output inside HTML (prevents XSS). Use for EVERY value from the DB or user.
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

// 135 -> "2 hr 15 mins". movies.runtime_minutes is a number so it can be sorted and used for end times.
function format_runtime(int|string|null $minutes): string
{
    $minutes = (int)$minutes;
    if ($minutes <= 0) {
        return 'N/A';
    }
    $hours = intdiv($minutes, 60);
    $rest  = $minutes % 60;
    $parts = [];
    if ($hours > 0) {
        $parts[] = "$hours hr";
    }
    if ($rest > 0) {
        $parts[] = $rest . ($rest === 1 ? ' min' : ' mins');
    }
    return implode(' ', $parts);
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

// "Flash" messages: saved in the session, shown once on the NEXT page, then deleted.
// This is how a page can say "Booking confirmed!" after a redirect (replaces alert() pop-ups).
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function current_member_id(): ?int
{
    return isset($_SESSION['member_id']) ? (int)$_SESSION['member_id'] : null;
}

// Only allow redirecting back to one of OUR pages, e.g. "seats.php?showtime_id=3".
// Without this check, login.php?next=https://evil.example would be an "open redirect".
function safe_next(?string $next): string
{
    if ($next !== null && preg_match('/^[a-z_]+\.php(\?[A-Za-z0-9_=&%.-]*)?$/', $next)) {
        return $next;
    }
    return 'home.php';
}

// Send visitors who aren't logged in to the login page, then back here afterwards
function require_login(?string $return_to = null): int
{
    $member_id = current_member_id();
    if ($member_id === null) {
        if ($return_to === null) {
            $query = $_SERVER['QUERY_STRING'] ?? '';
            $return_to = basename($_SERVER['SCRIPT_NAME']) . ($query !== '' ? '?' . $query : '');
        }
        flash('error', 'Please log in first.');
        redirect('login.php?next=' . urlencode($return_to));
    }
    return $member_id;
}

// Checks the database on every request, so revoking admin takes effect immediately.
// Returns the admin's members row.
function require_admin(mysqli $db): array
{
    $member_id = require_login();
    $statement = $db->prepare("SELECT membersid, username, is_admin FROM members WHERE membersid = ?");
    $statement->bind_param("i", $member_id);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();

    if (!$row || !$row['is_admin']) {
        flash('error', 'Admins only.');
        redirect('home.php');
    }
    $_SESSION['is_admin'] = true;
    return $row;
}
