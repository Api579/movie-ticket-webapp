<?php
// The ONE place the app connects to the database. Every page includes this file.
// Credentials can be overridden with environment variables in production;
// the defaults below match a local XAMPP/MAMP setup.
$servername = getenv('DB_HOST') ?: "localhost";
$username   = getenv('DB_USER') ?: "root";
$password   = getenv('DB_PASS') ?: "";
$dbname     = getenv('DB_NAME') ?: "lume";
$dbport     = (int)(getenv('DB_PORT') ?: 3306);

// Make mysqli throw exceptions on errors (default since PHP 8.1; set explicitly to be safe)
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Any error nobody catches ends up here: the details go to the server's error log
// (for you), and the visitor only sees a generic message (no file paths, no SQL).
set_exception_handler(function (Throwable $e) {
    error_log($e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo "<p>Sorry, something went wrong. Please try again later.</p>";
});

$dbconnect = new mysqli($servername, $username, $password, $dbname, $dbport);
$dbconnect->set_charset('utf8mb4');
