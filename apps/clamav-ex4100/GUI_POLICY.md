# Preserving the WD Anti-Virus Essentials user experience

Requested: keep the original WD GUI **if possible**, while replacing the outdated engine with ClamAV 1.5.5.

## Compatibility findings

The original WD dashboard lives under `/var/www/apps/clamAV` and uses `clamAV/web/index.php`, JavaScript and `clamAV/web/php/clamav.php`. Its scan scheduler, reporting and quarantine control use the vendor's own `bin/clamav` executable, **not** the standard ClamAV CLI. An ABI-incompatible 1.5.5 engine cannot be transparently substituted under that binary.

Blindly replacing the original app or reusing its PHP endpoints would conflict with system-wide symlinks, original NAS settings and privileged control functions; the old scripts use unsafe `chmod 777`, `kill -9` by name and sweeping removal paths.

## Implemented GUI prototype

`manage/index.php` re-creates the recognizable WD layout and workflow: overview, scan, reports, quarantine, settings and engine/database status. It is an **independent, read-only prototype**, not a verbatim copy of WD assets, and deliberately leaves scan/update actions disabled. `manage/api.php` reads only the new app's private database headers, requires the authenticated WD admin session and provides no write endpoints. This follows Paul's `manage_helpers.php` security model and keeps the original vendor dashboard unchanged.

## Before GUI is released

1. On real EX4100, validate the ARMv7 32-KiB ClamAV 1.5.5 executable and dependencies.
2. Build an isolated job runner for scans that never deletes or quarantines files automatically.
3. Add authenticated, CSRF-protected admin POST actions through `manage_require_action`, with strict path allowlisting and job ownership.
4. Only then enable scan, schedule, report and quarantine tabs. If exact WD artwork/layout may legally be redistributed, optionally reuse these assets **without** its old controller or privileged PHP.
5. A working application package needs a safe install/start/stop/uninstall lifecycle. Nothing in this prototype changes the original WD app.
