# ATTENTION : image de développement, à ne jamais mettre en ligne.
# Elle tourne en mode debug et en root, avec les valeurs de développement de .env et de .env.dev,
# et le mot de passe de la base est public.
# L'image de production vient à un niveau suivant.
#
# La même image sert au site (app) et à l'envoi des emails (worker) : voir compose.yaml.
FROM dunglas/frankenphp:1.14.3-php8.5.14-trixie

# intl : dates en français. pdo_pgsql : pilote PostgreSQL. pcov : mesure de la couverture des tests.
# pcntl : sans elle, le worker ne reçoit pas le signal d'arrêt, et Docker le tue au bout de 10 secondes.
RUN install-php-extensions @composer intl zip pdo_pgsql pcntl pcov

# En-têtes du noyau, venus de l'image de base : Debian en a corrigé les failles après sa construction. À retirer quand une
# base plus récente les contient.
RUN apt-get update \
    && apt-get install --yes --no-install-recommends --only-upgrade linux-libc-dev \
    && rm -rf /var/lib/apt/lists/*

# HTTP simple sur le port 80, pour n'importe quel nom de domaine : l'image est jointe directement, sans proxy.
ENV SERVER_NAME=:80

WORKDIR /app

COPY . /app

RUN composer install --no-interaction --prefer-dist
