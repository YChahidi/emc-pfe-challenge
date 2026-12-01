FROM mcr.microsoft.com/devcontainers/php:1-8.3-bookworm
# Dépôt Yarn de l'image : clé GPG expirée qui casse apt update
RUN rm -f /etc/apt/sources.list.d/yarn.list \
 && docker-php-ext-install pdo_mysql
