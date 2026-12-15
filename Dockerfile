FROM php:8.4-apache

WORKDIR /var/www/html

RUN apt-get update \
 && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install pdo_mysql gd \
 && rm -rf /var/lib/apt/lists/* \
 && printf '%s\n' \
    '<Directory /var/www/html>' \
    '    Options -Indexes' \
    '    AllowOverride All' \
    '</Directory>' > /etc/apache2/conf-available/petfinder.conf \
 && a2enconf petfinder \
 && printf '%s\n' \
    'upload_max_filesize=6M' \
    'post_max_size=20M' \
    'display_errors=Off' \
    'log_errors=On' \
    'zend.exception_ignore_args=On' \
    > "$PHP_INI_DIR/conf.d/petfinder.ini"

COPY *.php ./
COPY sw.js ./
COPY admin/ ./admin/
COPY api/ ./api/
COPY assets/ ./assets/
COPY config/database.php config/security.php config/.htaccess ./config/
COPY includes/ ./includes/
COPY uploads/.htaccess ./uploads/.htaccess

CMD ["sh", "-c", "install -d -o www-data -g www-data uploads/pets && exec apache2-foreground"]
