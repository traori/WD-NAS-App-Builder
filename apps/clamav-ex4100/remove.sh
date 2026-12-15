#!/bin/sh
# Only the new app directory; never global /usr, /lib, /etc or WD clamAV paths.
set -eu
. "$1/helpers.sh" "$0" "$1"
test "$APP_NAME" = clamav-ex4100 || exit 1
test "$(basename "$APP_PATH")" = clamav-ex4100 || exit 1
test -n "$APPS_PATH" && test "$APP_PATH" != / || exit 1
rm -rf "$APP_PATH"
log 'Independent app removed. Persistent database/config kept for rollback.'
