#!/bin/sh
# Serverseitiger Teil von deploy-world4you.ps1. Wird mit jedem Release uebertragen.
#
#   <root>/.deploy/<id>/neu         uebertragenes Release
#   <root>/.deploy/<id>/alt         beim Umschalten ersetzte Vorversion
#   <root>/.deploy/<id>/aktiviert   Umschalten hat begonnen; Inhalt: vorher aktive ID
#   <root>/.deploy/release-<id>.sh  dieses Skript
#   <root>/.deploy/aktuell          ID des zuletzt aktivierten Releases
#   <root>/.deploy/sperre           ID des laufenden Vorgangs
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
marke="$stufe/aktiviert"
skript="$basis/release-$id.sh"
aktuell="$basis/aktuell"
sperre="$basis/sperre"
# index.html zuletzt: Erst dann verweist die Seite auf die neuen Assets.
teile='assets api database dino favicon.png logo.png .htaccess index.html'

fehler() { echo "$1" >&2; exit 1; }
inhalt() { cat "$1" 2>/dev/null || true; }
leer() { [ ! -d "$1" ] || [ -z "$(ls -A "$1")" ]; }

# noclobber legt die Datei exklusiv an, zwei Vorgaenge koennen sie nie beide bekommen.
sperre_holen() {
    if (set -C; echo "$id" > "$sperre") 2>/dev/null; then return 0; fi
    [ -e "$sperre" ] || fehler "Sperre kann nicht angelegt werden: $sperre"
    inhaber=$(inhalt "$sperre")
    [ "$inhaber" = "$id" ] || fehler "Ein anderes Deployment laeuft: ${inhaber:-unbekannt}. Nur wenn es sicher beendet ist: -Unlock ${inhaber:-$id}"
}

# Prueft das Release in $1 gegen die echte Konfiguration, ohne es live zu schalten.
release_pruefen() {
    ordner=$1
    shift
    trap 'rm -f "$ordner/config" "$ordner/uploads"' EXIT
    ln -s "$root/config" "$ordner/config"
    ln -s "$root/uploads" "$ordner/uploads"
    cd "$ordner"
    "$php" api/bin/deployment-check.php --umgebung="$umgebung" "$@"
    "$php" api/bin/migrate-email-auth.php --status
}

# Wiederholbar: wertet nur aus, wo jede Datei gerade liegt. Ohne Marke wurde nie
# umgeschaltet. Ein nur halb hochgeladenes Release saehe sonst wie ein aktives aus.
zurueckschalten() {
    [ -e "$marke" ] || return 0
    for teil in $teile; do
        if [ ! -e "$neu/$teil" ] && [ -e "$root/$teil" ]; then mv "$root/$teil" "$neu/$teil"; fi
        if [ -e "$alt/$teil" ]; then mv "$alt/$teil" "$root/$teil"; fi
    done
    if [ -s "$marke" ]; then cp "$marke" "$aktuell"; else rm -f "$aktuell"; fi
    rm -f "$marke"
}

case "$aktion" in
vorbereiten|rollback-vorbereiten|freigeben) ;;
*) [ "$(inhalt "$sperre")" = "$id" ] || fehler 'Dieser Vorgang haelt die Deployment-Sperre nicht mehr.' ;;
esac

case "$aktion" in
vorbereiten)
    modus=${4:?Modus fehlt}
    [ -d "$root" ] || fehler "Zielverzeichnis fehlt: $root"
    mkdir -p "$basis"
    trap 'rm -f "$skript"' EXIT
    printf '%s\n' '<IfModule mod_authz_core.c>' '  Require all denied' '</IfModule>' \
        '<IfModule !mod_authz_core.c>' '  Order allow,deny' '  Deny from all' '</IfModule>' > "$basis/.htaccess"
    sperre_holen
    trap 'rm -rf -- "$stufe" "$skript"; rm -f "$sperre"' EXIT
    if [ "$modus" = erstinstallation ]; then
        if [ -e "$root/index.html" ] || [ -e "$root/api" ]; then
            fehler 'Hier ist bereits eine Anwendung installiert. Ohne -InitialInstall aufrufen.'
        fi
    elif [ ! -f "$root/index.html" ] || [ ! -d "$root/api" ] || [ ! -d "$root/config" ]; then
        fehler 'Keine vorhandene Installation gefunden. Fuer die Erstinstallation -InitialInstall verwenden.'
    fi
    mkdir "$stufe" "$neu" "$alt"
    trap - EXIT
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
    release_pruefen "$neu" --paket="$stufe/release.sha256"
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
    inhalt "$aktuell" > "$marke"
    trap 'zurueckschalten' EXIT
    echo "$id" > "$aktuell"
    for teil in $teile; do
        if [ -e "$root/$teil" ]; then mv "$root/$teil" "$alt/$teil"; fi
        mv "$neu/$teil" "$root/$teil"
    done
    trap - EXIT
    ;;
rollback-vorbereiten)
    # Nach einer Erstinstallation gibt es nichts, wohin man zurueck koennte.
    # Zweiter Fall: Umschalten brach ab, bevor index.html an der Reihe war.
    [ -e "$marke" ] && [ "$(inhalt "$aktuell")" = "$id" ] || fehler "Nicht das zuletzt aktivierte Release: $id"
    [ -f "$alt/index.html" ] || { [ -f "$neu/index.html" ] && [ -f "$root/index.html" ]; } \
        || fehler 'Keine Vorversion vorhanden. Die Anwendung bleibt unveraendert.'
    sperre_holen
    ;;
vorversion-pruefen)
    php=${4:?PHP fehlt}
    umgebung=${5:?Umgebung fehlt}
    if [ -f "$alt/index.html" ] && [ -f "$alt/api/bin/deployment-check.php" ]; then
        release_pruefen "$alt"
    else
        echo 'Hinweis: Die Vorversion enthaelt keine Vorabpruefung.'
    fi
    ;;
zurueck)
    trap '' HUP INT TERM PIPE
    zurueckschalten
    ;;
verwerfen)
    # alt/ ist nur gefuellt, solange dieses Release live ist.
    leer "$alt" || fehler 'Release ist aktiv und wird nicht geloescht.'
    rm -rf -- "$stufe" "$skript"
    rm -f "$sperre"
    ;;
abschliessen)
    # Nur die unmittelbare Vorversion fuer -Rollback behalten.
    for eintrag in "$basis"/*/ "$basis"/release*.sh; do
        eintrag=${eintrag%/}
        [ "$eintrag" = "$stufe" ] || [ "$eintrag" = "$skript" ] || rm -rf -- "$eintrag"
    done
    rm -f "$sperre"
    ;;
freigeben)
    # Nach einem Verbindungsabbruch: halbes Umschalten zuruecknehmen, sonst nichts an der Anwendung aendern.
    inhaber=$(inhalt "$sperre")
    [ -z "$inhaber" ] || [ "$inhaber" = "$id" ] || fehler "Die Sperre gehoert zu $inhaber, nicht zu $id."
    trap '' HUP INT TERM PIPE
    if [ -e "$neu/index.html" ]; then zurueckschalten; fi
    if leer "$alt"; then rm -rf -- "$stufe" "$skript"; fi
    rm -f "$sperre"
    ;;
*) fehler "Unbekannte Aktion: $aktion" ;;
esac
