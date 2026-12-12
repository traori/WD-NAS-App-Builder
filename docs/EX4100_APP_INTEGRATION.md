# EX4100 Docker 29.10.2 WD App integration (experimental)

> **Validated hardware status (2026-12-12, 10:10 CET):** The GitHub-built **Docker 29.10.2-4** package was installed on the EX4100 and passed actual NAS app auto-start, offline ARMv7 `hello-world` (exit 0), clean stop, repeat app start, full WD OS5 reboot, automatic Docker startup and **another offline `hello-world` after reboot** (exit 0). The earlier sections below preserve the chronological engineering diary and include warnings that were accurate *before* installation. See the [current authoritative hardware validation report](EX4100_DOCKER_29_10_2_HARDWARE_VALIDATION.md). **Bridge networking/security and shutdown with running containers remain untested.**

The EX4100 needs an **isolated mount namespace**, because the firmware's `cpu,memory` cgroup-v1 mount is directly at `/sys/fs/cgroup`. The 2026-12-12 09:05 proof of concept ran ARMv7 hello-world with a private namespace, the standard combined cgroup-v1 layout, and Docker's **native** snapshotter. See [diagnostics](EX4100_DOCKER_29_DIAGNOSTICS.md).

## Design constraints

- **Never** unmount or remount `/sys/fs/cgroup` in the host mount namespace. Unshare mount namespace first; set all mount propagation private; only then unmount the inherited mounts.
- The prototype `apps/docker/ex4100-runtime.sh` isolates the mount operations and holds a keeper process. Do **not** install or activate it on a live NAS until the namespace-keeper and stop-process tests are reviewed and verified.
- Keep existing data under `_docker`; do not clear containerd metadata or reinstall Docker to test.
- A native snapshotter override must be explicit, not inferred from absence of overlayfs.
- Docker's default direct-access rules are unavailable without `iptable_raw`. With `DOCKER_INSECURE_NO_IPTABLES_RAW=1`, treat bridge networking and published ports as unsafe for production until tested and protected separately. Use `--network none` for the first functional tests.
- The EX4100 namespace is a **mount** namespace, not a network namespace or separate kernel cgroup hierarchy; cgroup controller state remains shared.

## Integration blockers before activating WD app startup

1. Confirm BusyBox supports `unshare -m` and `nsenter -t PID -m -- command` on this firmware; otherwise use a verified compatible invocation.
2. Ensure the namespace keeper PID is stable and bound to the exact expected executable; avoid stale-PID reuse and verify namespace identity.
3. Ensure dockerd and all containerd/shim/container processes have exited before releasing the keeper. Do not use global `pidof containerd` to kill unrelated processes.
4. App `start.sh`, `stop.sh`, dashboard restart, and memory-setting paths must all delegate to the namespace controller, not call `daemon.sh` directly from the host.
5. The management API uses `/sys/fs/cgroup/memory/docker` from the host and needs a namespace-aware, safe read of memory quota and usage.
6. Ensure namespace launch failure never proceeds to the official `daemon.sh` host mount path.
7. Native snapshotter needs an EX4100-specific persistent config, leaving other WD models unchanged. A package upgrade must preserve the existing `_docker` data.
8. Validate repeated stop/start, unexpected child exit, and restart/reboot on real hardware before calling this production ready.

## Non-destructive NAS inspection

Run the following over SSH and share the output. It does **not** change mounts, data, or processes.

```sh
echo '=== BusyBox and namespace support ==='
busybox | head -n 3
busybox --list | grep -E '^(unshare|nsenter|sleep)$'
echo '=== Model and cgroups ==='
cat /usr/local/modules/files/model
grep 'cgroup' /proc/self/mounts
echo '=== Docker processes ==='
ps | grep -E '[d]ockerd|[c]ontainerd|[r]unc'
echo '=== Active driver configuration ==='
cat /mnt/HD/HD_a2/Nas_Prog/docker/daemon.json
echo '=== Docker state ==='
/mnt/HD/HD_a2/Nas_Prog/docker/daemon.sh status
```

Status: source prototype documented in branch; no production package or automatic WD app activation has been tested. Stop here until the inspection and process-model audit are complete.


## Hardware inspection result — 2026-12-12 09:09:20 CET

The NAS owner ran the read-only inspection over SSH, exit code 0:

- Model `WDMyCloudEX4100`, ARMv7, kernel `4.14.22-armada-18.09.3`.
- BusyBox 1.30.1 reports applets `unshare`, `nsenter`, `sleep` (exact options not yet validated).
- Host namespace and PID 1 both `mnt:[4026531840]`.
- Host mounts preserved: `cpu,memory` at `/sys/fs/cgroup`, devices at `/run/docker-cgroups/devices`.
- No dockerd, containerd or runc processes were shown.
- Installed `daemon.json` already contains both `"containerd-snapshotter": true` and `"storage-driver": "native"`.
- Persistent `_docker` directory exists; existing data untouched.

**Review finding:** the initial prototype's keeper `exec busybox sleep ...` does not retain an `ex4100-keeper` command-line marker; the current `keeper_pid` identity check therefore cannot validate it. Do not execute or package the prototype until fixed and tested. Another hazard is that the current daemon stop scans all containerd processes; it must not kill unrelated services. Continue with read-only BusyBox command-syntax and available process/mount identity checks before any WD app activation.

## BusyBox option verification — 2026-12-12 09:10:09 CET

Read-only NAS SSH output confirms BusyBox **1.30.1** at `/bin/busybox` supports:

- `unshare -m` and `--propagation private`
- `nsenter -t PID -m`
- `sleep`

PID 1 and the SSH shell both still show `mnt:[4026531840]`. The prototype keeper identity check has been adjusted to use a recorded mount namespace identity and BusyBox sleep argv (not the vanished `ex4100-keeper` argv after `exec`). This is **code review only**, not a runtime test. There is still no approval to activate it.

### Next test (safe, no remount and no daemon)

```sh
echo "=== NSENTER READ-ONLY TEST ==="
busybox nsenter -t 1 -m /bin/sh -c 'readlink /proc/self/ns/mnt; grep cgroup /proc/self/mounts'
echo "=== PRIVATE UNSHARE READ-ONLY TEST ==="
busybox unshare -m --propagation private /bin/sh -c 'echo "child namespace:"; readlink /proc/self/ns/mnt; echo "child cgroup mounts:"; grep cgroup /proc/self/mounts'
echo "=== ORIGINAL HOST NAMESPACE ==="
readlink /proc/self/ns/mnt
grep cgroup /proc/self/mounts
```

The `unshare` invocation creates a short-lived mount namespace; `--propagation private` changes propagation **within that private namespace only**. No cgroup unmount, tmpfs mount, Docker daemon or persistent data change is performed.

## Namespace test — 2026-12-12 09:11:19 CET

The owner verified `busybox unshare -m --propagation private /bin/sh -c ...` returns **exit 0** with isolated namespace `mnt:[4026532257]`; the host remains `mnt:[4026531840]` and its cgroup mounts are unchanged. This validates private namespace creation but not daemon lifecycle or container networking.

The initial `busybox nsenter -t 1 -m /bin/sh -c ...` returned **`nsenter: invalid option -- 'c'` (exit 1)**. BusyBox 1.30.1 accepts an optional FILE immediately after `-m`, so the executable can be parsed as that FILE. The integration prototype has been changed to `nsenter -t PID -m -- COMMAND ...`. This syntax must be verified on the device before runtime activation.

### Next read-only test

```sh
echo "=== NSENTER OPTIONS SEPARATOR ==="
busybox nsenter -t 1 -m -- /bin/sh -c 'echo "nsenter entered:"; readlink /proc/self/ns/mnt; grep cgroup /proc/self/mounts'
echo "NSENTER Exit-Code: $?"
echo "=== HOST ==="
readlink /proc/self/ns/mnt
grep cgroup /proc/self/mounts
```

## BusyBox nsenter verified — 2026-12-12 09:12:00 CET

The owner repeated the read-only namespace-entry test using the corrected explicit argument separator:

```sh
busybox nsenter -t 1 -m -- /bin/sh -c 'readlink /proc/self/ns/mnt; grep cgroup /proc/self/mounts'
```

**Exit code 0**. Both the entered PID-1 namespace and the original SSH shell reported `mnt:[4026531840]`; the inherited WD cgroup mounts stayed intact:

```text
cgroup /sys/fs/cgroup cgroup rw,relatime,cpu,memory 0 0
cgroup /run/docker-cgroups/devices cgroup rw,relatime,devices 0 0
```

The `--` separator is confirmed necessary for the tested BusyBox invocation. Together with the previous successful private `unshare` test, this validates the required **namespace utilities and syntax**, but does not validate keeper lifecycle, Docker start/stop or reboot behavior. Prototype is still **not approved for live execution**.

## Namespace keeper lifecycle validation — 2026-12-12 09:12:31 CET

An isolated, short-lived test was performed on the NAS without changing cgroup mounts or starting Docker.

- Host namespace: `mnt:[4026531840]`.
- `busybox unshare -m --propagation private /bin/sleep 30 &` created background process **PID 7360** in namespace `mnt:[4026532257]`.
- `busybox nsenter -t 7360 -m -- /bin/sh -c ...` succeeded (**exit 0**) and reported namespace `mnt:[4026532257]`.
- The test terminated and waited for the background process, then returned to the host namespace `mnt:[4026531840]`.
- Host cgroup mounts remained unchanged before/after: combined `cpu,memory` at `/sys/fs/cgroup`, devices at `/run/docker-cgroups/devices`.
- Outer SSH script exit code **0**.

**Scope:** validates basic mount namespace keeper creation, entry and cleanup. Does not verify Docker daemon, containerd/shim lifecycle, mount cleanup under running containers, WD app boot/restart, or network security. Do not activate `ex4100-runtime.sh` yet. Before deployment, verify the implementation's PID/namespace identity assumptions, ensure the app's global containerd kill loop cannot touch unrelated processes, and wire WD start/stop/dashboard consistently.

## BusyBox keeper process identity — 2026-12-12 09:13:06 CET

A second short-lived, mount-only namespace test confirmed:

- PID `8812`; `/proc/8812/cmdline` exactly `/bin/busybox sleep 30 ` (NULs translated to spaces).
- `/proc/8812/comm` = `busybox`.
- Mount namespace `mnt:[4026532257]`; process state sleeping, parent PID 8810.
- The process was stopped, reaped and the SSH command returned exit 0.
- Host namespace remained `mnt:[4026531840]`.

The prototype's keeper comparison accepts the observed `/bin/busybox sleep <duration>` command-line form. Source code now exports `EX4100_PRIVATE_NS=1` for operations entered with `nsenter`, and `daemon.sh` uses that flag to restrict Docker daemon and managed containerd PID selection to its own mount namespace; an unverified containerd command line is skipped instead of being killed. **These source modifications have not yet been executed as a combined Docker lifecycle test on the NAS.**

Still to do: validate shell syntax/mocked PID selection, ensure daemon stop and cleanup account for shims/containers, prevent keeper PID reuse robustly, wire WD start/stop/management paths, and verify reboot behavior. No production package is ready.

## Offline WD App package workflow

The EX4100 is on an isolated LAN without internet access. **Do not try to download GitHub source files or Docker images from the NAS.** Instead build on GitHub Actions, download the completed WD OS5 `.bin` on an internet-connected PC, and transfer/install over the LAN using the WD OS5 manual app installation interface.

The existing `.github/workflows/build-test-release.yml` supports a Docker preview for pull requests and manual `workflow_dispatch` builds. In preview build mode, the `docker-WDMyCloudEX4100-bin` GitHub Actions artifact contains the EX4100 package at `dist/docker/docker_*_WDMyCloudEX4100.bin`. It is an artifact ZIP: **extract the actual `.bin` before using the WD app installer**. The workflow retains it for seven days.

Workflow via browser: GitHub repository -> Actions -> `build-test-release` -> Run workflow -> branch `fix/ex4100-cgroup-v1` -> Apps `docker` -> Run workflow -> successful build -> Artifacts `docker-WDMyCloudEX4100-bin`. This is a package delivery path, not evidence that the current namespace prototype is production-ready.

**Safety gates:** The source has not yet wired the EX4100 runtime into WD start/stop and management paths; its lifecycle implementation also still requires tests. **Do not install this experimental package over working 29.10.2 yet.** Before future upgrade, back up the installed `daemon.json` (which already has `storage-driver: native`), retain `_docker` including volumes and metadata, and keep the `skip_portainer` commissioning marker so that network-facing Portainer is not auto-created. An offline NAS also needs container images preloaded via `docker save` on an internet-connected compatible machine plus `docker load` on the NAS when Docker runs; the WD app `.bin` does not automatically include arbitrary Docker images.

## Docker 29.10.2 baseline — 2026-12-12

The fork now targets `apps/docker/apkg.rc` version **29.10.2-4 (experimental EX4100 packaging revision)** rather than 29.10.1-3. The existing build helper derives Docker's upstream version by removing the numeric packaging suffix, so it will fetch official Docker **29.10.2** static ARMv7/armhf binaries. The NAS already has an official 29.10.2 installation with a confirmed local `hello-world` run under the corrected private namespace; no downgrade or clean installation is necessary.

**Do not install this branch package yet.** The app's WD start/stop hooks do not invoke the namespace controller, and the prototype is not yet a tested/reliable lifecycle integration. The existing installed `daemon.json` already contains `"storage-driver": "native"`, but the repository's `apps/docker/daemon.json` does not yet include it. Preserve Docker metadata and volumes under `_docker`. Next development steps are model-specific config, safe app lifecycle wiring, testing, then a GitHub Actions `.bin` for offline deployment.

## EX4100 app integration source landed (experimental, 2026-12-12)

On branch `fix/ex4100-cgroup-v1` the packaging now contains these changes:

- `start.sh` detects `WDMyCloudEX4100`, invokes `ex4100-runtime.sh start`, and **fails closed** if namespace launch fails. It does not enter the previous direct `daemon.sh` host path.
- `stop.sh` detects EX4100 and delegates shutdown to the namespace controller, again without host fallback.
- `daemon.sh` refuses to run on EX4100 without the controller marker and an actual non-host mount namespace containing devices and memory cgroups. Other WD models keep their existing behavior.
- `daemon.ex4100.json` explicitly enables the containerd image store and `native` storage driver, matching the owner's successful manual Docker 29.10.2 test.
- `manage/api.php` reads Docker cgroup memory limits through `ex4100-runtime.sh enter` and applies changes via `ex4100-runtime.sh memory`. Dashboard restart already invokes app start/stop hooks.
- Portainer automatic creation/start from `start.sh` is disabled on EX4100 during offline commissioning. **Previously configured containers may still have Docker restart policies.**
- The GitHub Actions preview workflow checks `sh -n` on all changed scripts, EX4100 JSON syntax and PHP syntax (when PHP is present) before building the preview EX4100 BIN.

**Status: code integration committed, NOT tested on hardware and NOT yet approved for installation.** The private keeper and cgroup remount lifecycle requires a real NAS test, as do Docker 29.10.2 start, isolated `hello-world --network none`, stop, repeated boot and safe shutdown. Source-level shell checks and an Actions build do not establish host safety. Production WD app upgrade and persistent data migration must not proceed before validating update behavior and backup/recovery steps. The NAS has no internet access; deliver package via a connected Windows PC and WD's LAN interface.

The previous report of a failed NAS wget is therefore expected in this environment; the intended download endpoint is the **connected PC**, never the NAS.

## EX4100 installed package and hardware acceptance tests — 2026-12-12

The owner installed GitHub-built WD app **Docker 29.10.2-4** (preview build from this branch) directly over the existing installation, keeping `_docker` data.

### Confirmed on real hardware

- At **09:58**, WD app install/start succeeded automatically: keeper PID 9062, dockerd PID 9273, containerd PID 9301. Docker info: 29.10.2, native storage, cgroupfs, cgroup v1. Host namespace `mnt:[4026531840]`; keeper namespace `mnt:[4026532257]`; host cgroup mounts preserved.
- At **09:59**, offline `docker run --rm --pull=never --network none --platform linux/arm/v7 hello-world` returned exit **0**, reporting "Hello from Docker!". The image was already present and **no pull** occurred.
- At **10:00**, `/bin/sh docker/stop.sh docker` returned exit **0**. Docker daemon, managed containerd and keeper exited; keeper state files were removed. The host cgroup mounts were preserved.
- At **10:01–10:02**, `/bin/sh docker/start.sh docker` returned exit **0**, created new keeper PID 18239, dockerd PID 18363 and containerd PID 18383; Docker info was correct and the same offline `hello-world` test returned exit **0**.
- The NAS then underwent a normal WD OS5 reboot. At **10:08**, uptime reported three minutes and Docker had **automatically started on boot**: keeper PID 7131, dockerd PID 7758, containerd PID 7779. Docker info: version 29.10.2, native storage, cgroupfs, cgroup v1, exit **0**. Host `mnt:[4026531840]`, keeper `mnt:[4026532256]`.
- After reboot, the host only listed its firmware combined `cpu,memory` cgroup mount at `/sys/fs/cgroup`, not the pre-reboot `/run/docker-cgroups/devices` mount. Docker boot nevertheless succeeded with an internal devices controller. No host cgroup replacement was observed.
- Auto-creation/start of Portainer was deliberately skipped.

### Remaining limitations

- The post-reboot `hello-world` container execution has not yet been rerun; check it offline.
- Shutdown with running/restarting containers, repeated concurrent app transitions, stale PID handling, and full dashboard memory behavior remain unverified.
- Lack of `iptable_raw` triggers `DOCKER_INSECURE_NO_IPTABLES_RAW`: do **not** treat Docker bridge networking or unpublished container ports as secure.
- There were repeated `ex4100-runtime ERROR: Docker namespace not active` messages during periodic management checks while Docker was intentionally stopped. Reduce this log noise in a later revision, not this accepted test package.
- Optional kernel module `exportfs` failed to load; Docker ran successfully nonetheless.
