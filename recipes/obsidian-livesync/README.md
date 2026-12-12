# Obsidian Self-hosted LiveSync – EX4100 compatibility prototype

This is a **development prototype, not a tested or installable WD OS5 application**. Obsidian LiveSync runs inside Obsidian; the NAS needs its CouchDB backend. The official CouchDB container images do **not** provide linux/arm/v7 variants. Building a native CouchDB package requires an ARMv7 Erlang/OTP runtime, CouchDB, and suitable JavaScript engine, plus verification of the EX4100's 32 KiB memory-page constraint.

This prototype follows the WD-NAS-App-Builder's Docker recipe layout for reference, but **does not claim to be ready for the Store**. It intentionally does not advertise an installation recipe in `recipe.json` or run docker automatically. A guarded preflight verifies compatibility before any future installation.

## Goal

- WD My Cloud EX4100, OS5, armhf / ARMv7
- CouchDB backend for Self-hosted LiveSync (not the Obsidian desktop/mobile plugin itself)
- Dedicated persisted NAS data folder `Nas_Prog/_obsidian-livesync`
- HTTP port 5984 on the NAS only for initial diagnostic testing; HTTPS proxy is required for mobile clients and remote access
- Do not expose CouchDB directly to the internet; use authenticated HTTPS, restricted access, backups and distinct encryption password.

## First check (read-only)

Copy the directory to the NAS and run as your SSH user (`sshd`, not root):

```sh
sh preflight.sh
```

The check reports architecture, page size, Docker availability and possible port conflicts. It does not modify the NAS or pull images.

## Why this isn't shipped as a native .bin yet

The Builder's **Creating a new app** guide requires `apps/<name>`, `static/<name>`, `tests/<name>`, registration with CI, pinned SHA-256 sources, and device-specific builds. None can legitimately be marked complete before a compatible CouchDB/Erlang package is built and its full runtime tested. In particular, changing an image manifest or using Alpine ARMv7 does not make CouchDB 32-KiB-safe.

A possible alternative is a fully verified arm/v7 container image, but third-party armv7 CouchDB tags must be individually audited for security, provenance, image platform and 32 KiB ELF load alignment before deployment. No floating `:latest` tags are accepted.

## Next engineering steps

1. Build or procure a current CouchDB 3.x ARMv7/Erlang build for Debian 11 compatible with 32-KiB pages.
2. Check transitive ELF objects and JavaScript runtime; run a CouchDB smoke test on EX4100 (server version, `/_up`, create document, `_changes`, restart, persistence).
3. Implement native Builder app scripts (install/init/start/stop/clean/remove), root-owned management page guarded by NAS admin and CSRF, own user ID, Nginx config, and tests.
4. Register the app under `store/metadata.json`, `ci/updates.conf`, `ci/sources/<app>.conf`, `tests/apps/apps.conf`, and `phpstan.neon` only when runnable.
5. Verify the Obsidian LiveSync two-device setup over HTTPS and backup/restore.

References: https://community.obsidian.md/plugins/obsidian-livesync , https://github.com/vrtmrz/obsidian-livesync , https://github.com/traori/WD-NAS-App-Builder/tree/main/apps/template
