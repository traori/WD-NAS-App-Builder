#!/bin/sh
# No process owned by prototype. Never kill WD's clamscan or freshclam by name.
set -eu
. "$1/helpers.sh" "$0" "$1"
log 'ClamAV EX4100 prototype: no background process to stop.'
