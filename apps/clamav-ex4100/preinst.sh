#!/bin/sh
# Persistent data is stored outside this app; reinstall does not overwrite it.
set -eu
. "$1/helpers.sh" "$0" "$1"
log 'ClamAV EX4100 preinstall: persistent database/config preserved.'
