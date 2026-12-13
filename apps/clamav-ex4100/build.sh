#!/bin/bash
# Paired with Paul's root ./build.sh and static/clamav-ex4100 ARMv7 builder.
# Deliberately blocked until binaries are tested on actual WD EX4100 32K kernel.
set -Eeuo pipefail
. ../build_helpers.sh
if [ "${EX4100_CLAMAV_NAS_VERIFIED:-}" != "yes" ]; then
    abort "Not packaging: ClamAV 1.5.5 32K ARMv7 hardware smoke test not certified. Set EX4100_CLAMAV_NAS_VERIFIED=yes only after real hardware tests."
fi
STATIC_PATH="${REPO_PATH}/packages/static/clamav-ex4100/${APP_UPSTREAM_VERSION}/armhf"
for file in bin/clamscan bin/freshclam bin/sigtool; do
    [ -s "${STATIC_PATH}/${file}" ] || abort "Missing compiled ARMv7 binary: ${file}"
done
mkdir -p binaries
cp -a "${STATIC_PATH}/bin" binaries/
if [ -d "${STATIC_PATH}/lib" ]; then cp -a "${STATIC_PATH}/lib" binaries/; fi
if [ -f "${STATIC_PATH}/source-commit.txt" ]; then cp "${STATIC_PATH}/source-commit.txt" binaries/; fi
python3 "${REPO_PATH}/ci/check_arm_pages.py" binaries || abort "ARM 64K load segment audit failed"
build WDMyCloudEX4100 armhf
rm -rf binaries
. ../build_helpers.sh
