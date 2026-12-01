-- TiDB only: CHECK constraints are ignored unless switched on first:
--   SET GLOBAL tidb_enable_check_constraint = ON;
create database lume;
use lume;

create table movies
(   moviesid int unsigned not null auto_increment primary key,
    movie_name varchar(100) not null,
    synopsis text,
    main_cast text,
    language varchar(100),
    release_date date,
    genre varchar(100),
    runtime_minutes smallint unsigned,      -- e.g. 135 (shown as "2 hr 15 mins")
    rating varchar(100),
    poster_path varchar(255),
    is_hidden boolean not null default 0,  -- hidden from the public site, history kept
    constraint chk_movies_runtime check (runtime_minutes is null or runtime_minutes between 1 and 600)
);

create table halls
(   hallsid int unsigned not null auto_increment primary key,
    hall_name varchar(50) not null,
    total_rows int not null,
    seats_per_row int not null,
    constraint chk_halls_rows  check (total_rows > 0),
    constraint chk_halls_seats check (seats_per_row > 0)
);

create table showtimes
(   showtimeid int unsigned not null auto_increment primary key,
    movie_id int unsigned not null,
    show_date date not null,
    show_time time not null,
    hall_id int unsigned not null,
    is_hidden boolean not null default 0,  -- hidden from the public site, history kept
    unique key uniq_hall_slot (hall_id, show_date, show_time),  -- one showtime per hall per start time
    key idx_show_datetime (show_date, show_time),               -- "upcoming / already started" lookups
    foreign key (movie_id) references movies(moviesid) on delete cascade,
    foreign key (hall_id) references halls(hallsid) on delete cascade
);

create table seats
(   seatsid int unsigned not null auto_increment primary key,
    hall_id int unsigned not null,
    row_label char(1) not null,
    seat_number int not null,
    unique key uniq_hall_seat (hall_id, row_label, seat_number),  -- each seat exists once per hall
    foreign key (hall_id) references halls(hallsid)
);

create table members
(   membersid int unsigned not null auto_increment primary key,
    username varchar(50) not null unique,
    password varchar(255) not null,
    email varchar(100),                    -- stored lower-case; NULL allowed for admin-created accounts
    is_admin boolean not null default 0,
    unique key uniq_members_email (email)  -- one account per email
);

-- One row per checkout ("I bought seats A1, A2 for this showtime").
-- seat_labels/ticket_count/total_amount are a snapshot, so a cancelled order still shows what it was.
create table orders
(   orderid int unsigned not null auto_increment primary key,
    members_id int unsigned not null,
    showtime_id int unsigned not null,
    ticket_count int unsigned not null,
    total_amount decimal(8,2) not null,
    seat_labels varchar(255) not null,
    status enum('confirmed', 'cancelled') not null default 'confirmed',
    created_at datetime not null default current_timestamp,
    cancelled_at datetime null,
    constraint chk_orders_ticket_count check (ticket_count >= 1),
    constraint chk_orders_total        check (total_amount >= 0),
    constraint chk_orders_cancelled_at check ((status = 'cancelled') = (cancelled_at is not null)),
    foreign key (members_id) references members(membersid),
    foreign key (showtime_id) references showtimes(showtimeid)
);

-- One row per seat that is currently booked. A seat is "taken" exactly when a row exists here,
-- and the unique key guarantees one booking per seat per showtime. Cancelling deletes the rows.
create table bookings
(   bookingid int unsigned not null auto_increment primary key,
    order_id int unsigned not null,
    members_id int unsigned not null,
    showtime_id int unsigned not null,
    seat_id int unsigned not null,
    booking_time DATETIME DEFAULT CURRENT_TIMESTAMP,
    unique key uniq_booking_showtime_seat (showtime_id, seat_id),
    foreign key (order_id) references orders(orderid) on delete cascade,
    foreign key (members_id) references members(membersid),
    foreign key (showtime_id) references showtimes(showtimeid),
    foreign key (seat_id) references seats(seatsid)
);

-- Failed login attempts, used to lock out password guessing (see login.php)
create table login_attempts
(   attemptid int unsigned not null auto_increment primary key,
    username varchar(50) not null,
    ip varchar(45) not null,
    attempted_at datetime not null default current_timestamp,
    key idx_username_time (username, attempted_at),
    key idx_ip_time (ip, attempted_at)
);

-- ===== Report views for the admin panel (like simple-db's *_view queries) =====

-- Tickets and revenue per movie. Only confirmed orders count as sales.
create or replace view report_movie_sales as
select m.moviesid,
       m.movie_name,
       m.is_hidden,
       count(distinct s.showtimeid)                                              as showtimes,
       coalesce(sum(case when o.status = 'confirmed' then o.ticket_count end), 0) as tickets_sold,
       coalesce(sum(case when o.status = 'confirmed' then o.total_amount end), 0) as revenue,
       count(case when o.status = 'cancelled' then 1 end)                         as cancelled_orders
from movies m
left join showtimes s on s.movie_id = m.moviesid
left join orders o    on o.showtime_id = s.showtimeid
group by m.moviesid, m.movie_name, m.is_hidden;

-- How full each hall has been: seats booked out of (showtimes x seats in the hall).
create or replace view report_hall_occupancy as
select h.hallsid,
       h.hall_name,
       (select count(*) from seats se where se.hall_id = h.hallsid)  as seat_count,
       (select count(*) from showtimes s where s.hall_id = h.hallsid) as showtimes,
       (select count(*) from bookings b
          join showtimes s on s.showtimeid = b.showtime_id
         where s.hall_id = h.hallsid)                                  as seats_booked
from halls h;

-- Customers by spend (like simple-db's customer_order_count_view + order totals).
create or replace view report_customer_spend as
select mb.membersid,
       mb.username,
       count(case when o.status = 'confirmed' then 1 end)                         as confirmed_orders,
       count(case when o.status = 'cancelled' then 1 end)                         as cancelled_orders,
       coalesce(sum(case when o.status = 'confirmed' then o.ticket_count end), 0) as tickets,
       coalesce(sum(case when o.status = 'confirmed' then o.total_amount end), 0) as total_spent
from members mb
join orders o on o.members_id = mb.membersid
group by mb.membersid, mb.username;
