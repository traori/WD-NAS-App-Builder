# EX4100 – upstream Docker 29.10.2-3 validation

Date: 2026-12-12 (CET). Hardware: WD My Cloud EX4100, WD OS5, ARMv7, Linux 4.14.22, 32 KiB memory pages.

Package: Paul Norman's **unmodified** Docker App 29.10.2-3; Docker Engine 29.10.2. Previous confirmed environment: containerd 2.4.3, runc 1.5.3, native storage, cgroupfs v1, app-managed private mount namespace fallback. Original WD host cgroup mounts preserved. Portainer CE 2.45.5 running with `unless-stopped` and HTTPS bound to localhost:19443.

## Test 1 – published HTTP port: PASS (12:48 CET)

Image: `alpine:3.17` / linux/arm/v7. Container name: `ex4100-http-test` (temporary).
- `docker run --pull=never -d --name ex4100-http-test --platform linux/arm/v7 --network bridge -p 127.0.0.1:18080:8080 alpine:3.17 ...`
- Initial attempt used `busybox httpd`, which is not present in the base Alpine 3.17 image: `httpd: applet not found`. This was a test-image issue; container removed.
- Retest installed `busybox-extras` **inside the disposable container** via `apk add --no-cache busybox-extras` and ran `/bin/busybox-extras httpd -f -p 8080 -h /www`, with `EX4100_HTTP_OK` in `/www/index.html`.
- `docker ps`: container `Up`; published mapping `127.0.0.1:18080->8080/tcp`.
- NAS-local `curl --noproxy '*' -i --retry 5 --retry-connrefused --retry-delay 2 --max-time 10 http://127.0.0.1:18080/` returned **HTTP/1.1 200 OK**, body **EX4100_HTTP_OK**, 15-byte response, date 2026-12-12 11:48:19 GMT.
- Initial `connection refused` happened while the service was starting/installing dependencies; retry succeeded. Container logs showed successful fetch of Alpine 3.17 ARMv7 package indexes and installation of busybox-extras 1.35.0-r31.
- `docker rm -f ex4100-http-test` succeeded. Portainer remained `Up 10 minutes`, with `127.0.0.1:19443->9443/tcp`; no change to its volume or restart policy.

### Boundaries

This confirms working bridge networking, host-side published localhost TCP port and HTTP response **on the NAS**, plus container DNS/HTTPS egress used for package installation. It does **not** demonstrate LAN client reachability or security of unpublished container ports. `DOCKER_INSECURE_NO_IPTABLES_RAW` / absence of ARM iptable_raw kernel support remains a security concern. Do not equate localhost host binding with verified isolation against direct container-IP access.

No Docker app settings, host cgroup mounts, Portainer volumes, or firmware settings were modified in this test. Only disposable container state changed.

## Test 2 – official daemon stop/start and cgroup safety: PASS (12:50 CET)

Preflight code inspection of installed `/mnt/HD/HD_a2/Nas_Prog/docker/daemon.sh` confirmed:
- `docker_start()` uses `unshare -m --propagation slave ... daemon.sh namespace` where host cgroup cannot be replaced.
- `docker_stop()` signals dockerd directly (not `docker stop`), waits for its exit and for Docker's own containerd; this is designed to preserve `unless-stopped` behavior.
- `docker_cleanup()` no longer invokes WD `cgroupfs-umount`; comment says cgroups are left mounted.

**Actual observed run** (official script `sh "$SCRIPT" stop` followed by `sh "$SCRIPT" start`):
- Before stop: Portainer running for 13 minutes; host PID 1 mount namespace `mnt:[4026531840]`; WD original mount `cgroup /sys/fs/cgroup cgroup rw,relatime,cpu,memory 0 0`.
- Stop exit code **0**; Docker socket no longer responded; no dockerd or containerd PIDs were listed. WD's original host cgroup mount remained present and unchanged.
- Start exit code **0**; `docker info` returned `Version=29.10.2 Storage=native Cgroup=cgroupfs CgroupVersion=1`.
- After start: dockerd PID **11393** and managed containerd PID **11461** both had mount namespace `mnt:[4026532256]`, different from host `mnt:[4026531840]`. Same namespace identifier was observed before restart, but this alone does not establish namespace object persistence; only process isolation after restart is proven.
- Portainer restarted without manual intervention: `State=running`, `Up 6 seconds`, published mapping `127.0.0.1:19443->9443/tcp`. An older, separately named `portainer-before-2455` container remained stopped (`Exited (2)` around 2 hours earlier) and was not modified.
- After start: WD host cgroup remained `cgroup /sys/fs/cgroup cgroup rw,relatime,cpu,memory 0 0`.
- Overall SSH command exit code: **0**.

**Conclusion:** Normal official daemon stop/start and Portainer's `unless-stopped` restart have been successfully validated once, while preserving the original WD mount in the host view. This does **not** substitute for a full NAS reboot, prove security isolation, or guarantee absence of all kernel-cgroup side effects.

## Test 3 – full NAS reboot and unattended startup: PASS (13:01 CET)

The operator initiated a normal, complete WD OS5 NAS restart without any manual Docker repair/start commands afterwards. At **2026-12-12 13:01:02 CET**, SSH checks reported:
- NAS uptime **5 minutes**, confirming a recent reboot.
- `docker info`: `Version=29.10.2 Storage=native Cgroup=cgroupfs CgroupVersion=1`.
- Portainer: `State=running Restart=unless-stopped`; `docker ps -a` showed `Up 2 minutes` and preserved localhost HTTPS published port `127.0.0.1:19443->9443/tcp`.
- Old unrelated container `portainer-before-2455` remained stopped and was not changed.
- Host PID 1 namespace `mnt:[4026531840]`; new dockerd PID **7681** and containerd PID **7840** both in private namespace `mnt:[4026532256]`.
- Host cgroup mount still `cgroup /sys/fs/cgroup cgroup rw,relatime,cpu,memory 0 0`.
- SSH test exit code **0**.

**Conclusion:** Unmodified upstream Docker application 29.10.2-3 autostarts after a full reboot on EX4100, recreates the private mount namespace while preserving the original WD host mount, and auto-restores Portainer through its `unless-stopped` policy. This is one successful reboot test, not yet a long-term reliability or network-isolation guarantee.

## Test 4.1 – official Nginx app installation and baseline: PASS (13:09 CET)

Pauls Nginx App **1.30.9** was installed through the WD app store. Read-only SSH inspection at **2026-12-12 13:09:20 CET**:
- Nginx master PID 22499 and two workers PID 22500/22501 running as `nobody`.
- Listening sockets: `0.0.0.0:443` (Nginx HTTPS), `:::80` and `:::8543` (WD web UI), and `127.0.0.1:19443` (Portainer HTTPS).
- `sh /mnt/HD/HD_a2/Nas_Prog/nginx/nginx_ctl.sh test` returned `syntax is ok` and `test is successful`.
- Portainer remained Up (11 minutes), mapped `127.0.0.1:19443->9443/tcp`.
- Only `/mnt/HD/HD_a2/Nas_Prog/_nginx/sites/00-app-start.conf` was found among top-level site `*.conf` files.
- SSH test exit code **0**.

**Conclusion:** Nginx installs and starts alongside existing Docker/Portainer without a visible port conflict; HTTPS listener and syntax test pass. **Not yet proven:** Portainer proxy/site integration, certificate trust, hostname DNS resolution, browser access, and direct-container-network isolation. The missing dedicated site file is not proof of an Nginx bug; website configuration may be pending. Per upstream README, management is via WD dashboard Apps → Nginx → Configuration and the app is intended for LAN use only; do not forward port 443 externally.

## Remaining checks

1. **DONE:** HTTP port published and verified with HTTP 200 on NAS loopback.
2. **DONE:** Official Docker stop/start; host cgroup mount retained; Portainer auto-start after daemon restart.
3. **DONE:** Full NAS reboot, unattended Docker app startup, and Portainer auto-start.
4. **DONE:** Nginx 1.30.9 installed, running on 443, config syntax valid, existing WD and Portainer ports unaffected.
5. **OPEN:** Nginx Portainer reverse proxy, DNS and TLS configuration, and LAN-facing access checks.
6. **OPEN:** Network isolation/ARM iptable_raw caveat.
7. **OPEN:** Report sanitized upstream validation results to Paul after review.
