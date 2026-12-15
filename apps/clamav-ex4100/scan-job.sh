#!/bin/sh
# One job at a time; no automatic deletion, quarantine, or external upload.
set -u
app="$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)"
data="$(dirname "$app")/_clamav-ex4100"
lock="$data/job.lock"
bin="$app/binaries"
loader="$bin/runtime/ld-linux-armhf.so.3"
libs="$bin/runtime/lib:$bin/lib"
certs="$bin/etc/certs"
umask 077
[ -d "$lock" ] || exit 1
child=''
cleanup(){ rm -f "$lock/cancel"; rmdir "$lock" 2>/dev/null || true; }
trap cleanup EXIT
trap 'if [ -n "$child" ]; then kill "$child" 2>/dev/null || true; wait "$child" 2>/dev/null || true; fi; exit 2' HUP INT TERM
status(){ printf '%s\n' "$*" > "$data/logs/status"; }
run(){
  "$@" >> "$logfile" 2>&1 &
  child=$!
  while kill -0 "$child" 2>/dev/null; do
    if [ -f "$lock/cancel" ]; then kill "$child" 2>/dev/null || true; wait "$child" 2>/dev/null; child=''; return 125; fi
    sleep 1
  done
  wait "$child"; rc=$?; child=''; return "$rc"
}
update(){
  logfile="$data/logs/last-update.log"
  : > "$logfile"
  status 'Virendatenbank wird aktualisiert'
  CLAMAV_EX4100_ENABLE_UPDATES=1 run sh "$app/clamav-ex4100_ctl.sh" update
}
action="$1"; shift
if [ "$action" = update ]; then
  update; rc=$?
  status "Signaturupdate beendet (Exit $rc)"
  exit "$rc"
fi
[ "$action" = scan ] || exit 2
before="$1"; exclude="$2"; types="$3"; shift 3
if [ "$before" = 1 ]; then update || { status 'Update fehlgeschlagen; Scan nicht gestartet'; exit 2; }; fi
[ ! -f "$lock/cancel" ] || exit 125
logfile="$data/logs/last-scan.log"
: > "$logfile"
available="$(awk '/^MemAvailable:/ {print $2}' /proc/meminfo)"
if [ "${available:-0}" -lt 900000 ]; then status 'Zu wenig freier RAM für den Scan'; exit 2; fi
# User paths are literal arguments. Exclusion is escaped as a literal regex.
if [ -n "$exclude" ]; then
  escaped="$(printf '%s' "$exclude" | sed 's/[][\\.^$*+?(){}|]/\\&/g')"
  set -- "--exclude-dir=^$escaped(/|$)" "--exclude=^$escaped$" "$@"
fi
if [ -n "$types" ]; then
  regex="$(printf '%s' "$types" | tr -d ' ' | sed 's/\./\\./g;s/,/|/g')"
  set -- "--include=\.($regex)$" "$@"
fi
status 'Prüfung läuft – Signaturen werden geladen'
export CVD_CERTS_DIR="$certs"
run "$loader" --library-path "$libs" "$bin/bin/clamscan" --cvdcertsdir="$certs" --database="$data/db" --recursive --follow-dir-symlinks=0 --follow-file-symlinks=0 --exclude-dir='/(Nas_Prog|\.systemfile)(/|$)' --max-filesize=100M --max-scansize=200M "$@"
rc=$?
case "$rc" in 0) status 'Prüfung abgeschlossen – keine Funde';; 1) status 'Prüfung abgeschlossen – Funde vorhanden (siehe Bericht)';; 125) status 'Prüfung abgebrochen';; *) status "Prüfung fehlgeschlagen (Exit $rc)";; esac
exit "$rc"
