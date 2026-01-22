#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/../.." && pwd)"
dest="$root/dist"

mkdir -p "$dest"

# Sync backend + assets, keep local DB config intact.
rsync -a --delete --exclude 'db.local.php' "$root/src/config/" "$dest/config/"
rsync -a --delete "$root/src/api/" "$dest/api/"
rsync -a --delete "$root/src/lib/" "$dest/lib/"
rsync -a "$root/uploads/" "$dest/uploads/"

cp "$root/src/client/public/.htaccess" "$dest/.htaccess"
