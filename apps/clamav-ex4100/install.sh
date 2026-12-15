#!/bin/sh
# WD installer: copy this isolated app only; no changes to WD's clamAV.
set -eu
. "$1/helpers.sh" "$0" "$1" "$2"
log "Installing independent $APP_NAME into $APP_PATH"
test -n "$APP_NAME" && test "$APP_NAME" = clamav-ex4100 || exit 1
cp -R "$APP_UPLOAD_PATH" "$APPS_PATH/"
