#!/bin/sh
# Read-only WD OS5 Anti-Virus Essentials inspection for sshd user.
# No install, no signature downloads, no scanning, no mutation.
set -u
echo '=== Host, kernel and page size ==='
uname -a
getconf PAGESIZE 2>/dev/null || true
echo '=== WD vendor app, if installed ==='
app=''
for base in /mnt/HD/HD_a2/Nas_Prog /mnt/HD/HD_b2/Nas_Prog /mnt/HD/HD_c2/Nas_Prog /mnt/HD/HD_d2/Nas_Prog; do
    if [ -f "$base/clamAV/apkg.rc" ]; then app="$base/clamAV"; break; fi
done
if [ -z "$app" ]; then
    echo 'Original WD clamAV app directory not found; no live versions can be determined.'
    exit 0
fi
echo "App path: $app"
grep -E '^(Package|Version|MinFWVer):' "$app/apkg.rc" 2>/dev/null || true
echo '=== Engine versions (may fail if missing runtime dependencies) ==='
for bin in "$app/bin/clamscan" "$app/bin/freshclam" "$app/bin/sigtool"; do
    if [ -x "$bin" ]; then
        echo "-- $bin"
        LD_LIBRARY_PATH="$app/lib${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}" "$bin" --version 2>&1 || true
    fi
done
echo '=== Database headers from installed app ==='
for db in "$app/db/main.cvd" "$app/db/daily.cvd" "$app/db/daily.cld" "$app/db/bytecode.cvd"; do
    if [ -f "$db" ]; then
        echo "-- $db"
        # Only header, no database dump, no modification
        head -c 512 "$db" 2>/dev/null | tr '\000' '\n' | head -n 1 | cut -c 1-240
        ls -l "$db"
    fi
done
echo '=== Update configuration (non-secret directives only) ==='
conf="$app/etc/freshclam.conf"
if [ -r "$conf" ]; then
    grep -E '^[[:space:]]*(DatabaseDirectory|DatabaseOwner|DatabaseMirror|DNSDatabaseInfo|Checks|ScriptedUpdates|NotifyClamd)[[:space:]]' "$conf" 2>/dev/null || true
fi
echo '=== Existing processes ==='
ps 2>/dev/null | grep -Ei '[c]lamav|[c]lamscan|[f]reshclam|[s]igtool' || true
echo '=== Memory ==='
grep -E '^(MemTotal|MemAvailable|MemFree|SwapTotal|SwapFree):' /proc/meminfo
echo '=== End of read-only report ==='
