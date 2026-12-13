#!/bin/sh
# Isolated ClamAV 1.5.5 maintenance utility for WD EX4100.
# No automatic execution; gated until NAS binary compatibility has been proven.
set -eu
action="${1:-}"
app="$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)"
apps="$(dirname "$app")"
data="$apps/_clamav-ex4100"
db="$data/db"
config="$data/config/freshclam.conf"
bin="$app/binaries/bin/freshclam"
loader="$app/binaries/runtime/ld-linux-armhf.so.3"
runtime_lib="$app/binaries/runtime/lib"
app_lib="$app/binaries/lib"
case "$action" in
  config)
    mkdir -p "$db" "$data/config" "$data/logs"
    chmod 700 "$data/config" "$data/logs"
    if [ ! -e "$config" ]; then
      {
        printf 'DatabaseDirectory %s\n' "$db"
        printf 'DatabaseOwner root\n'
        printf 'DatabaseMirror database.clamav.net\n'
        printf 'DNSDatabaseInfo current.cvd.clamav.net\n'
        printf 'ScriptedUpdates yes\n'
        printf 'Checks 2\n'
        printf 'LogVerbose no\n'
      } > "$config"
      chmod 600 "$config"
    fi
    echo "$config"
    ;;
  update)
    if [ "${CLAMAV_EX4100_ENABLE_UPDATES:-0}" != 1 ]; then
      echo 'Refusing signature update: EX4100 runtime has not been validated. Set CLAMAV_EX4100_ENABLE_UPDATES=1 after testing.' >&2
      exit 1
    fi
    [ -x "$bin" ] && [ -x "$loader" ] || {
      echo "Missing isolated ARMv7 freshclam binary or loader" >&2
      exit 1
    }
    "$0" config >/dev/null
    # Runs only with the bundled loader and libraries; never /usr/bin/freshclam or WD's database directory.
    exec "$loader" --library-path "$runtime_lib:$app_lib" "$bin" \
      --config-file="$config" --stdout
    ;;
  *)
    echo 'Usage: clamav-ex4100_ctl.sh config|update' >&2
    exit 2
    ;;
esac
