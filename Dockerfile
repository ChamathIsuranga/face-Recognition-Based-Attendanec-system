# Use an official PHP image with Apache
FROM php:8.2-apache

# Install the mysqli extension needed to connect to MySQL/Clever Cloud
RUN docker-php-ext-install mysqli && docker-php-ext-enable mysqli

# Copy all website files to the Apache web root
COPY . /var/www/html/

# Expose port 80 (standard HTTP port)
EXPOSE 80
