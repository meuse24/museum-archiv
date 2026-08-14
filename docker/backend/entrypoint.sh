#!/bin/sh
set -e

# Apache nimmt Uploads als www-data entgegen, CLI-Laeufe im Container
# (Integrationstests, Reparaturjob, Nachtlauf) laufen dagegen ueblicherweise
# als root. Beim Provider teilen sich beide Kontexte eine Gruppe, im Container
# nicht: Jedes Beilagenverzeichnis, das ein root-Lauf anlegt, gehoert
# root:root und ist fuer den naechsten Upload gesperrt - der endet dann in
# local_storage_permissions_failed und damit im 500er.
#
# Deshalb wird der Uploadbaum bei jedem Start wieder auf den Webbenutzer
# gezogen. Das ist bewusst folgenlos, wenn es scheitert: Auf manchen Mounts
# sind Besitzer und Rechte fix vorgegeben, dort ist ohnehin jeder schreibbar.
UPLOADS=/var/www/html/uploads
if [ -d "$UPLOADS" ]; then
    chown -R www-data:www-data "$UPLOADS" 2>/dev/null || true
    find "$UPLOADS" -exec chmod g+w {} + 2>/dev/null || true
fi

exec docker-php-entrypoint "$@"
