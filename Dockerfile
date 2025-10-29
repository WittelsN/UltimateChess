# PHP runtime with MySQL support
FROM php:8.2-cli

# Enable PDO MySQL
RUN docker-php-ext-install pdo pdo_mysql

# Optional perf
RUN docker-php-ext-install opcache && docker-php-ext-enable opcache

WORKDIR /app
COPY . /app

# Railway provides $PORT at runtime
EXPOSE 8080
ENV PORT=8080

# Serve the repo root (public files are your *.html, php/)
CMD ["sh","-c","php -S 0.0.0.0:${PORT} -t ."]
