#!/bin/sh
# Remove only this app's administrative page, never WD clamAV's files.
set -eu
. "$1/helpers.sh" "$0" "$1"
test "$APP_NAME" = clamav-ex4100 || exit 1
test "$APP_MANAGE_PATH" = /var/www/apps/clamav-ex4100 || exit 1
rm -rf "$APP_MANAGE_PATH"
log 'ClamAV EX4100 management links removed; persistent data untouched.'
