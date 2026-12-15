#!/bin/sh
set -eu
. "$1/helpers.sh" "$0" "$1"
lock="$APP_PERSISTENT_DATA_PATH/job.lock"
if [ -d "$lock" ]; then
  touch "$lock/cancel"
  n=0
  while [ -d "$lock" ] && [ "$n" -lt 30 ]; do sleep 1; n=$((n+1)); done
  [ ! -d "$lock" ] || { log 'Job still running; stop refused'; exit 1; }
fi
log 'ClamAV EX4100 stopped'
