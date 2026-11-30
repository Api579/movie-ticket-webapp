-- Run this ONCE on an existing `lume` database, AFTER 001_security_fixes.sql.
-- Fresh installs don't need it: database.sql already includes these changes.
-- Tip: back up first (phpMyAdmin > Export).
use lume;

-- 1. movies.release_date: text -> DATE
--    Old rows look like 'Fri, 5 Sept 2025'; rows added via admin look like '2025-09-05'.
alter table movies add column release_date_new date null after release_date;
update movies set release_date_new = case
    when release_date regexp '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' then str_to_date(release_date, '%Y-%m-%d')
    else str_to_date(replace(release_date, 'Sept', 'Sep'), '%a, %e %b %Y')
end;
alter table movies drop column release_date;
alter table movies change release_date_new release_date date null;

-- 2. orders: one row per checkout, so multi-seat bookings stay together and can be cancelled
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

--    Turn existing bookings into orders (grouped the way the old My Bookings page grouped them)
alter table bookings add column order_id int unsigned null after bookingid;

insert into orders (members_id, showtime_id, ticket_count, total_amount, seat_labels, created_at)
select b.members_id, b.showtime_id, count(*), count(*) * 12.00,
       group_concat(concat(s.row_label, s.seat_number) order by s.row_label, s.seat_number separator ', '),
       b.booking_time
from bookings b
join seats s on s.seatsid = b.seat_id
group by b.members_id, b.showtime_id, b.booking_time;

update bookings b
join orders o on o.members_id = b.members_id
             and o.showtime_id = b.showtime_id
             and o.created_at = b.booking_time
set b.order_id = o.orderid;

alter table bookings
    modify order_id int unsigned not null,
    add foreign key (order_id) references orders(orderid) on delete cascade;

-- 3. showtime_seats duplicated what `bookings` already says (a seat is taken when a booking exists)
drop table showtime_seats;
