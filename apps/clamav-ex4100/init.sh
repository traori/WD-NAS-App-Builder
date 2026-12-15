#!/bin/sh
# WD app initialisation and reboot hook. Independent configuration only.
set -eu
. "$1/helpers.sh" "$0" "$1"
test "$APP_NAME" = clamav-ex4100 || exit 1
mkdir -p "$APP_MANAGE_PATH" "$APP_WEB_PATH"
ln -sf "$APP_PATH"/web/* "$APP_WEB_PATH"/
ln -sf "$APP_PATH"/web/* "$APP_MANAGE_PATH"/
ln -sf "$APP_PATH"/manage/* "$APP_MANAGE_PATH"/
mkdir -p "$APP_PERSISTENT_DATA_PATH/db" "$APP_PERSISTENT_DATA_PATH/config" "$APP_PERSISTENT_DATA_PATH/logs"
chmod 700 "$APP_PERSISTENT_DATA_PATH" "$APP_PERSISTENT_DATA_PATH/config" "$APP_PERSISTENT_DATA_PATH/logs"
chmod 755 "$APP_PERSISTENT_DATA_PATH/db"
sh "$APP_PATH/clamav-ex4100_ctl.sh" config >/dev/null
log 'ClamAV EX4100 initialized. Automatic scan/update service not enabled (hardware test pending).'
