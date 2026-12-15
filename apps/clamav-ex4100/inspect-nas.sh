#!/bin/sh
# Read-only diagnostic script. Does not stop services or change any files.
set -u
echo '=== EX4100 / WD OS diagnostics (read-only) ==='
uname -a
printf 'page size: '; getconf PAGESIZE 2>/dev/null || echo unavailable
echo '=== Installed WD antivirus package ==='
if command -v dpkg >/dev/null 2>&1; then
  dpkg -l 2>/dev/null | grep -i -E 'clamav|antivirus' || true
fi
echo '=== Candidate installation files ==='
for d in /mnt/HD/HD_a2/Nas_Prog/clamAV /mnt/HD/HD_a2/Nas_Prog/_clamAV /mnt/HD/HD_a2/Nas_Prog/clamav-ex4100; do
  if [ -e "$d" ]; then
    echo "$d"
    ls -la "$d" 2>/dev/null
  fi
done
echo '=== Binaries and versions ==='
for b in clamscan clamd freshclam sigtool; do
  if command -v "$b" >/dev/null 2>&1; then
    p=$(command -v "$b")
    echo "$b at $p"
    "$p" --version 2>&1 || true
  else
    echo "$b: not in PATH"
  fi
done
echo '=== Memory ==='
cat /proc/meminfo | head -n 8
echo '=== Processes ==='
ps | grep -i -E '[c]lam|[f]reshclam' || true
echo '=== End of read-only report ==='
