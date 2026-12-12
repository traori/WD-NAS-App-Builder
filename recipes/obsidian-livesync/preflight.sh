#!/bin/sh
# Read-only EX4100 ARMv7/CouchDB preflight. Does not install or start anything.
set -u

echo '=== Obsidian LiveSync / CouchDB EX4100 preflight ==='
echo "Machine: $(uname -m 2>/dev/null || echo unknown)"
echo "Kernel: $(uname -r 2>/dev/null || echo unknown)"
echo "User: $(id -un 2>/dev/null || echo unknown)"
echo "OS: $(sed -n 's/^PRETTY_NAME=//p' /etc/os-release 2>/dev/null | tr -d '"' | head -n 1)"
printf 'Page size (bytes): '
if command -v getconf >/dev/null 2>&1; then
    getconf PAGESIZE 2>/dev/null || echo unavailable
else
    echo unavailable
fi
printf 'Docker: '
if command -v docker >/dev/null 2>&1; then
    docker version --format '{{.Server.Version}}' 2>/dev/null || echo installed-but-daemon-unavailable
else
    echo unavailable
fi
printf 'Docker Compose: '
if command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then
    docker compose version
else
    echo unavailable
fi
printf 'Port 5984 listener: '
if grep -h -i -E ':[[:space:]]*' /dev/null >/dev/null 2>&1; then :; fi
if awk 'NR > 1 { split($2,a,":"); if (toupper(a[length(a)])=="1760" && $4=="0A") found=1 } END { exit !found }' /proc/net/tcp /proc/net/tcp6 2>/dev/null; then
    echo occupied
else
    echo apparently-free
fi
echo '=== Advisory ==='
case "$(uname -m 2>/dev/null)" in
    armv7*|armv6*) echo '32-bit ARM: official CouchDB Docker image does not provide ARMv7. No installation attempted.' ;;
    *) echo 'Different architecture; verify compatibility separately. No installation attempted.' ;;
esac
echo '32 KiB page alignment and executable compatibility MUST be tested before packaging.'
