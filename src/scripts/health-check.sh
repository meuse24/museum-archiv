#!/usr/bin/env bash
set -euo pipefail

base="${1:-https://meuse24.info/archiv}"
base="${base%/}"

tmpfile="$(mktemp)"
trap 'rm -f "$tmpfile"' EXIT

fail=0

check_html() {
  local url="$1"
  local label="$2"
  local status
  status="$(curl -k -s -o "$tmpfile" -w "%{http_code}" "$url")"
  if [[ "$status" != "200" ]]; then
    echo "FAIL: $label ($status) - $url"
    fail=1
    return
  fi
  if ! grep -q 'id="root"' "$tmpfile"; then
    echo "WARN: $label HTML ohne App-Root - $url"
  else
    echo "OK: $label"
  fi
}

check_json() {
  local url="$1"
  local label="$2"
  local status content_type
  read -r status content_type < <(curl -k -s -o "$tmpfile" -w "%{http_code} %{content_type}" "$url")
  if [[ "$status" != "200" ]]; then
    echo "FAIL: $label ($status) - $url"
    fail=1
    return
  fi
  if [[ "$content_type" != *application/json* ]]; then
    echo "FAIL: $label (Content-Type: $content_type) - $url"
    fail=1
    return
  fi
  if ! grep -q '"id"' "$tmpfile"; then
    echo "WARN: $label JSON ohne id-Feld - $url"
  else
    echo "OK: $label"
  fi
}

echo "Health-Check: $base"
check_html "$base/" "App-Start"
check_json "$base/api/v1/exponate/200" "API Exponat 200"

if [[ "$fail" -ne 0 ]]; then
  exit 1
fi
