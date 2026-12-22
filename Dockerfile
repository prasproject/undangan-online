# Undangan Tata & Amos: PHP 8.2 + Apache (satu container, .htaccess yang ada langsung terpakai)
FROM php:8.2-apache

# Ekstensi yang dipakai project: pdo_mysql (DB), gd+exif (thumbnail galeri), zip (impor .xlsx).
# mbstring, curl, simplexml sudah bawaan image ini.
RUN apt-get update \
 && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libwebp-dev libzip-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql gd exif zip opcache \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite headers remoteip expires deflate

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-undangan.ini
COPY docker/apache.conf /etc/apache2/conf-enabled/zz-undangan.conf
COPY docker/entrypoint.sh /usr/local/bin/undangan-entrypoint
RUN chmod +x /usr/local/bin/undangan-entrypoint

# Kode aplikasi masuk ke image. uploads/ ikut sebagai isi awal volume (dipakai sekali saat volume masih kosong).
COPY --chown=www-data:www-data . /var/www/html/
RUN rm -f /var/www/html/api/config.php \
 && mkdir -p /var/www/html/uploads/thumb /var/www/html/uploads/video \
 && chown -R www-data:www-data /var/www/html/uploads

ENTRYPOINT ["undangan-entrypoint"]
CMD ["apache2-foreground"]
