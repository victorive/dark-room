#!/bin/sh
set -eu

# Runs inside the dev image. Sources are baked into the image, so the formatters write
# into a disposable checkout; only the files they changed are streamed back as a tar
# on stdout. Human output goes to stderr to keep the tar stream intact.

marker="$(mktemp)"
list="$(mktemp)"
trap 'rm -f "$marker" "$list"' EXIT

# A one-second gap makes "newer than the marker" reliable even on coarse timestamps.
touch "$marker"
sleep 1

status=0

echo "Fixing PHP with Pint..." >&2
vendor/bin/pint >&2 || status=1

echo "Fixing JS, TS and CSS with Vite Plus..." >&2
npx vp check --fix >&2 || status=1

find . -type f -newer "$marker" \
    ! -path './vendor/*' \
    ! -path './node_modules/*' \
    ! -path './.git/*' \
    ! -path './storage/*' \
    ! -path './bootstrap/cache/*' \
    ! -path './public/build/*' \
    ! -name '.phpunit.result.cache' \
    -print > "$list"

if [ -s "$list" ]; then
    echo "Returning $(wc -l < "$list") changed file(s)." >&2
else
    echo "Nothing to fix." >&2
fi

tar -cf - -T "$list"

exit "$status"
