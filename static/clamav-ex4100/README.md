# ClamAV 1.5.5 ARMv7 / 32 KiB experimental build

This is an isolated **source compilation experiment**, not an installable WD package.

Paul's builder layout:

- `static/clamav-ex4100/armhf.Dockerfile`: isolated Ubuntu 26.04 ARMv7 toolchain and dependencies.
- `static/clamav-ex4100/build.sh`: checked-out upstream tag, CMake/Cargo build and 64 KiB ELF segment linker flags.
- Staged output `packages/static/clamav-ex4100/1.5.5/armhf/`.
- CI checker `ci/check_arm_pages.py`: Paul Norman's strict 64 KiB PT_LOAD and permission boundary inspection.
- Additional `apps/clamav-ex4100/binaries-check.sh`: checks required ARM binaries.

Manual build from the repository root, with Docker/QEMU multiarch support:

```bash
./build_static.sh clamav-ex4100 armhf
```

**Important:** The upstream ClamAV Rust/CMake build is complex. The build may reveal dependency/toolchain issues not yet addressed. Static alignment is necessary, not sufficient, for a 32 KiB kernel. Full runtime must be tested on real WD EX4100 before packaging. The original WD UI will be preserved in appearance and features where safe, but the WD-specific controller cannot be assumed ABI-compatible with ClamAV 1.5.5; its original privileged PHP code must not be copied unchecked.
