# EX4100: Paul Norman's upstream namespace implementation vs. validated fork

**Reviewed:** 2026-12-12. **Review type:** source comparison only; upstream binary not installed or tested on this EX4100.

**References**
- Upstream issue discussion: https://github.com/traori/WD-NAS-App-Builder/issues/2#issuecomment-7649998049
- Upstream source: https://github.com/paul-norman/WD-NAS-App-Builder/tree/main/apps/docker
- Validated fork: https://github.com/traori/WD-NAS-App-Builder/tree/fix/ex4100-cgroup-v1/apps/docker
- Hardware validation: [EX4100_DOCKER_29_10_2_HARDWARE_VALIDATION.md](EX4100_DOCKER_29_10_2_HARDWARE_VALIDATION.md)
- Post-validation roadmap: [EX4100_POST_VALIDATION_ROADMAP.md](EX4100_POST_VALIDATION_ROADMAP.md)

## Summary

Paul has announced upstream **Docker 29.10.2-1**. The upstream `daemon.sh` now tries conventional host cgroup mounting, and when WD's mount cannot be unmounted it starts dockerd under `unshare -m --propagation slave` with `daemon.sh namespace` rebuilding the cgroups. It automatically chooses `--storage-driver=native` if OverlayFS is not available. These match two core technical findings of the fork's real EX4100 testing. The upstream implementation is simpler and model-agnostic but has **not yet passed physical EX4100 acceptance testing**.

| Area | Upstream source at review | Validated fork | Implication |
| --- | --- | --- | --- |
| Entry point | `start.sh` calls `daemon.sh setup/start` on all models | EX4100 branch delegates to `ex4100-runtime.sh` | Separate WD-app lifecycle paths |
| WD cgroup hierarchy | `mount_cgroups` first tries unmount in host; if it fails, daemon start uses private mount namespace | On EX4100 always enters private namespace before cgroup mount changes | Upstream preserves model compatibility, fallback is untested |
| Namespace propagation | `unshare -m --propagation slave` | BusyBox unshare with private propagation, persistent keeper and nsenter | Check mount behavior and service restart/teardown |
| Namespace lifetime | Namespace entered when starting dockerd; no separate keeper | Keeper PID persists and daemon ops re-enter namespace | Avoid assuming equivalent cleanup |
| Storage | `--storage-driver=native` added when `overlay` not in `/proc/filesystems` | EX4100-specific `daemon.ex4100.json` pins native | Both intended native, verify actual `docker info` |
| Memory cgroup | Startup assigns daemon process to host-visible `memory_cgroup()/docker/tasks`; per-model handling | Tested namespace operations and 33% limit | Verify real quota and failure modes |
| Stop/shutdown | Upstream `docker_stop` loops over `pidof containerd` and `docker_cleanup` may invoke `cgroupfs-umount` | Fork on EX4100 guards managed processes and preserves host cgroups | **Source-level concern:** verify no unrelated process/mount affected before testing shutdown |
| Portainer | Upstream publishes HTTP 9000 and HTTPS 9443 when newly creating `portainer` | On EX4100 start script exits before Portainer creation; preexisting CE 2.45.5 is localhost-only | Existing container should be detected by name; avoid recreating or changing volume/ports |
| Portainer image version | Upstream start script pins 2.45.2 at review | Fork pins 2.45.5; NAS uses 2.45.5 | Image pin does not automatically upgrade an existing container |
| Network direct-access security | `DOCKER_INSECURE_NO_IPTABLES_RAW=1` if raw unavailable | Same limitation | Missing raw table remains security limitation; LAN subnet no-route tests do not prove full isolation |

## Source-level observations requiring validation

1. **Host namespace unmount attempt:** upstream `docker_setup()` may invoke `mount_cgroups()` on the host. Previously EX4100 `umount /sys/fs/cgroup` failed with target busy and did not disrupt the host. Do not assume it always fails safely. Observe mount list before and after without force-unmount or manual changes.
2. **Namespace startup:** upstream falls back only if `memory_cgroup` exists and `unshare_command` returns a command. Its exact invocation uses `unshare -m --propagation slave`, and the availability/options of the NAS BusyBox/util-linux executable need to be verified before trusting it. The upstream `namespace` mode invokes `mount_cgroups` then `exec dockerd`.
3. **Stop path:** upstream `docker_stop()` loops over all `pidof containerd`; without confirming ownership, a separate containerd service could potentially be affected. Investigate actual EX4100 process trees first. Upstream `docker_cleanup()` runs `/usr/sbin/cgroupfs-umount` if installed, so inspect its presence/behavior before WD disable, reinstall or uninstall.
4. **Memory:** on successful startup verify memory quota in cgroup as well as exposed dashboard value; ensure a failure to join memory cgroup does not silently leave unlimited daemon. Both implementations need real hardware checks.
5. **Existing Portainer:** with a container named `portainer`, upstream start script does not create another container; the running CE 2.45.5 `127.0.0.1:19443:9443` instance and `portainer_data` should remain. **Do not remove the container or volume to test this**.
6. **Networking:** successful localhost port publishing is not proof of protection against directly routed container-subnet packets while `iptable_raw` is missing.

## Safe validation plan (do not execute automatically)

**Stage A — Read-only preflight on current working installation.** Verify upstream package/build artifact actually corresponds to reviewed source. Record WD app build version and Docker/Portainer status, restart policy, volume, exact port mapping, host `/proc/mounts` cgroup lines, presence and supported flags of `unshare`, presence of `cgroupfs-umount`, and Docker/containerd process tree. Do not print private IPs, credentials or setup tokens in publication logs.

**Stage B — Preserve rollback.** Privately back up the `_docker` configuration and critical data (especially `portainer_data`) and record verified checksums/permissions. Ensure compatible restorable 29.10.2-4 WD app installation package is locally available before any replacement. Confirm the WD app reinstall sequence does not delete `_docker` or change the current cgroup mount in a damaging way. Keep pre-2.45.5 Portainer backup.

**Stage C — Upstream first launch, *only after* A+B.** Install a verified released upstream build, without manually unmounting host cgroups. Check `/tmp/debug_apkg`, successful daemon startup, `docker info` and standard mount layout inside namespace, `docker run --rm hello-world`, published TCP/HTTP port check, and Portainer CE 2.45.5 status. Since upstream automatically uses default Portainer publishing only when no existing container named `portainer` exists, retain that container.

**Stage D — Lifecycle.** Test WD UI Docker restart, Docker/containerd termination, volume persistence, Portainer auto-recovery, and full NAS reboot. Disable/enable or reinstall only after checking global stop/cleanup risks. Roll back promptly if daemon cannot start or any host cgroup is disturbed.

**Stage E — Report upstream.** Provide Paul concise, sanitized evidence: package version, architecture, Docker info driver/cgroup, `hello-world`, bridge published-port result, lifecycle results, and exact relevant log errors, without LAN IPs, MACs, setup tokens, passwords or sensitive host identifiers.

## Interim decision

**Keep the already functioning 29.10.2-4 fork installed.** Source comparison is positive, but no upstream binary or kernel behavior has been validated yet. No changes to the NAS or to the original developer's Nginx/Portainer general dashboard logic are part of this comparison.

## EX4100 read-only preflight results (2026-12-12 11:57 CET)

The owner ran a read-only NAS inspection while the **existing fork build remained installed**. Findings:

- No standalone `unshare` binary in PATH (shell reported `unshare: not found`).
- BusyBox applet list includes **`unshare`** and **`nsenter`**. Upstream's `unshare_command()` should therefore choose `busybox unshare` rather than fail outright. **Whether this BusyBox build accepts upstream's `--propagation slave` syntax is not yet demonstrated.**
- `/usr/sbin/cgroupfs-mount` and `/usr/sbin/cgroupfs-umount` exist as symlinks to WD firmware scripts under `/usr/local/modules/script/`. Their unmount effects need source inspection before switching to upstream, particularly if its cleanup acts from the WD host namespace.
- Host cgroup mount remains exactly the original combined `cpu,memory` hierarchy at `/sys/fs/cgroup`, indicating the fork's private namespace approach has preserved the host-visible mount after reboot.
- Only a fork-managed `dockerd`, Docker-managed `containerd`, and the Portainer container's runc shim were reported by the process search. This is a snapshot, not a proof that stopping all containerd PIDs is generally safe.
- Docker **29.10.2**, `native`, cgroup **v1**; Portainer CE **2.45.5**, `unless-stopped`, running.

**Next read-only check:** `busybox unshare --help` and the content of both WD cgroup mount/umount scripts (especially operations affecting `/sys/fs/cgroup`). No unshare command should be executed on the live host merely to probe support. Avoid modifying or unmounting any host cgroup and defer the upstream installation until cleanup safety and rollback are assessed.

**Privacy:** No user-specific LAN addresses, hostnames, MACs, full container IDs or raw SSH logs.

## EX4100 BusyBox and WD cgroup helper inspection (2026-12-12 11:59 CET)

The owner performed a **read-only** check of the actual EX4100 firmware tools.

**Confirmed:**
- BusyBox **1.30.1** contains `unshare` supporting **`-m,--mount[=FILE]`** and **`--propagation slave|shared|private|unchanged`**. This eliminates the prior syntactic uncertainty about upstream `busybox unshare -m --propagation slave`; execution/lifecycle remains untested.
- WD's `/usr/sbin/cgroupfs-mount` is a link to a firmware Bash script that skips mount setup if `/etc/fstab` configures cgroups; otherwise mounts tmpfs at `/sys/fs/cgroup` only if no mount there, then loops each enabled controller attempting separate hierarchy mounts. That logic does not account for the firmware's already shared `cpu,memory` hierarchy in a standard way.
- WD's `/usr/sbin/cgroupfs-umount` is a firmware shell script that loops `/sys/fs/cgroup/*` unmounting directories then **unconditionally attempts `umount /sys/fs/cgroup`**. Executing this on the live WD host namespace can disturb WD's original combined `cpu,memory` mount if the unmount is permitted. Prior EBUSY behavior is not a permanent guarantee.
- The observed host `/proc/mounts` still reports only `cgroup /sys/fs/cgroup cgroup rw,relatime,cpu,memory 0 0`. No test modified mounts.

**Source-specific safety concern:** In the inspected upstream `daemon.sh`, `docker_cleanup()` invokes `/usr/sbin/cgroupfs-umount` if executable, while the upstream `stop.sh` calls `daemon.sh shutdown` from the WD app context. On the EX4100 this cleanup could run on the **host namespace** and reach the original WD system mount. Independently, upstream `docker_setup()` attempts `mount_cgroups()` on the host first, which also tries unmounting the existing system cgroup if needed. The namespace fallback mitigates when the first unmount **fails**, but does not by itself guarantee that the host mount is never touched.

**Assessment:** BusyBox syntax compatibility is **PASS**; host cgroup safety during setup/shutdown is **NOT YET ACCEPTABLE for an unmodified upstream install**. Recommend asking Paul to explicitly avoid host cgroup unmount/cleanup on the EX4100 (or other firmware with root combined system cgroup mount), including on app stop/reinstall, and to ensure the actual Docker child controller accounting and namespace cleanup. Until then **retain working fork Docker 29.10.2-4** and Portainer CE 2.45.5. Do not execute WD `cgroupfs-umount` or manually unmount `/sys/fs/cgroup` on the host.

**Privacy:** This entry includes only generic system paths, command semantics, tool version and cgroup options. No network identifiers, credentials, device names, identifying IDs or private raw logs.

## Migration read-only inventory (2026-12-12 12:12 CET)

The current working fork installation was inspected without modifications:

- Docker client and server both **29.10.2**.
- The deployed standard `daemon.json` exists and has `containerd-snapshotter=true`, with **no** `storage-driver` override; the separate EX4100-specific `daemon.ex4100.json` specifies `storage-driver=native`. Upstream should be able to use the standard file, but *no upstream install has been executed*.
- Portainer CE **2.45.5** is **running**, restart `unless-stopped`, named volume `portainer_data` at `/data`, Docker socket bind, and HTTPS published on loopback only (`127.0.0.1:19443 -> container 9443`). Its current container must be preserved through any upgrade.
- Docker storage summary: **6 images** / **2 containers** (one running, one stopped) / **1 local volume**, no build cache. Reported image size approximately **1.201 GB**, container usage **296.6 MB**, volume **787.8 kB** (Docker's logical accounting, not necessarily physical reclaimable disk).
- A private **pre-Portainer-2.45.5** volume backup exists, **13.0 KiB**, from 11:18 CET. It is **not a current post-upgrade backup**. Make a separate fresh backup once a safe method is agreed; avoid publishing backup names or raw contents.
- Storage mounted at `/mnt/HD/HD_a2` has ample capacity.
- Host original cgroup mount is unchanged at `/sys/fs/cgroup` (`cpu,memory`); there is **no** remaining mount under `/run/docker-cgroups/`.
- **Risk gate unchanged:** upstream `docker_cleanup` still calls firmware `cgroupfs-umount` from the host namespace. No replacement installation should take place until the shutdown/setup mount safety question is resolved and a verified rollback APKG is locally available.

No host IP, hostname, private backup filename, SSH account, full container ID or internal network details are recorded here.

## Backup checkpoint confirmed on NAS (2026-12-12 12:24 CET)

The EX4100 owner ran a cold-backup procedure on the **existing working fork**, **not** an upstream installation. The standard `daemon.json` and EX4100-specific `daemon.ex4100.json` were copied privately. The Portainer CE 2.45.5 container was stopped successfully, its named `portainer_data` volume was archived with an ephemeral, offline `alpine:3.17` ARMv7 container, and Portainer was started successfully again.

Archive listing verification with `tar -tzf` **passed**; the newly created compressed backup was **32.3 KiB** and restricted to owner-only permissions (mode `0600`). After the backup, Portainer reported `Running=true` and restart policy `unless-stopped`. The prior pre-upgrade backup remains preserved.

**Limitations and remaining gates:** This is a verified readable archive, **not** a restore rehearsal. Confirm a locally available, integrity-checked rollback **29.10.2-4 APKG** and verify enough rollback configuration before installing an upstream build. Upstream's use of the WD firmware `cgroupfs-umount` remains an unresolved host-mount safety issue. Do not expose private backup contents, NAS IPs, SSH identities, passwords, or raw logs in GitHub.

**Next safe step:** read-only search for installed/previous `.apkg` packages on NAS and/or confirm a downloadable GitHub Actions artifact; record only the artifact name, source and digest (no personal storage paths). Do not reinstall or reboot yet.

## Rollback APKG inspection (2026-12-12 12:25 CET)

Read-only NAS check confirms the installed WD app metadata reports **Docker 29.10.2-4**; its `daemon.sh`, `start.sh`, `stop.sh`, and `ex4100-runtime.sh` exist. No matching Docker `.apkg` was found in the two NAS directories searched (depth-limited search); the original WD host cgroup mount remains intact.

A GitHub Actions **successful** build run was found for commit `ebd6918d850c4fa9a8f5e96aae8c5c048dc793f6`: run **48952654808**, artifact **`docker-WDMyCloudEX4100-bin`**, artifact ID **16607834487**, 83,956,934 bytes, expires **2026-12-19 08:51 UTC**. The build job's **Keep the packages (released on main; for testing on a NAS otherwise)** step was **skipped**. Thus this artifact is **not yet verified as a complete restorable APKG**; only the Docker BIN preview was retained. A packaged, locally stored rollback APKG must be generated and integrity-checked before switching the NAS to upstream. Do not equate a successful CI build with a verified installation package.

Next: inspect app packaging workflow, regenerate the exact 29.10.2-4 APKG from the proven source revision/appropriate packaging workflow, preserve privately off-GitHub ephemeral Actions artifact storage, and verify package contents, correct model/metadata, reproducible configuration, and SHA-256. Avoid publishing NAS hostname/IP or private backup paths.

**Do not install upstream yet.**

## Official upstream Docker 29.10.2-3 installed and first hardware test PASSED (2026-12-12 12:43 CET)

On the physical WD EX4100, the owner installed **Paul's official, unmodified BIN 29.10.2-3** over the validated fork (preexisting Portainer volume had already been backed up). The NAS did not reboot between this installation and the first test.

**Verified live results:**

| Check | Result |
| --- | --- |
| WD installed app metadata | `docker 29.10.2-3` |
| Docker Engine client/server | `29.10.2` / `29.10.2` |
| containerd / runc | `2.4.3` / `1.5.3` |
| Docker info storage driver | `native` |
| Docker info cgroup driver/version | `cgroupfs` / `1` |
| `docker run --rm --pull=never --platform linux/arm/v7 --network none hello-world` | `Hello from Docker!` / exit **0** |
| Existing Portainer CE 2.45.5 | Running; restart policy `unless-stopped` |
| Portainer port binding | Unchanged, NAS **loopback-only** HTTPS mapping to container TCP 9443 |
| Host cgroup mount | Still WD's original combined `cpu,memory` hierarchy at `/sys/fs/cgroup` |

**Relevant startup log evidence (redacted):**

```text
docker/daemon.sh Could not unmount /sys/fs/cgroup: umount: /sys/fs/cgroup: target is busy.
docker/daemon.sh Docker will mount the cgroups in its own mount namespace instead (the NAS's own mounts stay as they are)
docker/daemon.sh WARNING: no iptables raw table (iptable_raw module), so Docker runs without its direct access filtering
docker/daemon.sh Image storage: containerd with native (no overlay module: every image layer is a full copy)
docker/daemon.sh Starting dockerd in its own mount namespace (the cgroups at /sys/fs/cgroup can't be changed for it here)
docker/daemon.sh Mounted cgroups: cpuset cpuacct blkio freezer perf_event pids rdma debug cpu,memory devices
docker/daemon.sh Docker is running with PID: [redacted]
```

**Conclusion:** Upstream 29.10.2-3's EX4100 private-mount-namespace fallback and automatic native snapshotter selection work on real EX4100 hardware, Docker runs `hello-world`, and the existing Portainer container survives the update. The generic `hello-world` banner's suggestion that it pulled an image is not evidence of any pull: command explicitly contained `--pull=never`.

**Next gates:** A published-port HTTP probe using a 32-KiB-page-compatible ARMv7 image (the tested `alpine:3.17`, **not** Alpine 3.18+); deliberate Docker stop/start with host-cgroup preservation; full NAS reboot and Portainer persistence. The missing `iptable_raw` filtering remains an unresolved security risk. Avoid presenting a successful localhost port connection as proof of unrestricted LAN accessibility or of unpublished-port isolation.

**Privacy:** No LAN/server IP addresses, SSH identity, hostname, full container IDs, daemon configuration absolute owner-specific paths, or raw debug log provided here.
