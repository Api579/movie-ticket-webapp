create database lume;
use lume;

create table movies
(   moviesid int unsigned not null auto_increment primary key,
    movie_name char(100) not null,
    synopsis text,
    main_cast text,
    language char(100),
    release_date date,
    genre char(100),
    runtime char(100),
    rating char(100),
    poster_path varchar(255),
    is_hidden boolean not null default 0   -- hidden from the public site, history kept
);

create table halls
(   hallsid int unsigned not null auto_increment primary key,
    hall_name varchar(50) not null,
    total_rows int not null,
    seats_per_row int not null
);

create table showtimes
(   showtimeid int unsigned not null auto_increment primary key,
    movie_id int unsigned not null,
    show_date date not null,
    show_time time not null,
    hall_id int unsigned not null,
    is_hidden boolean not null default 0,  -- hidden from the public site, history kept
    foreign key (movie_id) references movies(moviesid) on delete cascade,
    foreign key (hall_id) references halls(hallsid) on delete cascade
);

create table seats
(   seatsid int unsigned not null auto_increment primary key,
    hall_id int unsigned not null,
    row_label char(1) not null,
    seat_number int not null,
    foreign key (hall_id) references halls(hallsid)
);

create table members
(   membersid int unsigned not null auto_increment primary key,
    username varchar(50) not null unique,
    password varchar(255) not null,
    email varchar(100),
    is_admin boolean not null default 0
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
