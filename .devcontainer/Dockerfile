FROM mcr.microsoft.com/devcontainers/php:1-8.3-bookworm
# Dépôt Yarn de l'image : clé GPG expirée qui casse apt update
RUN rm -f /etc/apt/sources.list.d/yarn.list \
 && apt-get update && apt-get install -y --no-install-recommends libicu-dev \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install pdo_mysql intl
