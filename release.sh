#!/bin/sh
# Lager filene i releases/ som installatøren henter fra main.
set -eu
cd "$(dirname "$0")"
rm -rf releases
mkdir -p releases
liste=""
for dir in plugins/t-rent-*; do
	slug=${dir#plugins/}
	for f in "$dir"/*.php; do php -l "$f" >/dev/null; done
	version=$(sed -n 's/^ \* Version: *//p' "$dir/$slug.php")
	(cd plugins && zip -qrX "../releases/$slug.zip" "$slug")
	liste="$liste${liste:+, }\"$slug\": \"$version\""
done
printf '{ %s }\n' "$liste" > releases/manifest.json
cat releases/manifest.json
