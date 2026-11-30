# Movie Ticket Booking platform

Full-stack web application using classic stack (HTML/CSS/Javascript/PHP/MySQL) for:
- Browsing movies
- Selecting showtimes and seats
- Booking tickets

## Stack Overview

- **Front-end:** HTML, CSS, JavaScript
- **Back-end:** PHP
- **Database:** MySQL

## Features

- Users:
    - register account: signup, login, logout
    - browse movies and showtimes (started showtimes are shown but can't be booked)
    - select seats
    - buying tickets
    - view and cancel bookings
    - booking receipt, and email confirmation
- Admin panel:
  - manages movies and showtimes (with booked/capacity counts)
  - hide movies/showtimes from the site while keeping their booking history
  - manages user accounts and admin access
- Security: prepared statements, CSRF tokens on every form, server-side validation and pricing,
  database-enforced "one booking per seat", hashed passwords,
  login lockout after repeated wrong passwords, secure cookies under HTTPS

## Project structure

```
movie-ticket-webapp/
├── bootstrap.php           # Loaded first by every page: session, DB, CSRF, helpers, ticket price
├── dbconnect.php           # Database connection (env vars override the local defaults)
├── csrf.php                # CSRF token helpers
├── orders.php              # Shared booking queries + booking emails
├── header.php / footer.php # Page template (head, nav, flash messages / footer)
├── home.php
├── movies.php
├── tickets.js / tickets.php # Movie details + showtimes
├── seats.js / seats.php     # Seat selection
├── booking_confirmation.php # Checkout (POST) + confirmation page (GET)
├── cart.php                 # My Bookings (view, cancel)
├── email_bookings.php       # Preview / send bookings email
├── login.php / signup.php / logout.php
├── formvalidation.js        # Instant sign-up feedback (the server re-checks everything)
├── admin.php                # Admin panel
├── style.css
├── database.sql             # Database schema
├── insert.sql               # Sample data (showtimes are relative to today)
├── migrations/              # Upgrades for databases created from an older database.sql
└── media/                   # Movie posters and banners
```

## Setup

1. Install PHP 8.1+ & MySQL local environment (can use: [XAMPP](https://www.apachefriends.org/) or [MAMP](https://www.mamp.info/)).
2. Create database by running `database.sql`, and then populate with sample data using `insert.sql`.
3. Update credentials with `dbconnect.php` to match local MySQL setup (see notes).
4. Place project folder within the server's document root (`htdocs` for XAMPP) then start Apache and MySQL.
5. Visit `http://localhost/movie-ticket-webapp/home.php`, sign up, then make your account an admin:
   ```sql
   UPDATE members SET is_admin = 1 WHERE username = 'your_username';
   ```

**Upgrading an existing database?** Run the files in `migrations/` in order (each one once).
Back up first (phpMyAdmin > Export).

> **Notes:** `dbconnect.php` contains default local credentials: root user, empty password. Do not use these values or commit real credentials, in production deployment — set the `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS` and `DB_NAME` environment variables instead.
>
> **Email:** booking emails use PHP's `mail()`. A default XAMPP/MAMP install has no mail server, so sending fails gracefully with a message; configure SMTP in `php.ini` to send real email.

**Project done by:**

Apichart Yapakdee ( apichart001@e.ntu.edu.sg)

Krystal Goh Yu Xin( kgoh050@e.ntu.edu.sg)
