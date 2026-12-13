# WD Anti-Virus Essentials 1.44 — verified offline findings (2026-12-13)

## Evidence

- Original vendor binary: `WDMyCloudEX4100_clamAV_1.44.bin`, 239,106,100 bytes; SHA256 `7e83b3c34161e861b52a7e35cfc82f9f0dda807aa4b4334fd78f1187201e9f8f`.
- Embedded archive: compressed TAR beginning at offset 204 in the WD package.
- Full first-pass listing: [GitHub Actions run 49131540372](https://github.com/traori/WD-NAS-App-Builder/actions/runs/49131540372).
- Detailed read-only audit (signature headers, ARM ELF headers, original scripts/configs): [run 49132042711](https://github.com/traori/WD-NAS-App-Builder/actions/runs/49132042711), artifact **ex4100-clamav-detailed-audit** (14-day retention).

## Signatures bundled by WD (verified from CVD/CLD headers)

| Database | Last build date encoded in header | Revision | Signatures | Required FLEVEL |
| --- | --- | ---: | ---: | ---: |
| `bytecode.cvd` | 2021-03-08 | 333 | 92 | 63 |
| `main.cvd` | 2021-09-16 | 62 | 6,647,427 | 90 |
| `daily.cld` | 2023-01-10 | 26777 | 2,015,554 | 90 |

**Important:** These are the versions shipped inside the original WD **package**, not necessarily the currently installed database versions on a NAS. A NAS may have already updated the files via `freshclam`. Check the live database directory and actual `sigtool --info` output before concluding anything about that installation.

## Architecture / 32 KiB checks (static only)

The following package files were inspected: `bin/clamav`, `bin/sigtool`, `bin/clamscan`, `bin/cpulimit`, `bin/freshclam`, `lib/libtfm.so.1.0.0`, `lib/libmspack.so.0.1.0`, `lib/libclamav.so.9.0.5`, `lib/libfreshclam.so.2.0.1`.

All checked files have **32-bit ARM ELF** headers (`e_machine=40`) and their PT_LOAD segments pass the **32 KiB** congruence/alignment check. This validates only a necessary static condition; external dependencies, loader, userspace compatibility, resource consumption and behavior on the EX4100 have **not** been tested.

The `libclamav.so.9.0.5` SONAME strongly suggests a **historical ClamAV 0.103-era ABI**, *not* the modern 1.5.5 ABI. Exact engine version remains **unconfirmed** until examining its version strings or running `clamscan --version` in a safe environment.

## Vendor package integration

Original package has WD lifecycle scripts (`install.sh`, `init.sh`, `start.sh`, `stop.sh`, `remove.sh`, `preinst.sh`, `clean.sh`) and WD HTML/PHP/JS management pages. Their contents were preserved in the temporary detailed audit artifact but have **not** been reviewed line-by-line for reuse/security. Its `etc/freshclam.conf` is present.

## Decision / release gating

1. **Do not** change the vendor's existing installed `clamAV` app or assume the database state is the same as the archive.
2. Keep the new app `clamav-ex4100` independent. Never blindly copy the original WD management page into a public/root-executing web path.
3. Build a modern ClamAV 1.5.5 ARMv7 **32 KiB-compatible** engine and all runtime dependencies; validate `freshclam` updates with a separate database location and on-NAS test.
4. Only then enable the package build and publish `clamav-ex4100_1.5.5-1_WDMyCloudEX4100.bin`, with documented rollback.

**Current status: original package and database headers inspected; no new installable `.bin` has been produced.**
