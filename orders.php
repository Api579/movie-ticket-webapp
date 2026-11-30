<?php
// Shared code for reading a member's orders and emailing them.
// Used by cart.php, booking_confirmation.php and email_bookings.php. Requires bootstrap.php.

// All orders for a member (newest first), or just one order when $order_id is given.
// The member_id condition means nobody can view someone else's order by changing the URL.
function fetch_orders(mysqli $db, int $member_id, ?int $order_id = null): array
{
    $sql = "SELECT o.orderid, o.ticket_count, o.total_amount, o.seat_labels, o.status,
                   o.created_at, o.cancelled_at,
                   st.show_date, st.show_time,
                   TIMESTAMP(st.show_date, st.show_time) <= NOW() AS has_started,
                   m.movie_name, m.poster_path, h.hall_name
            FROM orders o
            JOIN showtimes st ON o.showtime_id = st.showtimeid
            JOIN movies m ON st.movie_id = m.moviesid
            JOIN halls h ON st.hall_id = h.hallsid
            WHERE o.members_id = ?";

    if ($order_id !== null) {
        $statement = $db->prepare($sql . " AND o.orderid = ?");
        $statement->bind_param("ii", $member_id, $order_id);
    } else {
        $statement = $db->prepare($sql . " ORDER BY o.created_at DESC, o.orderid DESC");
        $statement->bind_param("i", $member_id);
    }
    $statement->execute();
    $orders = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();
    return $orders;
}

// HTML body for a bookings email. Inline styles because most email apps ignore <style> tags.
function orders_email_html(string $username, array $orders): string
{
    $rows = '';
    foreach ($orders as $o) {
        $rows .= '<tr>'
            . '<td>' . e($o['movie_name']) . '</td>'
            . '<td>' . e($o['hall_name']) . '</td>'
            . '<td>' . date('D, d M Y', strtotime($o['show_date'])) . '</td>'
            . '<td>' . date('g:i A', strtotime($o['show_time'])) . '</td>'
            . '<td>' . e($o['seat_labels']) . '</td>'
            . '<td>$' . number_format((float)$o['total_amount'], 2) . '</td>'
            . '</tr>';
    }
    $cell = 'style="padding:6px 10px;border:1px solid #ccc;text-align:left"';
    $rows = str_replace('<td>', "<td $cell>", $rows);

    return '<div style="font-family:Arial,sans-serif">'
        . '<h2>Your Lume bookings</h2>'
        . '<p>Hi ' . e($username) . ', here are your upcoming bookings:</p>'
        . '<table style="border-collapse:collapse">'
        . "<tr><th $cell>Movie</th><th $cell>Hall</th><th $cell>Date</th><th $cell>Time</th><th $cell>Seats</th><th $cell>Total</th></tr>"
        . $rows
        . '</table>'
        . '<p>Please arrive 15 minutes before the show. Enjoy the movie!</p>'
        . '</div>';
}

// Returns true if PHP handed the email to a mail server.
// A default XAMPP/MAMP install has no mail server configured, so this returns false locally;
// configure SMTP in php.ini (or use a library like PHPMailer) to send real email.
function send_html_email(string $to, string $subject, string $html): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $from = getenv('MAIL_FROM') ?: 'no-reply@lume.local';
    $headers = [
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/html; charset=UTF-8',
        'From' => 'Lume Cinema <' . $from . '>',
    ];
    // @ hides the PHP warning when no mail server exists; we report failure via the return value instead
    return @mail($to, $subject, $html, $headers);
}

function member_contact(mysqli $db, int $member_id): ?array
{
    $statement = $db->prepare("SELECT username, email FROM members WHERE membersid = ?");
    $statement->bind_param("i", $member_id);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    return $row ?: null;
}
