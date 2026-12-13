#!/bin/bash
# Experimental 32K-compatible ARMv7 engine compilation, following Paul's static/<app>/ build layout.
# This is not a tested NAS release. Run in the armhf Dockerfile container, with /data bind-mounted.
set -Eeuo pipefail
set -x
VERSION=1.5.5
ARCHES='armhf'
export CFLAGS="${CFLAGS:-} -O2 -Wl,-z,max-page-size=65536"
export CXXFLAGS="${CXXFLAGS:-} -O2"
export LDFLAGS="${LDFLAGS:-} -Wl,-z,max-page-size=65536"
export RUSTFLAGS="${RUSTFLAGS:-} -C link-arg=-Wl,-z,max-page-size=65536"
export CARGO_BUILD_JOBS=2
mkdir -p /build
cd /build
git clone --depth 1 --branch "clamav-${VERSION}" https://github.com/Cisco-Talos/clamav.git clamav
git -C clamav rev-parse HEAD | tee /build/source-commit.txt
cmake -S clamav -B out -G Ninja \
  -D CMAKE_BUILD_TYPE=Release \
  -D CMAKE_INSTALL_PREFIX=/opt/clamav-ex4100 \
  -D CMAKE_EXE_LINKER_FLAGS="-Wl,-z,max-page-size=65536" \
  -D CMAKE_SHARED_LINKER_FLAGS="-Wl,-z,max-page-size=65536" \
  -D ENABLE_CLAMONACC=OFF \
  -D ENABLE_MILTER=OFF \
  -D ENABLE_TESTS=OFF \
  -D ENABLE_EXAMPLES=OFF \
  -D ENABLE_DOCS=OFF
cmake --build out --parallel 2
DESTDIR=/build/stage cmake --install out
output="/data/packages/static/clamav-ex4100/${VERSION}/armhf"
mkdir -p "${output}"
cp -a /build/stage/opt/clamav-ex4100/. "${output}/"
cp /build/source-commit.txt "${output}/source-commit.txt"
# Copy the ARMHF runtime loader and all dynamic dependencies into the private tree.
# If any library fails 64 KiB ELF validation, fail rather than ship a broken package.
bash /data/apps/clamav-ex4100/runtime-bundle.sh "${output}"
# Paul uses 64 KiB checks for ARM so files work on 32 KiB and 64 KiB page kernels.
python3 /data/ci/check_arm_pages.py "${output}"
bash /data/apps/clamav-ex4100/binaries-check.sh "${output}"
printf '%s' "${VERSION}" > /data/packages/static/clamav-ex4100/latest
chown -R "${HOST_IDS:-1000:1000}" /data/packages/static/clamav-ex4100
