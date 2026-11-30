<?php
require 'bootstrap.php';

// Logout only via the POST form in the nav bar (with CSRF token), so another
// website can't log you out just by linking to this page.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('home.php');
}
csrf_require();

$_SESSION = [];               // forget everything about the logged-in user
session_regenerate_id(true);  // delete the old session on the server and switch to a new, empty one

flash('success', 'You have been logged out.');  // stored in the new session, shown on the next page
redirect('home.php');
