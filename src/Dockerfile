FROM docker.io/library/php:8.3-apache

# Cloud Run передаёт порт в переменной PORT (по умолчанию 8080)
RUN sed -ri 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
 && printf '%s\n' \
    'ServerName localhost' \
    'ServerTokens Prod' \
    'ServerSignature Off' \
    '<VirtualHost *:8080>' \
    '  DocumentRoot /app/public' \
    '  <Directory /app/public>' \
    '    Require all granted' \
    '    Options -Indexes' \
    '    AllowOverride None' \
    '    DirectoryIndex index.php' \
    '    FallbackResource /index.php' \
    '  </Directory>' \
    '</VirtualHost>' > /etc/apache2/sites-available/000-default.conf \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

WORKDIR /app
COPY autoload.php ./
COPY app ./app
COPY prompts ./prompts
COPY public ./public

EXPOSE 8080
