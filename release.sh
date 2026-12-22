#!/bin/sh
# Lager filene i releases/ som WordPress henter oppdateringer fra.
set -eu
cd "$(dirname "$0")"
version=$(sed -n 's/^ \* Version: *//p' plugins/t-rent-fordeler/t-rent-fordeler.php)
mkdir -p releases
rm -f releases/t-rent-fordeler.zip
(cd plugins && zip -qrX ../releases/t-rent-fordeler.zip t-rent-fordeler)
printf '{ "version": "%s" }\n' "$version" > releases/t-rent-fordeler.json
echo "$version"
