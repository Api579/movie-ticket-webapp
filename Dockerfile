# Web container: PHP 8.3 with Apache, plus the mysqli extension the app uses to talk to MySQL/MariaDB
FROM php:8.3-apache

RUN docker-php-ext-install mysqli

# Copy the app into Apache's web folder
COPY . /var/www/html/
