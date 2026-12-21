#!/bin/sh
# Serverseitiger Teil von deploy-world4you.ps1. Wird mit jedem Release uebertragen.
#
#   <root>/.deploy/<id>/neu         uebertragenes Release
#   <root>/.deploy/<id>/alt         beim Umschalten ersetzte Vorversion
#   <root>/.deploy/<id>/aktiviert   Umschalten hat begonnen; Inhalt: vorher aktive ID
#   <root>/.deploy/release-<vorgang>.sh  dieses Skript, je Aufruf eine eigene Kopie
#   <root>/.deploy/aktuell          ID des zuletzt aktivierten Releases
#   <root>/.deploy/sperre           "<id> <vorgang>" des laufenden Aufrufs
#
# Alles liegt unter <root>, damit mv nur umbenennt und nichts kopiert.
set -eu

aktion=${1:?Aktion fehlt}
root=${2:?Zielverzeichnis fehlt}
id=${3:?Release-ID fehlt}
vorgang=${4:?Vorgangs-ID fehlt}
case "$id" in *[!0-9a-f-]*|-*) echo 'Ungueltige Release-ID.' >&2; exit 1;; esac
case "$vorgang" in *[!0-9a-f]*) echo 'Ungueltige Vorgangs-ID.' >&2; exit 1;; esac

basis="$root/.deploy"
stufe="$basis/$id"
neu="$stufe/neu"
alt="$stufe/alt"
marke="$stufe/aktiviert"
skript="$basis/release-$vorgang.sh"
aktuell="$basis/aktuell"
sperre="$basis/sperre"
# index.html zuletzt: Erst dann verweist die Seite auf die neuen Assets.
teile='assets api database dino favicon.png logo.png .htaccess index.html'

fehler() { echo "$1" >&2; exit 1; }
inhalt() { cat "$1" 2>/dev/null || true; }
leer() { [ ! -d "$1" ] || [ -z "$(ls -A "$1")" ]; }

# Nach einem harten Abbruch liegt noch etwas in neu/, egal in welche Richtung gerade verschoben wurde.
umschalten_unvollstaendig() {
    [ -e "$marke" ] || return 1
    for teil in $teile; do
        if [ -e "$neu/$teil" ]; then return 0; fi
    done
    return 1
}

# Die Sperre gehoert einem Aufruf, nicht einem Release: Zwei Rollbacks desselben
# Releases haben dieselbe ID. noclobber legt die Datei exklusiv an.
sperre_holen() {
    if (set -C; echo "$id $vorgang" > "$sperre") 2>/dev/null; then return 0; fi
    [ -e "$sperre" ] || fehler "Sperre kann nicht angelegt werden: $sperre"
    inhaber=$(inhalt "$sperre")
    inhaber=${inhaber%% *}
    fehler "Ein anderes Deployment laeuft: ${inhaber:-unbekannt}. Nur wenn es sicher beendet ist: -Unlock ${inhaber:-$id}"
}

# Prueft das Release in $1 gegen die echte Konfiguration, ohne es live zu schalten.
release_pruefen() {
    ordner=$1
    shift
    trap 'rm -f "$ordner/config" "$ordner/uploads"' EXIT
    ln -s "$root/config" "$ordner/config"
    ln -s "$root/uploads" "$ordner/uploads"
    cd "$ordner"
    if [ "$aktion" = pruefen ] && [ "$speicher" = leer ]; then
        [ -f "$stufe/erstinstallation" ] || fehler 'Kein Neuaufbau bei einer Aktualisierung.'
        "$php" api/bin/neuaufbau.php --umgebung="$umgebung" --paket="$stufe/release.sha256"
    fi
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
*) [ "$(inhalt "$sperre")" = "$id $vorgang" ] || fehler 'Dieser Vorgang haelt die Deployment-Sperre nicht mehr.' ;;
esac

case "$aktion" in
vorbereiten)
    modus=${5:?Modus fehlt}
    [ -d "$root" ] || fehler "Zielverzeichnis fehlt: $root"
    mkdir -p "$basis"
    trap 'rm -f "$skript"' EXIT
    printf '%s\n' '<IfModule mod_authz_core.c>' '  Require all denied' '</IfModule>' \
        '<IfModule !mod_authz_core.c>' '  Order allow,deny' '  Deny from all' '</IfModule>' > "$basis/.htaccess"
    sperre_holen
    trap 'rm -f "$skript" "$sperre"' EXIT
    [ ! -e "$stufe" ] || fehler "Release-ID ist bereits vergeben: $id"
    trap 'rm -rf -- "$stufe"; rm -f "$skript" "$sperre"' EXIT
    if [ "$modus" = erstinstallation ]; then
        if [ -e "$root/index.html" ] || [ -e "$root/api" ]; then
            fehler 'Hier ist bereits eine Anwendung installiert. Ohne -InitialInstall aufrufen.'
        fi
    elif [ ! -f "$root/index.html" ] || [ ! -d "$root/api" ] || [ ! -d "$root/config" ]; then
        fehler 'Keine vorhandene Installation gefunden. Fuer die Erstinstallation -InitialInstall verwenden.'
    fi
    mkdir "$stufe" "$neu" "$alt"
    if [ "$modus" = erstinstallation ]; then touch "$stufe/erstinstallation"; fi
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
    php=${5:?PHP fehlt}
    umgebung=${6:?Umgebung fehlt}
    # Nur hier: Ein Ausfall von WebDAV soll weder Umschalten noch Rollback stoppen.
    speicher=${7:-erreichbar}
    release_pruefen "$neu" --paket="$stufe/release.sha256" --speicher="$speicher"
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
    trap 'rm -f "$skript"' EXIT
    sperre_holen
    trap 'rm -f "$skript" "$sperre"' EXIT
    [ -e "$marke" ] && [ "$(inhalt "$aktuell")" = "$id" ] || fehler "Nicht das zuletzt aktivierte Release: $id"
    if umschalten_unvollstaendig; then fehler "Das Umschalten wurde unterbrochen. Zuerst: -Unlock $id"; fi
    # Nach einer Erstinstallation gibt es nichts, wohin man zurueck koennte.
    [ -f "$alt/index.html" ] || fehler 'Keine Vorversion vorhanden. Die Anwendung bleibt unveraendert.'
    trap - EXIT
    ;;
vorversion-pruefen)
    php=${5:?PHP fehlt}
    umgebung=${6:?Umgebung fehlt}
    ddl="$alt/database/v2/01_ddl.sql"
    if [ -f "$alt/api/bin/deployment-check.php" ]; then
        release_pruefen "$alt"
    elif [ -f "$ddl" ]; then
        echo 'Die Vorversion hat keine eigene Pruefung. Das aktive Release prueft ihr Schema.'
        "$php" "$root/api/bin/deployment-check.php" --umgebung="$umgebung" --ddl="$ddl"
    else
        fehler 'Die Vorversion laesst sich nicht pruefen: weder Pruefskript noch DDL vorhanden.'
    fi
    ;;
zurueck)
    trap '' HUP INT TERM PIPE
    zurueckschalten
    ;;
verwerfen)
    # alt/ ist nur gefuellt, solange dieses Release live ist.
    leer "$alt" || fehler 'Release ist aktiv und wird nicht geloescht.'
    rm -rf -- "$stufe"
    rm -f "$skript" "$sperre"
    ;;
abschliessen)
    # Nur die unmittelbare Vorversion fuer -Rollback behalten.
    for eintrag in "$basis"/*/ "$basis"/release*.sh; do
        eintrag=${eintrag%/}
        [ "$eintrag" = "$stufe" ] || rm -rf -- "$eintrag"
    done
    rm -f "$sperre"
    ;;
freigeben)
    # Nach einem Abbruch: Ein halbes Umschalten endet immer bei der Vorversion, auch
    # ein halber Rollback. Ein vollstaendig aktiviertes Release bleibt aktiv.
    if [ -e "$sperre" ]; then
        inhaber=$(inhalt "$sperre")
        inhaber=${inhaber%% *}
        if [ -n "$inhaber" ] && [ "$inhaber" != "$id" ]; then
            rm -f "$skript"
            fehler "Die Sperre gehoert zu $inhaber, nicht zu $id."
        fi
        # Uebernehmen: Ein totgeglaubter Aufruf scheitert ab jetzt an der Sperre.
        echo "$id $vorgang" > "$sperre"
    else
        sperre_holen
    fi
    trap '' HUP INT TERM PIPE
    if umschalten_unvollstaendig; then
        zurueckschalten
        echo 'Unterbrochenes Umschalten abgeschlossen, die Vorversion ist aktiv.'
    fi
    if leer "$alt"; then rm -rf -- "$stufe"; fi
    rm -f "$skript" "$sperre"
    ;;
*) fehler "Unbekannte Aktion: $aktion" ;;
esac
