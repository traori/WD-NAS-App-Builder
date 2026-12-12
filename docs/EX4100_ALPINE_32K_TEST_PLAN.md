# EX4100 – Alpine ARMv7 / 32 KiB page compatibility test track

Date: 2026-12-12

## Scope

Investigate why Alpine 3.17 `linux/arm/v7` works but Alpine 3.18 and 3.19 fail with exit status 139 (SIGSEGV) on the WD My Cloud EX4100, without modifying Paul's official Docker App or the NAS kernel.

## Baseline (verified)

- Hardware: WD My Cloud EX4100 (ARMv7), Linux 4.14.22, 32 KiB kernel memory pages.
- Official unmodified Docker App **29.10.2-3**; Docker Engine 29.10.2, containerd 2.4.3, runc 1.5.3.
- Docker storage: native, cgroups v1 via cgroupfs in private mount namespace; WD host cgroup mount preserved.
- Alpine 3.17 ARMv7: works, including an HTTP test container using installed busybox-extras; 200 response.
- Alpine 3.18 and 3.19 ARMv7: observed exit 139; need new, reproducible diagnostics and exact image digests.
- Portainer CE 2.45.5 running with `--http-enabled` on loopback `127.0.0.1:9000`, proxied by Paul's Nginx App 1.30.9 at `https://portainer.nas.home.arpa` using mkcert and Pi-hole. **Do not disturb existing containers, volumes or Nginx.**
- Existing stopped backup containers: `portainer-backup-9000` and `portainer-before-2455` (do not delete).
- Unresolved: missing `iptable_raw` module, so unpublished container port isolation cannot be assumed.

## References

- Alpine issue: https://github.com/alpinelinux/docker-alpine/issues/342
- musl mailing list (ELF PT_LOAD alignment): https://www.openwall.com/lists/musl/2024/01/16/1
- QNAP ARMv7 32-KiB compatible image examples: https://github.com/laroy-sh/qnap-32k-containers (workaround with Ubuntu 22.04 base; **not** a general Alpine 3.18/3.19 repair).
- Report to Paul: https://github.com/traori/WD-NAS-App-Builder/issues/2#issuecomment-7652172967
- Upstream Docker verified test report: docs/EX4100_UPSTREAM_29_10_2_3_TESTS.md

## Investigation plan

1. Read-only inspection: record `getconf PAGESIZE`, Alpine tags / image digests / startup exit codes; inspect Docker image files without executing incompatible userspace.
2. Extract ELF loaders and BusyBox binaries from image layers, compare `PT_LOAD` `p_align` and `p_offset/p_vaddr` using `readelf -lW` on a separate Linux build host. Avoid assumptions from exit 139 alone.
3. Build isolated experimental ARMv7 binaries with a page alignment compatible with 32 KiB, testing `-Wl,-z,max-page-size=65536` when appropriate; check interpreter, executables, and shared libraries.
4. Only then create disposable Alpine 3.18/3.19 compatibility images; examine supported Alpine releases as the long-term objective.
5. Record reproducible results on this branch and report high-confidence findings upstream.

## Safety / compatibility boundaries

- Preserve **official** Docker 29.10.2-3 and its app scripts unchanged.
- No host cgroup edits, firmware/kernel changes, host volume changes or public port forwarding.
- Do not use privileged test containers unless independently justified and explicitly reviewed.
- Prefer read-only checks and `--network none` for binary tests; no port publishing until necessary.
- Stage one diagnostic step at a time; user provides SSH logs through their Windows SSH tool.
- Distinguish confirmed EX4100 behavior from hypotheses and third-party QNAP observations.

## Hardware ELF findings — 2026-12-12 (tests 01–04)

Read-only diagnostics on WD EX4100, Linux 4.14.22-armada-18.09.3, `armv7l`, `getconf PAGESIZE=32768`. Docker image save emits OCI-style blobs and a `manifest.json`; layer path for 3.17 was `blobs/sha256/845348bd1dac290491d16e4c9229b11ac46e1df9e4a500110bee98a2f9888a29`.

Extracted ELF32 PT_LOAD segment headers directly from already cached official `linux/arm/v7` images using read-only Python/tar parsing of `docker image save` (no containers launched, pulls, files written on the NAS, or configuration changes):

| Image | File | PT_LOAD 1: offset / vaddr / align | PT_LOAD 2: offset / vaddr / align | 32-KiB congruence |
| --- | --- | --- | --- | --- |
| alpine:3.17 | bin/busybox | 0x0 / 0x0 / 0x10000 | 0xae268 / 0xbe268 / 0x10000 | both true |
| alpine:3.17 | lib/ld-musl-armhf.so.1 | 0x0 / 0x0 / 0x10000 | 0x7fd6c / 0x8fd6c / 0x10000 | both true |
| alpine:3.18 | bin/busybox | 0x0 / 0x0 / 0x1000 | 0xa8250 / 0xa8250 / 0x1000 | both true |
| alpine:3.18 | lib/ld-musl-armhf.so.1 | 0x0 / 0x0 / 0x1000 | 0x7bd74 / 0x7cd74 / 0x1000 | second **false** |
| alpine:3.22 | bin/busybox | 0x0 / 0x0 / 0x1000 | 0xac260 / 0xac260 / 0x1000 | both true |
| alpine:3.22 | lib/ld-musl-armhf.so.1 | 0x0 / 0x0 / 0x1000 | 0x80d70 / 0x81d70 / 0x1000 | second **false** |

32-KiB congruence criterion: `p_offset % 32768 == p_vaddr % 32768`. The loader's second PT_LOAD segment in Alpine 3.18 and 3.22 fails this criterion; the second PT_LOAD in 3.17 passes. This establishes an ELF-layout incompatibility, and is consistent with the previously observed exit 139 for Alpine 3.18 and the upstream issue. It does **not** by itself prove the precise crash location; Alpine 3.22 execution has not yet been tested in this track.

Image inventory: local `alpine:3.17`, `alpine:3.18`, `alpine:3.22` are available; `alpine:3.19` is absent. Host has Python 3 but no readelf, objdump, or file. No binaries rebuilt.

Next step: inspect ELF `PT_INTERP` and dynamic/static characteristics read-only and obtain a reproducible 3.19 comparison off-NAS. Do not modify the official Docker app.

## Current target Alpine 3.25 — 2026-12-12 (tests 05–07)

Official `alpine:3.25` manifest contains `linux/arm/v7` entry (`sha256:2589c13df8c95f86ae29ee05de363a64e5e54349b4b8ba7e9c7b0f7b5e61d827`). `docker pull --platform linux/arm/v7 alpine:3.25` succeeded. Locally inspected image ID: `sha256:69447917796609cfd4bc55d0e4989e311549510ca3c5ee4eb768e25dce5f78bc`. No Alpine 3.25 containers have been launched yet.

Read-only ELF header analysis via `docker image save` and Python:

| Image | Binary | PT_LOAD 1 offset / vaddr / align | PT_LOAD 2 offset / vaddr / align | PT_LOAD 2 32-KiB congruent |
| --- | --- | --- | --- | --- |
| alpine:3.17 (working reference) | bin/busybox | 0x0 / 0x0 / 0x10000 | 0xae268 / 0xbe268 / 0x10000 | yes |
| alpine:3.17 | lib/ld-musl-armhf.so.1 | 0x0 / 0x0 / 0x10000 | 0x7fd6c / 0x8fd6c / 0x10000 | yes |
| alpine:3.25 | bin/busybox | 0x0 / 0x0 / 0x1000 | 0xad260 / 0xad260 / 0x1000 | yes |
| alpine:3.25 | lib/ld-musl-armhf.so.1 | 0x0 / 0x0 / 0x1000 | 0x82d6c / 0x83d6c / 0x1000 | **no** |

Conclusion: the current official Alpine 3.25 ARMv7 loader still lacks 32-KiB segment congruence, unlike the working 3.17 reference. This strongly suggests a userspace ELF mapping incompatibility; a 3.25 runtime crash is **not yet tested/proven**. Follow-up: single disposable `docker run --rm --network none --read-only --entrypoint /bin/busybox alpine:3.25 true` without privileges/mounts/ports, check exit code, then isolate loader cause if needed. No changes to Paul's Docker application or existing containers.

## Runtime confirmation — test 08, 2026-12-12 14:28 local

On WD EX4100 using Paul's unchanged Docker 29.10.2-3, official `alpine:3.25` ARMv7 image:

```sh
docker run --rm --network none --read-only --entrypoint /bin/busybox alpine:3.25 true
# exit status: 139 (SIGSEGV)
```

This confirms the Alpine 3.25 minimal runtime failure. No ports, bind mounts, existing container changes, or persistent test containers were involved. Combined with tests 04/07, the Alpine 3.25 musl loader's second PT_LOAD segment has `p_offset=0x82d6c`, `p_vaddr=0x83d6c`, `p_align=0x1000`, failing 32 KiB congruence, unlike Alpine 3.17's corresponding segment. Root-cause hypothesis is strongly supported, but exact crash instruction/load path has not been traced. Next: read-only inspect PT_INTERP and DT_NEEDED to separate BusyBox and musl loader behavior.

## ELF interpreter and dynamic dependency results — test 09, 2026-12-12 14:30 local

Read-only comparison of official Alpine 3.17 and 3.25 ARMv7 OCI image layers using Python ELF program/dynamic headers:

| Image | Object | ELF type | e_machine | PT_INTERP | PT_DYNAMIC | DT_NEEDED |
| --- | --- | --- | --- | --- | --- | --- |
| 3.17 | /bin/busybox | DYN | 40 (ARM) | /lib/ld-musl-armhf.so.1 | yes | libc.musl-armv7.so.1 |
| 3.25 | /bin/busybox | DYN | 40 (ARM) | /lib/ld-musl-armhf.so.1 | yes | libc.musl-armv7.so.1 |
| 3.17 | /lib/ld-musl-armhf.so.1 | DYN | 40 | none | yes | none |
| 3.25 | /lib/ld-musl-armhf.so.1 | DYN | 40 | none | yes | none |

Both BusyBox versions use the same interpreter path and needed library name. This is consistent with (but does not independently prove) the loader ELF layout being the principal difference. Next diagnostic should execute the dynamic loader **directly** in a disposable, offline, read-only 3.25 container, and contrast with a known-working 3.17 invocation, without modifying installed Docker/Portainer/Nginx.

## Direct musl loader test — test 10, 2026-12-12 14:31 local

On unchanged official Docker 29.10.2-3, EX4100 (ARMv7 Linux 4.14.22, 32-KiB pages), isolated one-shot containers with `--rm --network none --read-only` and no mounts or ports:

```sh
docker run --rm --network none --read-only --entrypoint /lib/ld-musl-armhf.so.1 alpine:3.17 --help
# prints: musl libc (armhf); Version 1.2.3; Dynamic Program Loader; Usage: ...
# exit code 1 (help/usage printed; loader successfully executed)

docker run --rm --network none --read-only --entrypoint /lib/ld-musl-armhf.so.1 alpine:3.25 --help
# no output; exit code 139 (SIGSEGV)
```

This reproduces the failure directly with the Alpine 3.25 musl dynamic loader, without running BusyBox. The 3.17 loader reaches its usage output. Combined with tests 07–09 it strongly implicates the incompatible 4-KiB ELF PT_LOAD mapping in Alpine 3.25; exact fault address/point is still unproven. No NAS software, installed containers, volumes or network configuration modified. Suggested action: report evidence to Alpine/musl upstream and notify Paul; no need to change his Docker packaging. Any further tests should be narrowly scoped and read-only or disposable.
