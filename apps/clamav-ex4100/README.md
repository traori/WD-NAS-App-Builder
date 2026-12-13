# ClamAV 1.5.5 for WD My Cloud EX4100 (development)

**Status (13 December 2026): experimental ClamAV 1.5.5 ARMv7 compiler, Paul-compatible WD package lifecycle scaffolding, private signature updater and WD-inspired authenticated GUI prototype are in GitHub. NOT YET AN INSTALLABLE OR TESTED ANTIVIRUS APP.**

This project targets WD OS 5, ARMv7 (armhf) and the EX4100's 32 KiB kernel page size. The vendor's **Anti-Virus Essentials** app is marketed as version **1.44**; this is the WD app version, **not** ClamAV's engine or signature-database version. The upstream ClamAV engine's current stable patch is **1.5.5** (November 2026).

## Why an engine upgrade is necessary

Official signatures are maintained and updated through `freshclam`; they are **not distributed in the Cisco-Talos/clamav source repository**. New signature databases can need functionality unavailable in old scanner engines, and ClamAV may block outdated clients. Replacing the .cvd databases in the WD application does **not** guarantee full current detection coverage.

## Existing WD application

- App: Anti-Virus Essentials
- Catalog package: `clamAV`
- Vendor app version: `1.44`
- Download: https://downloads.mycloud.com/os5-apps/apps/GZA/GZA_WDMyCloudEX4100/clamAV/WDMyCloudEX4100_clamAV_1.44.bin
- Original metadata: https://downloads.mycloud.com/os5-apps/apps/GZA/GZA_WDMyCloudEX4100/GZA_WDMyCloudEX4100.json

The vendor binary has **not** been extracted or audited in this branch. **Do not overwrite** the vendor's `clamAV` package or attempt a blind in-place upgrade: its service integration, settings, privileges and bundled engine are still unknown. The independent package ID here is `clamav-ex4100`, to avoid collisions.

## Target and compatibility gates

1. Obtain and inspect the original WD .bin package **offline**. Record its files, scripts, dependencies, signature location, current `clamscan --version` and `freshclam --version`, and whether it can update safely. Do not execute unknown installer scripts just to inspect them.
2. Build ClamAV 1.5.5 (tag `clamav-1.5.5`) for **armv7l/armhf**, compatible with **32 KiB pages**. Upstream prebuilt ARM64 binaries do not run on the 32-bit EX4100. Modern ClamAV also requires a Rust toolchain.
3. Check every executable and every dynamic shared object, including loader and Rust outputs, for 32 KiB PT_LOAD alignment/congruence; reject incompatible binaries. ELF alignment alone is **not** a substitute for an actual NAS runtime test.
4. Test isolated binaries on EX4100: `clamscan --version`, `freshclam --version`, `sigtool --version`. Only then initialize a **separate** test signature directory, update it via **freshclam**, and run the EICAR test signature.
5. Establish safe CPU/memory defaults for the 2 GiB NAS and monitor RAM during signature load/update. Prefer on-demand or scheduled `clamscan` at first; never scan active NAS system directories recursively by default.
6. Implement and validate WD package lifecycle, non-destructive install/uninstall and WD's dashboard integration before declaring a .bin release. Create `v1.5.5-1` as the **package** version only once a working ClamAV 1.5.5 engine is actually included and tested.

## Versioning

- Engine version: `1.5.5`, tied to Cisco Talos upstream tag.
- WD package release: `1.5.5-1` (planned; not released).
- Signature databases: `main.cvd`, `daily.cvd/.cld`, `bytecode.cvd`; their database revisions/time change independently of the engine version. **A database refresh must never be falsely labeled as a new engine release.**

## Current implementation (not released)\n\n- \`static/clamav-ex4100/armhf.Dockerfile\` and \`static/clamav-ex4100/build.sh\`: compile upstream 1.5.5 in Ubuntu 26.04 ARMv7 with explicit 64 KiB load-alignment linker flags; staged output and Paul's \`ci/check_arm_pages.py\`.\n- \`manage/index.php\`, \`manage/api.php\`: authenticated WD-inspired dashboard, read-only status, scan controls deliberately disabled. NOT the original vendor PHP controller. See \`GUI_POLICY.md\`.\n- \`install.sh\`, \`init.sh\`, \`start.sh\`, \`stop.sh\`, \`clean.sh\`, \`preinst.sh\`, \`remove.sh\`: independent, non-destructive WD app lifecycle.\n- \`clamav-ex4100_ctl.sh\`: private FreshClam configuration; updates disabled pending on-NAS test.\n- \`runtime-bundle.sh\`: ARM runtime loader/dependency packaging helper; still needs integration and test with compiled binaries.\n- \`build.sh\`: Paul-style WD packager with explicit hardware-verification safety gate; no release until tested.\n- GitHub Actions: experimental compile and PHP/shell/Python lint.\n\n## Included files

- `upstream.json`: source and version tracking.
- `inspect-nas.sh`: **read-only** NAS diagnostics for vendor installation and ClamAV tools.
- `check-elf32k.py`: static ARM ELF PT_LOAD checks; checks the loader separately and flags dependencies for manual audit.
- `build.sh`: intentionally gated (refuses packaging untested/incompatible binaries). This is a safe starter, not a purported build.
- `apkg.rc`: proposed metadata for a separate, not-yet-released package.

## Sources

- https://github.com/Cisco-Talos/clamav/releases/tag/clamav-1.5.5
- https://docs.clamav.net/manual/Usage/SignatureManagement.html
- https://docs.clamav.net/appendix/FunctionalityLevels.html
- https://docs.clamav.net/faq/faq-eol.html

No changes to the NAS or its existing Anti-Virus Essentials installation are made by these repository files.
