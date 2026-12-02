# Image de production d'AURELIA ACADEMY : PHP 8.3 + Apache + PostgreSQL
FROM php:8.3-apache

# Extension PostgreSQL pour PHP (PDO)
RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev \
 && docker-php-ext-install pdo pdo_pgsql \
 && rm -rf /var/lib/apt/lists/*

RUN a2enmod rewrite headers

# Réglages PHP de production : aucune erreur affichée aux visiteurs
RUN printf '%s\n' \
    'display_errors=Off' \
    'log_errors=On' \
    'expose_php=Off' \
    'post_max_size=64M' \
    'upload_max_filesize=8M' \
    'memory_limit=256M' \
    > /usr/local/etc/php/conf.d/aurelia.ini

# Pas de listing de dossiers ; config/, database/ et docker/ ne sont jamais servis
RUN printf '%s\n' \
    'ServerName localhost' \
    '<Directory /var/www/html>' \
    '    Options -Indexes' \
    '</Directory>' \
    '<DirectoryMatch "^/var/www/html/(config|database|docker)">' \
    '    Require all denied' \
    '</DirectoryMatch>' \
    > /etc/apache2/conf-available/aurelia.conf \
 && a2enconf aurelia

WORKDIR /var/www/html
COPY . .
RUN chmod +x docker/entrypoint.sh

# Render fournit le port réel via la variable PORT (10000 par défaut)
EXPOSE 10000
ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
