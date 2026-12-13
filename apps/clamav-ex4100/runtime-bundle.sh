#!/usr/bin/env bash
# Collect ARMHF dynamic runtime libraries inside the experimental 32K/64K image.
# Run INSIDE the Ubuntu armhf build container, after CMake install, NOT on WD NAS.
set -Eeuo pipefail
out="${1:?Usage: runtime-bundle.sh <installed-armhf-prefix>}"
test -d "$out/bin" || { echo "No stage bin directory: $out" >&2; exit 1; }
mkdir -p "$out/runtime/lib"
loader=/lib/ld-linux-armhf.so.3
test -e "$loader" || { echo "Missing Ubuntu ARMHF ld-linux loader" >&2; exit 1; }
cp -L "$loader" "$out/runtime/ld-linux-armhf.so.3"
mapfile -d '' -t elf_files < <(find "$out/bin" "$out/lib" -type f -print0 2>/dev/null || true)
manifest="$out/runtime/library-sources.txt"
: > "$manifest"
for f in "${elf_files[@]}"; do
  file "$f" | grep -q 'ELF.*ARM' || continue
  # The staged ClamAV libs must win over the toolchain's older/system libraries.
  links="$(LD_LIBRARY_PATH="$out/lib:$out/lib64" ldd "$f" 2>&1 || true)"
  if grep -q 'not found' <<< "$links"; then
    echo "Missing dependencies for $f:" >&2
    echo "$links" >&2
    exit 1
  fi
  while IFS= read -r path; do
    [ -n "$path" ] && [ -f "$path" ] || continue
    base="$(basename "$path")"
    case "$path" in
      "$out/"*) continue ;;
    esac
    # Copy dereferenced files under their SONAME, not system paths on the NAS.
    cp -L "$path" "$out/runtime/lib/$base"
    printf '%s -> %s\n' "$base" "$path" >> "$manifest"
  done < <(printf '%s\n' "$links" | awk '
    $2 == "=>" && $3 ~ /^\// { print $3 }
    $1 ~ /^\// { print $1 }
  ' | sort -u)
done
sort -u "$manifest" -o "$manifest"
# Paul's stronger 64KiB checker applies to the copied runtime too.
python3 /data/ci/check_arm_pages.py "$out"
# The loader is explicitly invoked from the packaged app, never WD's /lib loader.
if [ -x "$out/bin/clamscan" ]; then
  "$out/runtime/ld-linux-armhf.so.3" \
    --library-path "$out/runtime/lib:$out/lib:$out/lib64" \
    "$out/bin/clamscan" --version
fi
echo "ARMv7 private runtime bundled. On-device 32KiB kernel validation remains mandatory."
