# Web container: PHP 8.3 with Apache, plus the mysqli extension the app uses to talk to MySQL/MariaDB
FROM php:8.3-apache

RUN docker-php-ext-install mysqli

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# Email: install msmtp, a tiny mail sender, and tell PHP's mail() to hand every email to the
# Mailpit container (see docker-compose.yml). Mailpit catches them so you can read them at
# http://localhost:8025 - nothing is ever sent to a real inbox.
RUN apt-get update \
 && apt-get install -y --no-install-recommends msmtp \
 && rm -rf /var/lib/apt/lists/* \
 && echo 'sendmail_path = "/usr/bin/msmtp -t --host=mailpit --port=1025 --read-envelope-from"' \
    > /usr/local/etc/php/conf.d/mail.ini

# Copy the app into Apache's web folder
COPY . /var/www/html/
