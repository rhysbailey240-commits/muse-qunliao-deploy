FROM php:8.2-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libonig-dev libcurl4-openssl-dev ca-certificates \
 && docker-php-ext-install pdo_mysql mbstring curl \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/* \
 && printf 'upload_max_filesize=48M\npost_max_size=50M\nmemory_limit=256M\nsession.save_path=/tmp\n' > /usr/local/etc/php/conf.d/chat.ini

COPY . /srv/app/
RUN mkdir -p /var/www/html/chat \
 && cp -a /srv/app/. /var/www/html/ \
 && cp -a /srv/app/. /var/www/html/chat/ \
 && cp /var/www/html/auth-root.php /var/www/html/lib/auth.php \
 && rm -f /var/www/html/Dockerfile /var/www/html/chat/Dockerfile \
          /var/www/html/docker-entrypoint.sh /var/www/html/chat/docker-entrypoint.sh \
 && chown www-data:www-data /var/www/html /var/www/html/chat

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 10000
ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["apache2-foreground"]
