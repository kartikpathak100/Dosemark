FROM php:8.4-cli-alpine
RUN docker-php-ext-install pdo_mysql
WORKDIR /app
COPY . .
USER www-data
EXPOSE 3000
CMD ["php", "-S", "0.0.0.0:3000", "-t", "public", "public/router.php"]
