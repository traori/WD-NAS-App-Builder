#!/bin/bash
# WD My Cloud OS5 package following Paul Norman's build_helpers.sh conventions.
# Produces a SELF-CONTAINED, GUI-ONLY, UNTESTED evaluation .bin.
# No background scanning, no signature downloads, no automatic quarantine.
set -Eeo pipefail

. ../build_helpers.sh

if [ "${EX4100_CLAMAV_PACKAGE_EXPERIMENTAL:-}" != "yes" ]; then
    abort "Refusing to package an untested ClamAV EX4100 release. Set EX4100_CLAMAV_PACKAGE_EXPERIMENTAL=yes for a clearly labelled, GUI-only TEST package."
fi

STATIC_PATH="${REPO_PATH}/packages/static/clamav-ex4100/${APP_UPSTREAM_VERSION}/armhf"
for file in bin/clamscan bin/freshclam bin/sigtool runtime/ld-linux-armhf.so.3 etc/certs/clamav.crt; do
    [ -s "${STATIC_PATH}/${file}" ] || abort "Required ARMv7 binary missing: ${file}"
done

mkdir -p binaries
# The original WD app must remain untouched. Include a private armhf loader,
# all dependency libraries, and modern ClamAV tools in the new app directory.
cp -a "${STATIC_PATH}/bin" "${STATIC_PATH}/lib" "${STATIC_PATH}/runtime" "${STATIC_PATH}/etc" binaries/
cp -a "${STATIC_PATH}/sbin" binaries/ 2>/dev/null || true
cp -a "${STATIC_PATH}/source-commit.txt" binaries/ 2>/dev/null || true

python3 "${REPO_PATH}/ci/check_arm_pages.py" binaries || abort "The compiled ARMv7 package contains non-64-KiB-safe ELF files"
bash "${REPO_PATH}/apps/clamav-ex4100/binaries-check.sh" binaries || abort "Expected ClamAV tools are missing"

# The mksapkg-OS5 tool creates the WD firmware-installable *.bin container.
build WDMyCloudEX4100 armhf

rm -rf binaries
. ../build_helpers.sh
