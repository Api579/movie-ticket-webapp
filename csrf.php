<?php
// CSRF protection helpers. Requires session_start() to have been called first.
//
// How it works: each session gets a secret random token. Every form we render includes it
// as a hidden field, and every POST handler checks it. Another website can make your browser
// SEND a form to Lume, but it can't READ the token, so its forged form gets rejected.

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Hidden input to put inside every <form method="post">
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

// Call at the top of every POST handler; stops the request if the token is missing or wrong.
// The usual innocent cause is a form left open until the session expired, so instead of a bare
// error page we show the site's normal error message and send the visitor back to try again.
// (Uses flash(), redirect() and safe_next() from bootstrap.php.)
function csrf_require(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';

    // hash_equals compares in constant time, so the token can't be guessed by timing responses
    if (!is_string($sent) || $expected === '' || !hash_equals($expected, $sent)) {
        flash('error', 'Your session expired or the form was out of date. Please try again.');
        redirect(safe_next(csrf_return_page()));
    }
}

// The page the form was on, e.g. "seats.php?showtime_id=3", taken from the Referer header.
// safe_next() then makes sure it's one of our own pages (never an outside website).
function csrf_return_page(): ?string
{
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $path = parse_url($referer, PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        return null;
    }
    $query = parse_url($referer, PHP_URL_QUERY);
    return basename($path) . (is_string($query) && $query !== '' ? '?' . $query : '');
}
