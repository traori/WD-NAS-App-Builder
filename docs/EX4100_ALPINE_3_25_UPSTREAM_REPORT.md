# Alpine 3.25 ARMv7 SIGSEGV on 32 KiB page-size kernel (WD My Cloud EX4100)

**Proposed comment for** https://github.com/alpinelinux/docker-alpine/issues/342

## Summary

We can reproduce the previously reported 32 KiB page-size compatibility issue with the current official `alpine:3.25` `linux/arm/v7` image on a **WD My Cloud EX4100**. Alpine 3.17 runs successfully on the same machine, but Alpine 3.25 terminates with exit code 139, even when starting the musl dynamic loader directly (without BusyBox). The difference is visible in the ELF PT_LOAD segment headers.

This test uses **Paul Norman's official, unmodified Docker application v29.10.2-3**; Docker itself works and other containers run on the NAS. This report does not ask for changes to Docker packaging.

## Environment

- Device: WD My Cloud EX4100
- CPU / userspace architecture: ARMv7 (`uname -m`: `armv7l`)
- Kernel: `4.14.22-armada-18.09.3`
- Kernel page size: `getconf PAGESIZE` => **32768** (32 KiB)
- Docker Engine: **29.10.2**, cgroup v1/cgroupfs
- Tested official `linux/arm/v7` images: `alpine:3.17` (working baseline), `alpine:3.25` (failure)
- Local Alpine 3.25 image ID: `sha256:69447917796609cfd4bc55d0e4989e311549510ca3c5ee4eb768e25dce5f78bc`

## Minimal runtime reproducer

Both tests were run using disposable containers with no network, ports, bind mounts, or privileges:

```sh
docker run --rm --network none --read-only --entrypoint /lib/ld-musl-armhf.so.1 alpine:3.17 --help
# Prints: musl libc (armhf), Version 1.2.3, Dynamic Program Loader, Usage: ...
# Exit status: 1 (help/usage printed; loader executed)

docker run --rm --network none --read-only --entrypoint /lib/ld-musl-armhf.so.1 alpine:3.25 --help
# No output
# Exit status: 139 (SIGSEGV)

docker run --rm --network none --read-only --entrypoint /bin/busybox alpine:3.25 true
# Exit status: 139 (SIGSEGV)
```

## ELF program-header evidence

The binaries were read directly from the official Docker image OCI layers using Python tar and ELF header parsing; none of the incompatible binaries needed to be executed during the inspection. These are **PT_LOAD** headers (offset / virtual address / p_align):

| Image | Object | PT_LOAD #1 | PT_LOAD #2 | Second segment 32 KiB congruent? |
| --- | --- | --- | --- | --- |
| 3.17 | `/bin/busybox` | `0x0 / 0x0 / 0x10000` | `0xae268 / 0xbe268 / 0x10000` | Yes |
| 3.17 | `/lib/ld-musl-armhf.so.1` | `0x0 / 0x0 / 0x10000` | `0x7fd6c / 0x8fd6c / 0x10000` | Yes |
| 3.25 | `/bin/busybox` | `0x0 / 0x0 / 0x1000` | `0xad260 / 0xad260 / 0x1000` | Yes |
| 3.25 | `/lib/ld-musl-armhf.so.1` | `0x0 / 0x0 / 0x1000` | **`0x82d6c / 0x83d6c / 0x1000`** | **No** |

For 32 KiB pages, the mapping congruence requirement is `p_offset % 32768 == p_vaddr % 32768`. The loader's second PT_LOAD segment in Alpine 3.25 violates this condition: virtual address minus file offset is `0x1000` rather than a multiple of `0x8000`. Alpine 3.17's loader satisfies it.

A previous intermediate comparison on the same machine showed that Alpine 3.18 and 3.22 musl loader PT_LOAD alignment was also `0x1000` with 32-KiB incongruence, while 3.17 used `0x10000` with congruent segments.

## Interpreter / dependency inspection

Both BusyBox versions are ARM ELF32 DYN executables. Both specify:

- `PT_INTERP: /lib/ld-musl-armhf.so.1`
- `DT_NEEDED: libc.musl-armv7.so.1`

Both loaders are ELF32 DYN and contain PT_DYNAMIC, with no DT_NEEDED entries. The direct loader reproducer therefore isolates the failure from BusyBox execution, although it does not prove the exact faulting instruction or kernel-vs-userspace failure point.

## Request to maintainers

Could the Alpine maintainers confirm whether `armv7` ELF link page-size settings changed after 3.17 and whether official ARMv7 packages/images can again be produced with PT_LOAD alignment/congruence compatible with 32 KiB kernel pages (e.g. at least 32 KiB, commonly 64 KiB), or advise on an upstream-supported solution? We are seeking an official solution, not a locally maintained fork.

Further EX4100 test data: https://github.com/traori/WD-NAS-App-Builder/blob/test/ex4100-alpine-32k-docker-29.10.2-3/docs/EX4100_ALPINE_32K_TEST_PLAN.md

---

**Status:** Draft only; not posted to Alpine upstream. The musl version in Alpine 3.25 has not been separately established by a running program; no claim is made about it.
