# Undangan Tata & Amos: PHP 8.2 + Apache (satu container, .htaccess yang ada langsung terpakai)
FROM php:8.2-apache

# Ekstensi yang dipakai project: pdo_mysql (DB), gd+exif (thumbnail galeri), zip (impor .xlsx).
# mbstring, curl, simplexml sudah bawaan image ini.
RUN set -eux; \
    saved="$(apt-mark showmanual)"; \
    apt-get update; \
    apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libwebp-dev libzip-dev; \
    docker-php-ext-configure gd --with-jpeg --with-webp; \
    docker-php-ext-install -j"$(nproc)" pdo_mysql gd exif zip opcache; \
    # buang paket -dev, sisakan hanya library yang dipakai ekstensi (image lebih kecil)
    apt-mark auto '.*' > /dev/null; apt-mark manual $saved > /dev/null; \
    find /usr/local/lib/php/extensions -name '*.so' -exec ldd '{}' ';' | awk '/=>/ { print $3 }' | sort -u | xargs -r realpath | xargs -r dpkg-query --search | cut -d: -f1 | sort -u | xargs -r apt-mark manual; \
    apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false; \
    rm -rf /var/lib/apt/lists/*; \
    a2enmod rewrite headers remoteip expires deflate

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-undangan.ini
COPY docker/apache.conf /etc/apache2/conf-enabled/zz-undangan.conf
COPY docker/entrypoint.sh /usr/local/bin/undangan-entrypoint
RUN chmod +x /usr/local/bin/undangan-entrypoint

# Kode aplikasi masuk ke image. Foto/video unggahan (uploads/) TIDAK masuk image: dipasang dari folder host.
COPY --chown=www-data:www-data . /var/www/html/
RUN rm -f /var/www/html/api/config.php \
 && mkdir -p /var/www/html/uploads/thumb /var/www/html/uploads/video \
 && chown -R www-data:www-data /var/www/html/uploads

ENTRYPOINT ["undangan-entrypoint"]
CMD ["apache2-foreground"]
