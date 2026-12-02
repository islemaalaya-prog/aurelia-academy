#!/bin/sh
set -e

# Render fournit le port d'écoute dans PORT (10000 par défaut).
PORT="${PORT:-10000}"
sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Initialisation de la base : on réessaie quelques fois, le temps que la base Render soit prête.
attempts=0
until php /var/www/html/database/init.php; do
  attempts=$((attempts + 1))
  if [ "$attempts" -ge 10 ]; then
    echo "[entrypoint] impossible d'initialiser la base de données (vérifiez DATABASE_URL)"
    exit 1
  fi
  echo "[entrypoint] base indisponible, nouvel essai dans 3 s ($attempts/10)"
  sleep 3
done

echo "[entrypoint] démarrage d'Apache sur le port ${PORT}"
exec apache2-foreground
