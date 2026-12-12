# WD My Cloud EX4100 (OS5): Docker 29.10.x diagnosis

**Updated:** 2026-12-12 09:05 Europe/Berlin  
**Status:** PROOF OF CONCEPT SUCCESS — ARMv7 hello-world executed with exit code 0 on Docker 29.10.2. Production startup, reboot and network safety remain unverified.  
**Related:** [Fork issue #2](https://github.com/traori/WD-NAS-App-Builder/issues/2) · [Upstream issue #113](https://github.com/paul-norman/WD-NAS-App-Builder/issues/113) · [Experimental PR #1](https://github.com/traori/WD-NAS-App-Builder/pull/1)

> Real tests on a WD My Cloud EX4100, executed by the NAS owner using SSH, with ChatGPT assistance in generating commands and interpreting logs. This document distinguishes tested results from hypotheses. **Do not treat the experiments as a production-ready solution.**

## 1. Environment

| Property | Value |
|---|---|
| NAS | WD My Cloud EX4100, WD OS5 |
| WD OS5 firmware | **5.33.103** (reported by device owner; firmware build string not independently cross-checked against `/etc/version` yet) |
| CPU/RAM | ARMv7, 2 CPU cores, ~2 GiB RAM |
| Kernel | 4.14.22-armada-18.09.3 |
| Docker Engine | 29.10.1 (initial fork tests); 29.10.2 (official upstream package installed over it on Dec 12) |
| containerd | 2.4.2 (29.10.1); 2.4.3 (29.10.2) |
| runc | 1.5.3 (initial tests; not reverified after upgrade) |
| cgroups | v1, combined cpu,memory hierarchy |
| Persistent Docker root | /mnt/HD/HD_a2/Nas_Prog/_docker |
| Installed Docker app | /mnt/HD/HD_a2/Nas_Prog/docker |
| App log | /tmp/debug_apkg |
| Dockerd log | /mnt/HD/HD_a2/Nas_Prog/_docker/docker.log |
| Managed containerd config | /var/run/docker/containerd/containerd.toml |

ARMv7 hello-world successfully ran at 09:05. No full uninstall or database removal was reported.

## 2. Firmware cgroup layout

WD mounts the shared CPU/memory hierarchy **directly** at /sys/fs/cgroup (rather than in subfolders):

~~~text
cgroup /sys/fs/cgroup cgroup rw,relatime,cpu,memory 0 0
~~~

Initially, the devices controller was enabled but unmounted. A troubleshooting mount added it at /run/docker-cgroups/devices. Host mountinfo later showed:

~~~text
20 17 0:17 / /sys/fs/cgroup rw,relatime - cgroup cgroup rw,cpu,memory
36 15 0:24 / /run/docker-cgroups/devices rw,relatime - cgroup cgroup rw,devices
/proc/self/cgroup:
46:devices:/
1:cpu,memory:/
~~~

The host cgroup root contains system processes including PID 1; host and SSH session used mount namespace mnt:[4026531840]. No cgroup subdirectories were visible in the later test. **Never unmount /sys/fs/cgroup in the host mount namespace during debugging.**

## 3. Docker 29.10.1 experimental progression (Dec 11)

1. Initial dockerd failure: **Devices cgroup isn't mounted**.
2. Mounting devices at /run/docker-cgroups/devices allowed daemon startup, but hello-world returned **runc create failed: mountpoint for devices not found**.
3. Also mounting devices at /sys/fs/cgroup/devices changed the error to **mkdir /sys/fs/devices: operation not permitted**.
4. EX4100 overlayfs snapshot failed with **no such device**. Explicitly configuring containerd snapshotter with "storage-driver": "native" made docker info report native (io.containerd.snapshotter.v1).
5. First private mount namespace attempt *covered* the existing /sys/fs/cgroup with tmpfs, leaving the original mount visible underneath in mountinfo; hello-world failed:

~~~text
runc create failed: unable to apply cgroup configuration:
failed to write <pid>: open /sys/fs/cgroup/cgroup/docker/<container-id>/cgroup.procs:
no such file or directory
~~~

In that test dockerd used namespace mnt:[4026532257], and /proc/<dockerd pid>/cgroup included 1:cpu,memory:/docker.

[Paul Norman explained the runc path discovery issue in issue #2](https://github.com/traori/WD-NAS-App-Builder/issues/2#issuecomment-7631016142): simply covering the firmware's top-level cgroup mount is insufficient; the original mount remains in mountinfo.

## 4. Official Docker 29.10.2 installation: setup fails (Dec 12 07:21)

The **upstream** 29.10.2 package was installed over the earlier version. Docker client reported 29.10.2 but no daemon/socket. The official daemon.sh setup's mount_cgroups() attempts to unmount /sys/fs/cgroup in the original host namespace and fails:

~~~text
2026-12-12 07:21:04 docker/daemon.sh Setting up cgroup
2026-12-12 07:21:04 docker/daemon.sh Unmounting the cgroup hierarchy at /sys/fs/cgroup (it is mounted again below, in its own folder)
2026-12-12 07:21:04 docker/daemon.sh ERROR: could not unmount /sys/fs/cgroup
2026-12-12 07:21:04 docker/daemon.sh Starting Docker
2026-12-12 07:21:04 docker/daemon.sh Docker is not yet setup
2026-12-12 07:21:04 docker/daemon.sh Docker is not setup! Run docker/daemon.sh setup
~~~

The exact OS reason for the **host-namespace** unmount failure was not captured. The official app notes no EX4100-specific overlay or iptable_raw kernel modules are built. Its installed daemon.json (as observed after upgrade) contains containerd-snapshotter=true, userland-proxy=false, json-file logs, but does **not** explicitly set native storage-driver.

## 5. Confirmed: isolated unmount works (Dec 12 08:43)

A private mount namespace was created by BusyBox unshare. The following succeeded **inside the namespace**:

~~~sh
busybox unshare -m sh -c '
  mount --make-rprivate / || exit 1
  umount /sys/fs/cgroup
  echo "unmount status: $?"
  grep cgroup /proc/self/mounts
'
~~~

Result: **umount exit code 0**. Outside the namespace, the original /sys/fs/cgroup mount was unchanged and visible. This proves an isolated unmount is possible; it **does not** prove Docker can run containers or all daemon side effects are isolated.

## 6. Confirmed: standard layout can be built in private namespace (08:44)

After private propagation and unmounting WD's root cgroup, the test executed:

~~~sh
mount -t tmpfs -o mode=0755 tmpfs /sys/fs/cgroup
mkdir -p /sys/fs/cgroup/cpu,memory /sys/fs/cgroup/devices
mount -t cgroup -o cpu,memory cgroup /sys/fs/cgroup/cpu,memory
mount -t cgroup -o devices cgroup /sys/fs/cgroup/devices
ln -s cpu,memory /sys/fs/cgroup/cpu
ln -s cpu,memory /sys/fs/cgroup/memory
~~~

Inside the namespace, the result was:

~~~text
tmpfs /sys/fs/cgroup tmpfs rw,relatime,mode=755 0 0
cgroup /sys/fs/cgroup/cpu,memory cgroup rw,relatime,cpu,memory 0 0
cgroup /sys/fs/cgroup/devices cgroup rw,relatime,devices 0 0
cpu -> cpu,memory
memory -> cpu,memory
memory.limit_in_bytes at hierarchy root: 70368744144896
devices.list: a *:* rwm
~~~

Outside, WD's original mounts were preserved. Root memory.limit_in_bytes is effectively unlimited; the Docker child cgroup limit is a separate setting.

## 7. Official dockerd starts further in corrected private namespace (08:45)

The test additionally unmounted the old /run/docker-cgroups/devices **inside its test namespace**, then rebuilt the proper hierarchy and ran the installed official daemon.sh start. The shell's set -e exited before docker info / hello-world, because the daemon later exited.

App log:

~~~text
08:45:33 Docker is setup
08:45:33 Total RAM: 2084096 KB
08:45:33 Creating /sys/fs/cgroup/memory/docker
08:45:33 Docker quota: 687751 KB (33%)
08:45:33 Set memory quota for docker: 704249856
08:45:33 WARNING: no iptables raw table (iptable_raw module), so Docker runs without its direct access filtering
08:45:33 Image storage: containerd with native (no overlay module: every image layer is a full copy)
08:45:33 Starting dockerd
08:45:49 Docker exited during startup
~~~

Managed containerd 2.4.3 spawned, but Docker daemon reported:

~~~text
2026-12-12T08:45:44 level=warning msg="waiting for response from boltdb open" plugin=bolt
2026-12-12T08:45:49 level=info msg="Daemon shutdown complete" error="failed to start containerd: timeout waiting for containerd to start"
failed to start containerd: timeout waiting for containerd to start
~~~

**Interpretation:** Correct cgroup mounting is sufficient to let official dockerd 29.10.2 proceed to managed containerd startup; the latter times out during metadata opening. The cause (locks, metadata, runtime configuration, timing, filesystem or other factors) is **not proven**. No runc/container run has been tested with this corrected layout because the daemon did not become ready.

## 8. Metadata and independent containerd checks (08:48–08:52)

Observed:

- Filesystem /dev/md1 at /mnt/HD/HD_a2 is ext4, with approximately 37.7 TB free at inspection.
- No active dockerd or containerd when checked after the failed start.
- RAM ~2 GiB total; free/available resources were not obviously exhausted.
- Persistent metadata:
  - containerd/daemon/io.containerd.metadata.v1.bolt/meta.db: 2 MiB.
  - containerd/daemon/io.containerd.snapshotter.v1.native/metadata.db: 512 KiB.
  - containerd/daemon/io.containerd.snapshotter.v1.overlayfs/metadata.db: 512 KiB.
- Read-only dd of the 2 MiB meta.db succeeded: **2097152 bytes in 0.028123 seconds (71.1 MB/s)**. Read speed does *not* prove BoltDB logical integrity or absence of blocking locks.

Docker's managed containerd config at /var/run/docker/containerd/containerd.toml specified version=2, root at persistent containerd/daemon, state at /var/run/docker/containerd/daemon, disabled CRI plugins, and GRPC socket at /var/run/docker/containerd/containerd.sock.

A *separate* containerd 2.4.3 process was tested against a fresh root, fresh state and separate Unix socket, using **default configuration** (thus **not exactly the same config** as Docker-managed containerd):

~~~sh
TEST="/mnt/HD/HD_a2/Nas_Prog/_docker/containerd-test-$$"
STATE="/run/containerd-test-$$"
mkdir -p "$TEST/root" "$STATE"
containerd --root "$TEST/root" --state "$STATE" \
  --address "$STATE/containerd.sock" --log-level debug \
  > "$TEST/containerd.log" 2>&1 &
PID=$!
sleep 25
kill "$PID"
wait "$PID" 2>/dev/null
~~~

It succeeded:

~~~text
2026-12-12T08:51:24.731437657+01:00 level=info msg="containerd successfully booted in 0.639146s"
2026-12-12T08:51:49.066154832+01:00 level=debug msg="received signal" signal=terminated
~~~

This proves containerd itself can start on the EX4100 with fresh data; it does not isolate a single root cause for the Docker-managed startup timeout.

**Temporary test directory:** /mnt/HD/HD_a2/Nas_Prog/_docker/containerd-test-5153 (removal not reported).

At 08:53 a shell attempted to **execute** the metadata .db path, causing \`Permission denied\` and exit code 126. That is a shell command error, **not** evidence that reading the database is forbidden or that the file is corrupt. Do not chmod, delete or run database files.


## 8a. Follow-up: copied existing BoltDB opens successfully (08:57)

A separate test copied **only the original 2 MiB meta.db** into a new test root, used its own state directory/socket, and supplied a configuration with the same disabled CRI plugin list as Docker's managed containerd.

Result:

~~~text
=== PROZESSSTATUS ===
ERGEBNIS: containerd läuft
2026-12-12T08:57:22.883124385+01:00 level=info msg="containerd successfully booted in 0.046980s"
~~~

**Interpretation:** A standalone copy of the metadata DB does **not** reproduce the 15-second managed-containerd timeout. The original DB being inherently unreadable/corrupt is less likely. This test did not use all of the original containerd data and was not in the Docker-created memory-limited cgroup, so a full-data / matched-environment comparison remains necessary.

A subsequent \`docker run\` returned \`Cannot connect to the Docker daemon at unix:///var/run/docker.sock\`; this is expected because the standalone containerd test was stopped and **dockerd was not running**. No container execution result was obtained.

**Next scheduled manual diagnostic (not yet run):** Copy the **entire** \`_docker/containerd/daemon\` directory into a dedicated test root and start containerd with the same disabled plugins and separate state/socket; compare with the single-file copy. Preserve the originals. 


## 8b. Follow-up: entire copied containerd data also boots (08:58)

The entire persistent \`_docker/containerd/daemon\` directory was copied to an isolated test root (test folder \`_docker/containerd-fulltest-15951\`, measured 2.0 MiB). containerd 2.4.3 was launched with a dedicated state directory, independent GRPC/debug sockets and Docker's disabled CRI-plugin list.

~~~text
2026-12-12T08:58:55.191764500+01:00 level=info msg="containerd successfully booted in 0.658093s"
2026-12-12T08:59:02.507610536+01:00 level=debug msg="received signal" signal=terminated
~~~

This is a **successful full-data-copy comparison**, so the original data content alone does not reproduce the Docker-managed startup timeout. Caveat: containerd ran in the normal host mount environment with independent state/socket; it was **not run under dockerd's cgroup namespace and 33% memory quota**. Also \`failed to invoke pidfd_open: function not implemented\` occurred during this successful start, so is not a startup-blocking error here.

Next isolate the effect of Docker's private mount namespace layout, then its memory cgroup and process lifecycle. Keep all production Docker data and the live WD mount structure intact.


## 8c. Follow-up: copied-data containerd boots in corrected cgroup mount namespace (08:59)

Inside \`busybox unshare -m sh -c '...'\` with \`mount --make-rprivate /\`, the test unmounted the firmware cpu/memory and temporary devices mounts in the private namespace, mounted a tmpfs root, cpu,memory and devices v1 hierarchies under normal subdirectories, and symlinked cpu/memory. It ran the full-data-copy containerd configuration at \`_docker/containerd-fulltest-15951/config.toml\`, **without** an explicit memory quota.

~~~text
=== PROZESSSTATUS ===
ERGEBNIS: containerd läuft
2026-12-12T08:59:58.743595180+01:00 level=info msg="containerd successfully booted in 0.038612s"
=== WD-ORIGINALMOUNTS ===
cgroup /sys/fs/cgroup cgroup rw,relatime,cpu,memory 0 0
cgroup /run/docker-cgroups/devices cgroup rw,relatime,devices 0 0
~~~

This confirms **the corrected private cgroup mount layout by itself does not reproduce the managed containerd startup timeout**, and WD's mount layout survived this test. The next comparison is the app's ~33% memory cgroup and Docker's managed launch/socket paths. No successful container run yet.


## 8d. Follow-up: copied-data containerd boots inside 33% memory cgroup (09:00)

In a private mount namespace, a temporary combined cpu/memory cgroup was created at \`/sys/fs/cgroup/memory/ex4100-cdtest-<pid>\`. Its memory.limit_in_bytes was set to **704249856 bytes**, the same quota reported by the official Docker app. A shell joined that cgroup by writing its PID to cgroup.procs, and exec'd containerd 2.4.3 with the fully copied test data and isolated socket/configuration.

~~~text
=== SPEICHERLIMIT ===
704249856
=== PROZESSSTATUS ===
ERGEBNIS: containerd läuft
2026-12-12T09:00:52.368313677+01:00 level=info msg="containerd successfully booted in 0.039420s"
=== CGROUP AUFRAEUMEN ===
=== WD-ORIGINALMOUNTS ===
cgroup /sys/fs/cgroup cgroup rw,relatime,cpu,memory 0 0
cgroup /run/docker-cgroups/devices cgroup rw,relatime,devices 0 0
~~~

**Interpretation:** The 33% limit alone is insufficient to reproduce the managed-containerd timeout. The test cgroup was removed, and the host mounts were confirmed intact. This is not a Docker container-execution success.

**Next hypothesis to test, not yet proven:** A file lock or other original-path-specific contention on \`_docker/containerd/daemon/io.containerd.metadata.v1.bolt/meta.db\` might explain why the original managed process waits for BoltDB while independently copied data starts quickly. Check \`/proc/locks\` and open file descriptors before considering any modifications to production metadata.


## 8e. Follow-up: no idle lock on original metadata file (09:02)

At 09:02, the original \`meta.db\` had inode \`9797690\` on the NAS's ext4 filesystem. A read-only /proc/locks scan did **not** show a lock matching this inode; \`fuser\` produced no output; neither dockerd nor containerd was running. Other locks existed but none on the tested DB inode.

**Conclusion:** No lock on that file was observed **at rest**; this neither proves nor excludes transient lock contention *during* managed containerd startup. No metadata was changed.


## 8f. Breakthrough: official Docker 29.10.2 daemon starts successfully (09:02–09:03)

A second trial of **official** \`docker/daemon.sh start\`, in the isolated mount namespace with the corrected cgroup-v1 hierarchy and a 25-second \`/proc/locks\` monitor, returned **exit code 0**. Docker successfully initialized, bound its socket and was then deliberately stopped with \`daemon.sh stop\`. Thus the daemon is **not running now** and hello-world still has not been tested.

~~~text
=== DOCKER STARTEN ===
Docker-Start-Exit-Code: 0

2026-12-12T09:03:01.887087137+01:00 level=info msg="Daemon has completed initialization"
2026-12-12T09:03:01.887408481+01:00 level=info msg="API listen on /var/run/docker.sock"

2026-12-12T09:03:01.413271461+01:00 level=info msg="Docker daemon" commit=d47b472 containerd-snapshotter=true storage-driver=overlayfs version=29.10.2
~~~

During seconds 1–24, process **22387** (containerd itself) held an advisory write \`FLOCK\` on original \`meta.db\` inode **9797690**. This is **normal database ownership/locking by the active containerd**, not a competing foreign-process lock or evidence of corruption.

**Critical newly confirmed config problem:** Despite the app log saying "Image storage: containerd with native", the effective Docker storage driver in the daemon's own log was **overlayfs**. The WD kernel has no usable overlayfs module (previous tests: "no such device"), so using \`native\` explicitly should be tested before container execution. Docker 29 defaults its containerd image store to overlayfs. The official 29.10.2 installed \`daemon.json\` had no \`storage-driver\` override. Always back up the file before a configuration experiment. Verify effective driver with \`docker info\` in the same running namespace. Do **not** claim native is active merely from the app's human-readable log.

Other observed startup warnings: missing ip6tables nat table, absent nft binary, missing OS release text and cpuset/blkio capabilities, no \`iptable_raw\` (sets \`DOCKER_INSECURE_NO_IPTABLES_RAW\`; insecure direct-access filtering). Since the daemon initialized, these were not startup blockers **in this test**. Carefully review network security before exposing containers.

Mount structure after namespace exit remained WD's original:

~~~text
cgroup /sys/fs/cgroup cgroup rw,relatime,cpu,memory 0 0
cgroup /run/docker-cgroups/devices cgroup rw,relatime,devices 0 0
~~~

**Earlier containerd timeout is intermittent or environment-dependent; its exact cause is still unknown.** Successful retry does not prove it cannot recur. **Next:** Explicit native snapshotter setting; repeat official daemon start inside private mount namespace; check \`docker info\`; then test a local ARMv7 hello-world image with \`--network none\` and no automatic pull if available. A successful daemon/API start is not yet a successful container execution.


## 8g. First SUCCESSFUL Docker container (09:05, December 12, 2026)

**Confirmed: Docker Engine 29.10.2 runs ARMv7 containers on the EX4100 in a private mount namespace.** The NAS owner backed up and updated \`/mnt/HD/HD_a2/Nas_Prog/docker/daemon.json\` to explicitly include \`"storage-driver": "native"\`, retaining \`"features": {"containerd-snapshotter": true}\`, userland-proxy=false, and json-file log rotation.

The test used \`busybox unshare -m\`, \`mount --make-rprivate /\`, unmounted WD's /sys/fs/cgroup and /run/docker-cgroups/devices **inside the private namespace only**, and remounted tmpfs at /sys/fs/cgroup plus standard combined cpu,memory and devices v1 controllers with cpu/memory symlinks. The unmodified official Docker app daemon.sh started the daemon in this prepared environment. Docker reported:

~~~text
Server Version: 29.10.2
Storage Driver: native
Cgroup Driver: cgroupfs
Cgroup Version: 1
IMAGE                ID             DISK USAGE   CONTENT SIZE
hello-world:latest   8c1bdbe92e92       22.4kB         10.2kB
~~~

**Actual command:**

~~~sh
docker run --rm --pull=never --network none --platform linux/arm/v7 hello-world
~~~

**Output:**

~~~text
Hello from Docker!
This message shows that your installation appears to be working correctly.
=== HELLO-WORLD EXIT-CODE: 0 ===
~~~

The hello-world *standard output* mentions pulling the image, but this test had \`--pull=never\` and the image was already present; no download was needed.

The Docker daemon log confirmed \`storage-driver=native\`, containerd shim startup and task deletion, and API readiness. The test stopped the official daemon with \`daemon.sh stop\`. The external WD host mounts remained:

~~~text
cgroup /sys/fs/cgroup cgroup rw,relatime,cpu,memory 0 0
cgroup /run/docker-cgroups/devices cgroup rw,relatime,devices 0 0
~~~

**Unresolved before production:** reproducible boot/restart/shutdown using a persistent private mount namespace, Docker cgroup lifecycle, safe cleanup, and bridge/network security. The \`DOCKER_INSECURE_NO_IPTABLES_RAW\` warning means Docker's normal direct-access filtering is disabled; \`--network none\` does not test bridge networking. Managed containerd previously timed out once, then worked in later trials: startup reliability needs more testing. The mount namespace isolates the view of mounts but does **not** isolate the shared underlying kernel cgroups or host networking. Do not mount/unmount the system's live cgroup path outside a private namespace.

## 9. Remaining tasks — not yet performed

1. Reproduce the managed containerd startup on a **copy** of the existing metadata with separate root/state/socket, while keeping the managed containerd configuration matched. Compare it to a clean root under the **same configuration**. Do not modify original metadata.
2. Identify whether metadata locks, state, plugin setup, mount effects or timeout cause the startup stall. Do not infer corruption solely from a timeout.
3. **DONE:** Docker 29.10.2 ran ARMv7 hello-world with --network none and exit code 0; production lifecycle validation is still open.
4. For packaging, consider an ARM-specific **opt-in** private mount namespace lifecycle for dockerd + child runtimes, preserving the original WD system mounts and ensuring cleanup.
5. **DONE in the test:** Explicit native storage-driver configured and verified; make this persistent for the app.
6. Verify container networking security before production use: no iptable_raw on EX4100 means Docker's direct-access filtering is disabled; unpublished container ports may be reachable.
7. Test restart/reboot behavior, safe cleanup and Portainer now that hello-world works.

## 10. Outcome checklist

- [x] Kernel supports required cgroup v1 CPU/memory and devices.
- [x] Private mount namespace and private propagation available.
- [x] WD's cgroup mount can be removed inside the test namespace while the host mount remains.
- [x] Standard combined CPU/memory, symlinks, and devices layout works in test namespace.
- [x] Official 29.10.2 daemon start recognizes cgroups and sets 33% child memory quota.
- [x] Dockerd spawns managed containerd 2.4.3.
- [x] Independent containerd 2.4.3 starts against clean data (0.639s).
- [ ] Docker-managed containerd starts reliably against Docker's real settings/data.
- [x] Docker daemon starts in namespace and reports native snapshotter.
- [x] ARMv7 hello-world container runs with exit code 0 (--pull=never --network none).
- [ ] Network isolation verified, including no iptable_raw.
- [ ] Boot/restart persistence and safe cleanup proven.
- [ ] Fully tested, production-suitable EX4100 package available.

## References

- [Fork issue #2](https://github.com/traori/WD-NAS-App-Builder/issues/2)
- [Paul Norman's explanation](https://github.com/traori/WD-NAS-App-Builder/issues/2#issuecomment-7631016142)
- [Upstream issue #113](https://github.com/paul-norman/WD-NAS-App-Builder/issues/113)
- [Experimental PR #1](https://github.com/traori/WD-NAS-App-Builder/pull/1)
- [Upstream Docker 29.10.2 release](https://github.com/paul-norman/WD-NAS-App-Builder/releases/tag/docker-v29.10.2)
