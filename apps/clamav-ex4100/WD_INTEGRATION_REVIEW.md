# WD Anti-Virus Essentials: integration and upgrade safety review

Verified from the **original WD package**, not from a live NAS. Full script/configuration output: [GitHub Actions run 49132539856](https://github.com/traori/WD-NAS-App-Builder/actions/runs/49132539856).

## Lifecycle and integration

| Vendor file | Observed behavior | Migration consideration |
|---|---|---|
| `install.sh` | Copies the uploaded tree to the installation directory. | Own package should use its separate app ID and paths. |
| `init.sh` | Links WD dashboard into `/var/www/apps/clamAV`; creates report/log locations in `.systemfile/clamav`; provisions `Anti-Virus Essentials/quarantine` SMB share; links `db` to `/var/lib/clamav`; writes `clamset.xml`; links bundled binaries into `/usr/bin` and libraries into `/lib`. | **Do not run unchanged**. Avoid collision with existing app, global symlinks and share. |
| `start.sh` | Launches WD's proprietary `clamav -B &` control binary. | A modern `clamscan`/`freshclam` cannot be assumed to accept this vendor control interface. |
| `stop.sh` | Uses `kill -9` by process name on `clamscan`, `freshclam`, `sigtool`, `clamav` and `cpulimit`; invokes vendor `clamav -D` and `clamav -C`. | Could kill unrelated scanner jobs. Stop only PIDs owned by the new app. |
| `preinst.sh` | Backs up `clamset.xml` to a temporary reinstall directory. | Keep all new app config/data under its own persistent directory; implement explicit migration if needed. |
| `remove.sh` | Deletes global libraries, executables, `/etc/clamav`, `/var/lib/clamav`, dashboard paths and `.systemfile/clamav`; removes the vendor share. | Destructive to other ClamAV instances. Never copy this cleanup logic into the new app. |

## Existing signature updater

`etc/freshclam.conf` contains:
- `DatabaseDirectory /var/lib/clamav` (rewritten by install to `<volume>/.systemfile/clamav/db`)
- `DatabaseOwner root`
- `DNSDatabaseInfo current.cvd.clamav.net`
- `DatabaseMirror database.clamav.net` (twice)
- `ScriptedUpdates yes`

The bundled `clamset.xml` has `<scan_update_db>1</scan_update_db>` but `<auto_update_db><enable>0</enable>`: automatic updates are **disabled in the package's default settings**. Runtime NAS settings may differ.

## Packaging and ownership

The original WD app ID is `clamAV`, and its control/web interface is integrated with WD dashboard routes. A second package using the same ID or global paths would collide. The candidate independent ID is `clamav-ex4100`.

### Security blockers to cloning the WD implementation

- `init.sh` applies `chmod 777` to `freshclam.conf` and `clamset.xml`, allowing any local user to alter them.
- Global library and executable symlinks can interfere with firmware or other packages.
- `remove.sh` uses global `rm -rf` patterns and can delete unrelated ClamAV installations.
- `stop.sh` kills by process name rather than by a verified owned PID.
- Vendor PHP/JS management pages require separate security audit before reuse; WD's original dashboard URL is not equivalent to a new app's authorization.
- The proprietary `bin/clamav` process likely coordinates scanning, scheduling and quarantine and cannot be replaced by simply swapping shared libraries.

## Recommended safe implementation

**Independent, initially parallel read-only scanner**:

1. Build own 32-KiB ARMv7-compatible `clamscan`, `freshclam`, `sigtool` and libraries under the app tree, with a private runtime library path.
2. Keep signatures under `Nas_Prog/_clamav-ex4100/db` and settings under `Nas_Prog/_clamav-ex4100/config`. Do not reuse `/var/lib/clamav` or WD's signature directory.
3. Disable automatic scans on installation. First validate signature updates, version, runtime behavior and RAM usage. Prefer `clamscan --infected --no-summary` only on an explicitly selected test folder, without automatic removals/quarantine.
4. Configure `freshclam` with official mirrors and rate limits; do not make high-frequency downloads.
5. Give the app its own service user, carefully chosen from upstream's reserved IDs, if and when package integration is implemented.
6. Only implement dashboard UI after confirming authentication, CSRF, path handling and safe command execution.
7. Do not enable release packaging until executable smoke tests pass on the EX4100.

**Do not install the candidate package yet**; it is a scaffold with a deliberate build gate.
