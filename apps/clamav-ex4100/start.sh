#!/bin/sh
# Deliberately no automatic ClamAV scans on the prototype.
set -eu
. "$1/helpers.sh" "$0" "$1"
log 'ClamAV EX4100 prototype: GUI-only start. No scanner process started.'
