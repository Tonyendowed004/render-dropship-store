FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl libcurl4-openssl-dev libonig-dev \
    && curl -fsSL https://letsencrypt.org/certs/isrgrootx1.pem -o /usr/local/share/ca-certificates/isrgrootx1.crt \
    && update-ca-certificates \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install pdo_mysql mysqli mbstring curl \
    && a2enmod rewrite headers

COPY . /var/www/html/
COPY render-start.sh /usr/local/bin/render-start

RUN chmod 755 /usr/local/bin/render-start \
    && chown -R www-data:www-data /var/www/html \
    && printf '%s\\n' 'ServerTokens Prod' 'ServerSignature Off' >> /etc/apache2/conf-available/security.conf \
    && a2enconf security

WORKDIR /var/www/html
EXPOSE 10000
CMD ["/usr/local/bin/render-start"]
