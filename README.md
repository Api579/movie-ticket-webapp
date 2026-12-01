# Movie Ticket Booking platform

Full-stack web application using classic stack (HTML/CSS/Javascript/PHP/MySQL) for:
- Browsing movies
- Selecting showtimes and seats
- Booking tickets

## Screenshots

| Home | Seat selection |
|---|---|
| ![Home page](screenshots/home.png) | ![Choosing seats for a showtime](screenshots/seat-selection.png) |

| Booking confirmation | My Bookings |
|---|---|
| ![Booking confirmation](screenshots/booking-confirmation.png) | ![My Bookings page with cancel buttons](screenshots/my-bookings.png) |

| Admin panel | Booking email (caught by Mailpit) |
|---|---|
| ![Admin panel](screenshots/admin.png) | ![Bookings email shown in Mailpit](screenshots/email-mailpit.png) |

## Stack Overview

- **Front-end:** HTML, CSS, JavaScript
- **Back-end:** PHP
- **Database:** MySQL
- **Dev environment:** Docker Compose (PHP + Apache, MariaDB, Mailpit), or XAMPP/MAMP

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
  - reports: sales by movie, hall occupancy, top customers (from `report_*` views in the database)
- Security: prepared statements, CSRF tokens on every form, server-side validation and pricing,
  database-enforced "one booking per seat", one account per email and no clashing showtimes,
  CHECK constraints on quantities and amounts, hashed passwords,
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
├── media/                   # Movie posters and banners
├── screenshots/             # Images used in this README
├── Dockerfile               # Web container: PHP 8.3 + Apache + mail sender
└── docker-compose.yml       # Web, database and Mailpit containers
```

## Run with Docker (easiest)

1. Install [Docker Desktop](https://www.docker.com/products/docker-desktop/) and start it.
2. In the project folder, run:
   ```
   docker compose up
   ```
   The first run downloads PHP, MariaDB and Mailpit, which takes a few minutes.
   The database and sample data are created automatically.
3. Open the site: **http://localhost:8080/home.php**
4. Sign up, then make your account an admin (replace `your_username`), and log out and back in:
   ```
   docker compose exec db mariadb -uroot -plume_dev_password lume -e "update members set is_admin=1 where username='your_username'"
   ```
5. Emails the site sends (booking confirmations, "Email my bookings") appear in Mailpit:
   **http://localhost:8025**. Nothing is sent to real inboxes.

- Stop: `Ctrl+C`, or `docker compose down`
- Reset everything (deletes all accounts and bookings): `docker compose down -v`
- Keep your data but apply a new migration instead (example for 004):
  ```
  docker compose exec -T db mariadb -uroot -plume_dev_password lume < migrations/004_constraints_and_reports.sql
  ```
  `database.sql` only runs the first time the database volume is created, so an existing volume
  needs the migration (or a reset).

## Run with XAMPP / MAMP

1. Install PHP 8.1+ & MySQL local environment (can use: [XAMPP](https://www.apachefriends.org/) or [MAMP](https://www.mamp.info/)).
2. Create database by running `database.sql`, and then populate with sample data using `insert.sql`.
3. Update credentials with `dbconnect.php` to match local MySQL setup (see notes).
4. Place project folder within the server's document root (`htdocs` for XAMPP) then start Apache and MySQL.
5. Visit `http://localhost/movie-ticket-webapp/home.php`, sign up, then make your account an admin:
   ```sql
   UPDATE members SET is_admin = 1 WHERE username = 'your_username';
   ```

**Upgrading an existing database?** Run the files in `migrations/` in order (each one once).
Back up first (phpMyAdmin > Export). Each migration lists queries at the top that find data it would reject.

> **TiDB:** CHECK constraints are only enforced after `SET GLOBAL tidb_enable_check_constraint = ON;`.
> Run that before `database.sql` or migration 004. If your plan doesn't allow it, everything else still works.

> **Notes:** `dbconnect.php` contains default local credentials: root user, empty password. Do not use these values or commit real credentials, in production deployment — set the `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS` and `DB_NAME` environment variables instead. The password in `docker-compose.yml` is for local development only.
>
> **Email:** booking emails use PHP's `mail()`. With Docker they are caught by Mailpit (see above). A default XAMPP/MAMP install has no mail server, so sending fails gracefully with a message; configure SMTP in `php.ini` to send real email.

**Project done by:**

Apichart Yapakdee ( apichart001@e.ntu.edu.sg)

Krystal Goh Yu Xin( kgoh050@e.ntu.edu.sg)

