#!/usr/bin/env bash
# Safety gate: do NOT package an upstream source tarball as a working antivirus.
set -euo pipefail
echo 'ClamAV EX4100: build blocked. No 32 KiB-compatible ARMv7 ClamAV 1.5.5 binaries have been supplied and runtime-tested.' >&2
echo 'Read apps/clamav-ex4100/README.md and complete compatibility gates before enabling a WD .bin build.' >&2
exit 1
