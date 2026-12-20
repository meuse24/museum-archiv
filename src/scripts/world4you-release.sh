#!/bin/sh
# Serverseitiger Teil von deploy-world4you.ps1. Wird mit jedem Release uebertragen.
#
#   <root>/.deploy/<id>/neu   uebertragenes Release
#   <root>/.deploy/<id>/alt   beim Umschalten ersetzte Vorversion
#   <root>/.deploy/release.sh dieses Skript
#
# Alles liegt unter <root>, damit mv nur umbenennt und nichts kopiert.
set -eu

aktion=${1:?Aktion fehlt}
root=${2:?Zielverzeichnis fehlt}
id=${3:?Release-ID fehlt}
case "$id" in *[!0-9a-f-]*|-*) echo 'Ungueltige Release-ID.' >&2; exit 1;; esac

basis="$root/.deploy"
stufe="$basis/$id"
neu="$stufe/neu"
alt="$stufe/alt"
# index.html zuletzt: Erst dann verweist die Seite auf die neuen Assets.
teile='assets api database dino favicon.png logo.png .htaccess index.html'

fehler() { echo "$1" >&2; exit 1; }

verlinkung_loesen() { rm -f "$neu/config" "$neu/uploads"; }

# Wiederholbar: wertet nur aus, wo jede Datei gerade liegt.
zurueckschalten() {
    for teil in $teile; do
        if [ ! -e "$neu/$teil" ] && [ -e "$root/$teil" ]; then mv "$root/$teil" "$neu/$teil"; fi
        if [ -e "$alt/$teil" ]; then mv "$alt/$teil" "$root/$teil"; fi
    done
}

case "$aktion" in
vorbereiten)
    modus=${4:?Modus fehlt}
    [ -d "$root" ] || fehler "Zielverzeichnis fehlt: $root"
    mkdir -p "$basis"
    printf '%s\n' '<IfModule mod_authz_core.c>' '  Require all denied' '</IfModule>' \
        '<IfModule !mod_authz_core.c>' '  Order allow,deny' '  Deny from all' '</IfModule>' > "$basis/.htaccess"
    if [ "$modus" = erstinstallation ]; then
        if [ -e "$root/index.html" ] || [ -e "$root/api" ]; then
            fehler 'Hier ist bereits eine Anwendung installiert. Ohne -InitialInstall aufrufen.'
        fi
    elif [ ! -f "$root/index.html" ] || [ ! -d "$root/api" ] || [ ! -d "$root/config" ]; then
        fehler 'Keine vorhandene Installation gefunden. Fuer die Erstinstallation -InitialInstall verwenden.'
    fi
    mkdir "$stufe" "$neu" "$alt"
    ;;
grundkonfiguration)
    # Nur Fehlendes anlegen. Vorhandene Zugangsdaten und Profile bleiben.
    mkdir -p "$root/config" "$root/uploads"
    for quelle in "$stufe"/vorgaben/config/*.php; do
        ziel="$root/config/${quelle##*/}"
        [ -e "$ziel" ] || cp "$quelle" "$ziel"
    done
    [ -e "$root/uploads/.htaccess" ] || cp "$stufe/vorgaben/uploads/.htaccess" "$root/uploads/.htaccess"
    ;;
pruefen)
    php=${4:?PHP fehlt}
    umgebung=${5:?Umgebung fehlt}
    # Das neue Release prueft sich gegen die echte Konfiguration, bevor es live geht.
    trap verlinkung_loesen EXIT
    ln -s "$root/config" "$neu/config"
    ln -s "$root/uploads" "$neu/uploads"
    cd "$neu"
    "$php" api/bin/deployment-check.php --umgebung="$umgebung" --paket="$stufe/release.sha256"
    "$php" api/bin/migrate-email-auth.php --status
    ;;
aktivieren)
    for teil in $teile; do
        [ -e "$neu/$teil" ] || fehler "Release unvollstaendig: $teil fehlt."
    done
    # Offene Browserfenster laden Seiten verzoegert nach. Ihre Assets bleiben
    # sieben Tage erhalten und verschwinden danach mit dem naechsten Release.
    if [ -d "$root/assets" ]; then
        find "$root/assets" -type f -mtime -7 | while IFS= read -r datei; do
            ziel="$neu/assets/${datei#"$root/assets/"}"
            if [ ! -e "$ziel" ]; then mkdir -p "${ziel%/*}"; cp -p "$datei" "$ziel"; fi
        done
    fi
    # Ein Verbindungsabbruch darf das Umschalten nicht halb stehen lassen.
    trap '' HUP INT TERM PIPE
    trap 'zurueckschalten' EXIT
    for teil in $teile; do
        if [ -e "$root/$teil" ]; then mv "$root/$teil" "$alt/$teil"; fi
        mv "$neu/$teil" "$root/$teil"
    done
    trap - EXIT
    ;;
zurueck)
    [ -d "$alt" ] && [ -d "$neu" ] || fehler "Release nicht gefunden: $id"
    trap '' HUP INT TERM PIPE
    zurueckschalten
    ;;
verwerfen)
    # alt/ ist nur gefuellt, solange dieses Release live ist.
    if [ -d "$alt" ] && [ -n "$(ls -A "$alt")" ]; then fehler 'Release ist aktiv und wird nicht geloescht.'; fi
    rm -rf -- "$stufe"
    ;;
abschliessen)
    # Nur die unmittelbare Vorversion fuer -Rollback behalten.
    for ordner in "$basis"/*/; do
        ordner=${ordner%/}
        [ "$ordner" = "$stufe" ] || rm -rf -- "$ordner"
    done
    ;;
*) fehler "Unbekannte Aktion: $aktion" ;;
esac
