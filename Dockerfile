FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl libcurl4-openssl-dev libonig-dev \
    && curl -fsSL https://letsencrypt.org/certs/isrgrootx1.pem -o /usr/local/share/ca-certificates/isrgrootx1.crt \
    && update-ca-certificates \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install pdo_mysql mysqli mbstring curl \
    && a2enmod rewrite headers

COPY . /var/www/html/

RUN chown -R www-data:www-data /var/www/html \
    && printf '%s\n' 'ServerTokens Prod' 'ServerSignature Off' >> /etc/apache2/conf-available/security.conf \
    && a2enconf security

WORKDIR /var/www/html

# Render supplies PORT. Apache is configured at container startup to use it.
EXPOSE 10000
CMD ["/bin/sh", "-c", "PORT=${PORT:-10000}; sed -ri 's/^Listen [0-9]+/Listen '"$PORT"'/' /etc/apache2/ports.conf; sed -ri 's/<VirtualHost \\*:([0-9]+)>/<VirtualHost *:'"$PORT"'>/' /etc/apache2/sites-available/000-default.conf; exec apache2-foreground"]
