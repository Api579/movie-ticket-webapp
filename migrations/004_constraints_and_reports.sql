-- Run this ONCE on an existing database, AFTER 003_hide_and_login_limits.sql.
-- Fresh installs don't need it: database.sql already includes these changes.
-- Tip: back up first (phpMyAdmin > Export, or TiDB Cloud > Backup).
--
-- Works on MySQL, MariaDB and TiDB. Each change is its own statement so that if one fails,
-- you can see which one, fix the data, and carry on from that line.
--
-- TiDB only: CHECK constraints are ignored unless they are switched on. Run this first:
--   SET GLOBAL tidb_enable_check_constraint = ON;
-- If your TiDB plan doesn't allow it, the rest still works; only the CHECKs won't be enforced
-- (the PHP code validates the same things anyway).
use lume;   -- change this if your database has another name (e.g. on TiDB Cloud)


-- ===== 0. Find bad data first. Every query below should return NO rows. =====
-- Fix or delete what they find, otherwise the matching step later in this file will fail.
--
--   -- same email on two accounts (after lower-casing, step 1)
--   select lower(email), count(*) from members where email is not null group by lower(email) having count(*) > 1;
--   -- the same seat listed twice in a hall
--   select hall_id, row_label, seat_number, count(*) from seats group by hall_id, row_label, seat_number having count(*) > 1;
--   -- two showtimes in the same hall at the same start time
--   select hall_id, show_date, show_time, count(*) from showtimes group by hall_id, show_date, show_time having count(*) > 1;
--   -- orders whose status and cancelled_at disagree
--   select * from orders where (status = 'cancelled') <> (cancelled_at is not null);


-- ===== 1. One account per email (like simple-db's Unique_Customer_Email) =====
-- Emails are stored lower-case so "Ann@x.com" and "ann@x.com" count as the same address
-- (TiDB compares text case-sensitively by default; MySQL/MariaDB usually don't).
update members set email = lower(trim(email)) where email is not null;
update members set email = null where email = '';
alter table members add unique key uniq_members_email (email);


-- ===== 2. Each seat exists once per hall =====
alter table seats add unique key uniq_hall_seat (hall_id, row_label, seat_number);


-- ===== 3. A hall can't have two showtimes starting at the same moment =====
alter table showtimes add unique key uniq_hall_slot (hall_id, show_date, show_time);


-- ===== 4. Index for "upcoming / already started" lookups (like simple-db's Index_Order_Date) =====
alter table showtimes add index idx_show_datetime (show_date, show_time);


-- ===== 5. CHECK constraints (like simple-db's Product_Price_Range etc.) =====
alter table halls  add constraint chk_halls_rows  check (total_rows > 0);
alter table halls  add constraint chk_halls_seats check (seats_per_row > 0);
alter table orders add constraint chk_orders_ticket_count check (ticket_count >= 1);
alter table orders add constraint chk_orders_total        check (total_amount >= 0);
alter table orders add constraint chk_orders_cancelled_at check ((status = 'cancelled') = (cancelled_at is not null));


-- ===== 6. Text columns: fixed-width char(100) -> varchar(100) =====
alter table movies modify movie_name varchar(100) not null;
alter table movies modify `language` varchar(100);
alter table movies modify genre      varchar(100);
alter table movies modify rating     varchar(100);


-- ===== 7. runtime: text like '2 hr 15 mins' -> a number of minutes =====
-- Storing minutes lets the site work out end times and sort/compare runtimes.
alter table movies add column runtime_minutes smallint unsigned null after runtime;

update movies set runtime_minutes = case
    -- '2 hr 15 mins', '1 hr 1 min', '2 hrs 5 mins'
    when runtime regexp '^[0-9]+ hrs? [0-9]+ mins?$'
        then cast(substring_index(runtime, ' ', 1) as unsigned) * 60
           + cast(substring_index(substring_index(runtime, ' ', 3), ' ', -1) as unsigned)
    -- '2 hr', '2 hrs'
    when runtime regexp '^[0-9]+ hrs?$'
        then cast(substring_index(runtime, ' ', 1) as unsigned) * 60
    -- '95 mins', '95 min'
    when runtime regexp '^[0-9]+ mins?$'
        then cast(substring_index(runtime, ' ', 1) as unsigned)
    else null   -- 'N/A' or anything typed in another format
end;

alter table movies add constraint chk_movies_runtime check (runtime_minutes is null or runtime_minutes between 1 and 600);

-- Check the conversion: this lists movies whose runtime text couldn't be read.
-- Fix them by hand (update movies set runtime_minutes = 135 where moviesid = ...) BEFORE the drop.
select moviesid, movie_name, runtime from movies where runtime_minutes is null and runtime <> 'N/A';

alter table movies drop column runtime;


-- ===== 8. Report views for the admin panel (like simple-db's *_view queries) =====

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
