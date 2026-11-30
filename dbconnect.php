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

// Hosted databases (e.g. TiDB Cloud) require an encrypted TLS connection: set DB_SSL=true.
// Locally (XAMPP/MAMP/Docker) leave DB_SSL unset and it connects without TLS as before.
$dbconnect = mysqli_init();
$flags = 0;
if (getenv('DB_SSL') === 'true') {
    // Verify the server's certificate against the system's trusted certificate authorities
    $dbconnect->ssl_set(null, null, '/etc/ssl/certs/ca-certificates.crt', null, null);
    $flags = MYSQLI_CLIENT_SSL;
}
$dbconnect->real_connect($servername, $username, $password, $dbname, $dbport, null, $flags);
$dbconnect->set_charset('utf8mb4');
