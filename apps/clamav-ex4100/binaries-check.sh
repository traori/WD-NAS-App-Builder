#!/bin/sh
# Static architecture and runtime metadata validation (not an EX4100 hardware runtime test).
set -eu
prefix="${1:?Usage: binaries-check.sh <staged-install-prefix>}"
test -d "$prefix"
found=0
for tool in clamscan freshclam sigtool; do
    if [ ! -f "$prefix/bin/$tool" ]; then
        echo "MISSING: $prefix/bin/$tool" >&2
        exit 1
    fi
    if command -v readelf >/dev/null 2>&1; then
        readelf -h "$prefix/bin/$tool" | grep -q 'Machine:.*ARM' || {
            echo "NOT ARM: $tool" >&2
            exit 1
        }
    fi
    found=$((found + 1))
done
echo "$found required ARM programs present. Static audit only; EX4100 runtime untested."
