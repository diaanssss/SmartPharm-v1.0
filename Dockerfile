FROM php:8.2-apache
# Додаємо бібліотеки для PostgreSQL та саме розширення
RUN apt-get update && apt-get install -y libpq-dev \
    && docker-php-ext-install pdo pdo_pgsql
# Копіюємо всі файли проекту
COPY . /var/www/html/
# Включаємо rewrite для коректної роботи посилань
RUN a2enmod rewrite