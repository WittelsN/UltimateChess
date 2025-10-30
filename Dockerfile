FROM php:8.2-cli

RUN docker-php-ext-install pdo pdo_mysql

RUN docker-php-ext-install opcache && docker-php-ext-enable opcache

WORKDIR /app
COPY . /app

EXPOSE 8080
ENV PORT=8080

CMD ["sh","-c","php -S 0.0.0.0:${PORT} -t ."]
