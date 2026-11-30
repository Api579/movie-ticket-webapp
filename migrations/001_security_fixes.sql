-- Run this ONCE on an existing `lume` database (created from the old database.sql).
-- Fresh installs don't need it: database.sql already includes these changes.
use lume;

-- 1. Admin flag stored in the database instead of hardcoded usernames.
alter table members add column is_admin boolean not null default 0;

-- 2. A seat can only be booked once per showtime. The database enforces this,
--    so two simultaneous checkouts can't both succeed.
--    If this fails with "Duplicate entry", you already have double-bookings; find them with:
--      select showtime_id, seat_id, count(*) from bookings
--      group by showtime_id, seat_id having count(*) > 1;
alter table bookings add unique key uniq_booking_showtime_seat (showtime_id, seat_id);
alter table showtime_seats add unique key uniq_showtime_seat (showtime_id, seat_id);

-- 3. Make your own account(s) admin (sign up through the site first):
-- update members set is_admin = 1 where username in ('your_username');
