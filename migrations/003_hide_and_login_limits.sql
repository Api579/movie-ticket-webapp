-- Run this ONCE on an existing `lume` database, AFTER 002_orders_dates_cleanup.sql.
-- Fresh installs don't need it: database.sql already includes these changes.
use lume;

-- 1. "Hide" instead of delete: hidden movies/showtimes disappear from the public site
--    but keep their order history (orders can't point at deleted rows).
alter table movies add column is_hidden boolean not null default 0;
alter table showtimes add column is_hidden boolean not null default 0;

-- 2. Failed login attempts, used to lock out password guessing
create table login_attempts
(   attemptid int unsigned not null auto_increment primary key,
    username varchar(50) not null,
    ip varchar(45) not null,
    attempted_at datetime not null default current_timestamp,
    key idx_username_time (username, attempted_at),
    key idx_ip_time (ip, attempted_at)
);
