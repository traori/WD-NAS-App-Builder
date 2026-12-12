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
