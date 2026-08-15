FROM php:8.5-apache-bookworm

ARG POMOBO_UID=1000
ARG POMOBO_GID=1000

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libicu-dev \
        libzip-dev \
        sqlite3 \
        unzip \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        intl \
        pcntl \
        pdo_mysql \
        zip \
    && groupadd --gid "${POMOBO_GID}" pomobo \
    && useradd --uid "${POMOBO_UID}" --gid "${POMOBO_GID}" --no-create-home pomobo \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

ENV APACHE_RUN_USER=pomobo APACHE_RUN_GROUP=pomobo
COPY docker/apache/ports.conf /etc/apache2/ports.conf
COPY docker/apache/pomobo.conf /etc/apache2/sites-available/000-default.conf
COPY docker/apache/uploads.ini /usr/local/etc/php/conf.d/pomobo-uploads.ini
COPY docker/apache/provider-icons/ /srv/provider-icons/

RUN chown -R pomobo:pomobo /srv/provider-icons

WORKDIR /srv/pomobo

EXPOSE 8000