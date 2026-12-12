# EX4100 Docker 29.10.2-4 — staged feature re-enablement

**Baseline:** GitHub Actions build [48952654808](https://github.com/traori/WD-NAS-App-Builder/actions/runs/48952654808), commit `ebd6918d850c4fa9a8f5e96aae8c5c048dc793f6`. The app was installed and validated on real EX4100 hardware on 2026-12-12, including a full reboot and offline ARMv7 hello-world after reboot. See [hardware validation](EX4100_DOCKER_29_10_2_HARDWARE_VALIDATION.md).

**Rule:** Keep this exact installed build as a rollback/reference point. Make only one functional change per subsequent build; inspect on the NAS before testing mutations; preserve `_docker` and existing volumes. Do not remove the WD host cgroup mount. No NAS internet connectivity is required.

| Stage | Function | Current behavior | Acceptance criteria |
|---|---|---|---|
| 1 | WD Docker dashboard/status/memory | Dashboard code exists; uses `ex4100-runtime.sh enter` for cgroup memory, but was not validated on hardware | Admin page loads with correct engine/state; quota/usage match namespace cgroup files; no periodic errors while stopped |
| 2 | Memory configuration | Dashboard can write `_docker/memory_limit` and call `ex4100-runtime.sh memory` | Read, modify only with explicit consent and safe values, verify effective memory limit and recovery |
| 3 | Dashboard restart | The API calls WD `stop.sh` / `start.sh` | Repeatable restart, no duplicate keeper/daemon, host cgroups unchanged |
| 4 | Active-container shutdown and restart policies | Earlier stop test had **zero** running containers | Controlled shutdown and restart with a small, isolated local image; verify shim/containerd cleanup and persistence |
| 5 | Bridge/network isolation | `DOCKER_INSECURE_NO_IPTABLES_RAW=1`; untested | Audit packet/filter behavior and exposure first; do not assume unpublished ports are private |
| 6 | Portainer auto-start | EX4100 `start.sh` intentionally exits before original Portainer block | Only after networking/security checks, local ARM image availability, authenticated admin setup, explicit opt-in; do not automatically publish ports |

### First inspection — read-only, no BIN rebuild

Run as root using the existing local NAS SSH tool:

```sh
echo "=== DOCKER ENGINE ==="
docker info --format 'Version={{.ServerVersion}} Driver={{.Driver}} CgroupDriver={{.CgroupDriver}} CgroupVersion={{.CgroupVersion}}'
echo "=== CURRENT CONTAINERS ==="
docker ps -a --format '{{.Names}} | {{.Image}} | {{.Status}} | {{.Ports}}'
echo "=== LOCALLY AVAILABLE IMAGES ==="
docker image ls
echo "=== PORTAINER OPT-OUT ==="
ls -l /mnt/HD/HD_a2/Nas_Prog/_docker/skip_portainer 2>&1
echo "=== SAVED MEMORY SETTING ==="
cat /mnt/HD/HD_a2/Nas_Prog/_docker/memory_limit 2>/dev/null || echo "No custom setting (default is used)"
echo "=== MEMORY INSIDE PRIVATE NAMESPACE ==="
/bin/sh /mnt/HD/HD_a2/Nas_Prog/docker/ex4100-runtime.sh enter /bin/sh -c '
for name in memory.limit_in_bytes memory.usage_in_bytes memory.stat; do
  echo "FILE $name"
  if [ "$name" = memory.stat ]; then
    grep -E "^(total_inactive_file|inactive_file) " /sys/fs/cgroup/memory/docker/$name
  else
    cat "/sys/fs/cgroup/memory/docker/$name"
  fi
done'
echo "=== LATEST CONTROLLER ERRORS ==="
grep 'ex4100-runtime ERROR' /tmp/debug_apkg 2>/dev/null | tail -n 8
echo "=== END ==="
```

This first step is **read-only**, except that it queries the running Docker engine. Do not set limits, stop Docker, install containers, enable Portainer, or restart the NAS in this step.

### Safety notes

- The containerd snapshotter `native` is a deliberate compatibility setting. Switching to overlayfs is **not** a staged re-enable option on this kernel without a separately verified matching kernel module.
- Missing `iptable_raw` is a kernel capability gap, not simply a software toggle. Networking must be assessed before exposing a service.
- The `hello-world` image is available offline; the static image text about pulling is not evidence that the NAS downloaded it.
- A WD OS5 `.bin` build and Actions tests cannot substitute for real EX4100 checks. Capture actual test outputs and update this roadmap after each stage.

## Stage 1 — private cgroup memory read verified (2026-12-12 10:14 CET)

The owner ran the read-only inspection on the installed Docker 29.10.2-4 package:

```text
Version=29.10.2 Driver=native CgroupDriver=cgroupfs CgroupVersion=1
Containers: none
Images: hello-world:latest (8c1bdbe92e92)
skip_portainer: present
memory_limit setting: 33
Private namespace memory.limit_in_bytes: 704249856
Private namespace memory.usage_in_bytes: 178094080
Private namespace total_inactive_file: 133070848
Namespace read exit code: 0
Latest controller errors: none
```

Approximate memory usage excluding inactive file cache: **45,023,232 bytes (~42.9 MiB)**; limit **~671.6 MiB**. This confirms namespace access and expected cgroup values. It **does not yet validate the WD OS5 dashboard rendering or its API's memory parsing**. Next check the management page's displayed percentage, limit, usage and status without changing settings. Keep the 33% limit unchanged until that UI check is done.

## Stage 1 — WD OS5 dashboard presentation verified (2026-12-12)

The owner reported the following values from the actual WD OS5 Docker management page:

| Field | Display |
| --- | --- |
| Status | Running |
| Version | 29.10.2 |
| Image storage | containerd, native (every image layer is a full copy - uses much more disk space) |
| Kernel modules | overlay: not built for this model, iptable_raw: not built for this model |
| Memory | up to 0.7 GB of the NAS's 2.0 GB (33%) - containers use 0.0 GB, 1.2 GB free in the NAS |

**Result: PASS for read-only dashboard status, version, storage driver, kernel module and memory display.** The 0.0 GB container usage is consistent with the earlier ~42.9 MiB estimate rounded to one decimal place in GB, so does not by itself indicate a bug. The user's display confirms the dashboard is reading data without new namespace-controller errors.

**Next stage:** change the memory limit through the UI to a modestly higher available option (only with no containers running), verify the persisted percent and effective cgroup bytes, then restore 33%. The exact supported dropdown values should be read from the UI; do not assume 40% is offered.

## Stage 2 — live memory limit change verified (2026-12-12 10:17 CET)

The owner selected **50%** through the WD OS5 Docker management UI (from the previous 33%). The UI immediately reported:

```text
Status: Running
Version: 29.10.2
Image storage: containerd, native
Memory: up to 1.0 GB of the NAS's 2.0 GB (50%) - containers use 0.0 GB, 1.2 GB free in the NAS
```

The independent NAS SSH readback returned:

```text
_docker/memory_limit: 50
/sys/fs/cgroup/memory/docker/memory.limit_in_bytes: 1067057152
Docker: Version=29.10.2 Driver=native
Overall SSH exit code: 0
```

**Result: PASS for live dashboard memory setting -> persisted percent -> effective private cgroup memory limit.** No Docker/NAS restart was required. The only `failed` message found was an earlier `exportfs` module load warning from 10:07:57, unrelated to the 10:17 change.

**Next:** restore the baseline **33%** using the same UI and read back `memory_limit=33` plus `memory.limit_in_bytes=704249856`. Until confirmed, the live NAS is configured at 50%; this is a temporary test setting, not a new permanent default.

## Stage 2 — baseline memory limit restored (2026-12-12 10:17:50 CET)

After the successful live 50% test, the owner restored **33%** through the WD OS5 UI. The independent namespace readback confirmed:

```text
Saved _docker/memory_limit: 33
Effective memory.limit_in_bytes: 704249856
SSH exit code: 0
```

**Stage 2: COMPLETE / PASS.** Live memory-limit adjustment works in both directions. The original NAS memory allocation is restored. Next stage: exercise the **Restart Docker** button in the WD OS5 dashboard, initially with zero running containers. Check namespace process identity, daemon connectivity, memory quota, host mount integrity, and an offline local `hello-world` after restart. Do not combine with Portainer/network feature changes.

## Stage 3 — WD OS5 UI Restart button already exercised (owner clarification, 2026-12-12)

The owner explicitly clarified that the **Restart Docker button in the WD OS5 web management interface** had **already been used**. Do not instruct the owner to repeat the dashboard restart merely because the previous diagnostics were collected through SSH. Combined with the documented successful stop/start, reboot and container tests, **mark the dashboard restart UI action as exercised**.

**Evidence boundary:** This correction is based on the owner's direct confirmation; no separately captured before/after PID and namespace diagnostic specifically tagged to the button click is available. The previously documented successful daemon/namespace/container tests remain independently confirmed.

**Next stage:** test controlled shutdown of a running container and restart-policy recovery, using an already available offline image and only after checking that no important containers are running.

## Stage 4 — offline long-running container created (2026-12-12 10:22:29 CET)

Preparatory NAS inspection confirmed only `hello-world:latest` was installed, no existing containers, and BusyBox v1.30.1 located at `/bin/busybox` (445,756 bytes). An inspection of `/proc/<pid>/maps` confirmed BusyBox dynamically links to the WD host's glibc 2.31 loader and libraries including a module-provided libcrypt.

A minimal local ARMv7 root filesystem containing BusyBox, dynamic loader and the observed dependencies was packaged into a tar stream and imported **offline** as `ex4100-busybox:lifecycle`. Imported image digest:

```text
sha256:70fd1e661119d79d95836e8b20dc1645fe0d42b68c4689c8ada374fdf44b8948
```

The owner's actual output confirmed:

```text
EX4100 BusyBox funktioniert
Container ID: e8885b97f4714064fa6a2c5aaadddfc704aae285a298ed8a18033bf8053b5f02
Container: ex4100-lifecycle-test
Status=running Restart=unless-stopped Netzwerk=none
SSH exit code: 0
```

**Result: PASS for offline ARMv7 import, execution, and persistent running-container creation without networking.** **No app stop/restart with the running container has been attempted yet**; this is the next critical validation point. Do not remove the test container until recovery behavior has been observed.

**Code review note:** `daemon.sh` sends SIGTERM to `dockerd` and waits for Docker/containerd exit; `ex4100-runtime.sh shutdown` then refuses namespace keeper cleanup if *any* other processes remain in that mount namespace (including possible container shims). A failure here could leave Docker stopped and require careful log-based recovery. Collect process and mount-namespace details at each stage; do not kill processes or unmount host cgroups manually.

## Stage 4 — WD OS5 UI restart **with running container** passed (2026-12-12 10:24 CET)

The owner clicked the **Restart Docker** button in the WD OS5 dashboard with `ex4100-lifecycle-test` running. This container uses local `ex4100-busybox:lifecycle`, `--network none`, and `--restart unless-stopped`.

Observed actual app log sequence:

```text
10:23:57 docker/stop.sh EX4100: shutting down Docker within its private mount namespace
10:23:57 docker/daemon.sh Stopping Docker PID: 7758 (and its containers: e8885b97f471)
10:24:09 docker/daemon.sh Cleaning up Docker
10:24:09 docker/daemon.sh Leaving system cgroup mounts intact
10:24:11 docker/start.sh EX4100: starting Docker inside a private mount namespace
10:24:12 ex4100-runtime ERROR: Docker namespace not active
10:24:20 docker/daemon.sh Docker is running with PID: 11362
```

Independent post-restart inspection:

```text
Docker 29.10.2, driver native, info exit 0
Container: ex4100-lifecycle-test
Status=running Restart=unless-stopped RestartCount=0 Netzwerk=none
Same container ID: e8885b97f4714064fa6a2c5aaadddfc704aae285a298ed8a18033bf8053b5f02
Host namespace: mnt:[4026531840]
Keeper PID 11207: mnt:[4026532256]
dockerd PID 11362
containerd PID 11383
containerd-shim-runc-v2 PID 11661
Container busybox PID 11688
SSH exit code: 0
```

**Result: PASS.** WD dashboard restarts Docker while an active offline test container exists, the old daemon shuts it down, the namespace is re-established, and **the same container is running again afterwards** via `unless-stopped`. `RestartCount=0` does not negate this: the Docker daemon was restarted, rather than the container having an internal unexpected process crash. The single transient `Docker namespace not active` message during the startup transition did not prevent successful recovery.

**Next controlled test:** verify the same test container returns to `running` after a full NAS reboot, with restart policy retained; then remove the test container/image after confirming evidence and continue network-security planning. Do not treat Docker bridge networking as validated by a `--network none` test.

## Stage 4 — full NAS reboot with `unless-stopped` container PASSED (2026-12-12 10:30 CET)

The owner performed a normal WD OS5 reboot while `ex4100-lifecycle-test` remained configured with `--restart unless-stopped` and `--network none`. At 10:30:43–44 CET, NAS uptime was ~3 minutes. Actual SSH diagnostics:

```text
Docker: Version=29.10.2 Driver=native
ex4100-lifecycle-test: Status=running Restart=unless-stopped RestartCount=0
docker top: PID 8808 root /bin/busybox sleep 2147483647
Host mount namespace: mnt:[4026531840]
Keeper PID 7101: mnt:[4026532256]
10:29:58 Docker cgroup memory limit: 704249856 (33%)
10:30:09 Docker daemon started, PID 7729
SSH exit code: 0
```

**Result: PASS — full NAS reboot restarts Docker and the persistent test container automatically.** This completes the baseline running-container lifecycle checks for this single no-network ARMv7 test image. It does **not** validate bridge networking or the shutdown of more complex applications with mounted volumes.

**Next:** safely remove `ex4100-lifecycle-test` (which is still running) and, if no longer needed, its specially created `ex4100-busybox:lifecycle` image. Preserve unrelated containers/images and all `_docker` data. Then perform a network-security capability audit before considering Portainer.

## Stage 4 — test artifacts cleaned up successfully (2026-12-12 10:31:26 CET)

The owner stopped and removed the exact test container `ex4100-lifecycle-test` and removed image `ex4100-busybox:lifecycle`. Docker confirmed untagging/deletion of imported image `sha256:70fd1e661119d79d95836e8b20dc1645fe0d42b68c4689c8ada374fdf44b8948`.

The final state was **zero containers**, only existing `hello-world:latest` image (`8c1bdbe92e92`), Docker `29.10.2` / `native` still running, overall SSH exit code **0**.

**Stage 4: COMPLETE / PASS, cleanup confirmed.** Next stage is a read-only Docker networking and packet-filter capabilities audit; keep Portainer auto-start disabled and avoid starting networked containers before reviewing findings.

## Stage 5 — read-only IPv4 networking and iptables audit (2026-12-12 10:32:46 CET)

The owner provided these results from real EX4100 hardware, with **no container using the bridge**:

```text
Docker networks: bridge, host, none
Default bridge: 172.17.0.0/16 gateway 172.17.0.1
bond0: UP <NAS_LAN_IP>/<LAN_PREFIX>
docker0: DOWN 172.17.0.1/16
IPv4 ip_forward=1; bridge-nf-call-iptables=1
iptables v1.8.7 (legacy)
Filter policy: INPUT ACCEPT, FORWARD DROP, OUTPUT ACCEPT
DOCKER, DOCKER-BRIDGE, DOCKER-CT, DOCKER-FORWARD, DOCKER-INTERNAL, DOCKER-USER present
Filter includes FORWARD -> DOCKER-USER -> DOCKER-FORWARD and Docker bridge-specific rules
IPv4 NAT includes DOCKER PREROUTING/OUTPUT and MASQUERADE for 172.17.0.0/16
iptable_raw absent; iptables -t raw -S reports table does not exist
ip_tables, iptable_filter, iptable_nat, br_netfilter, bridge, nf_conntrack: loaded
veth absent from /proc/modules — may be built-in or not available; investigate before bridge testing
Docker log: ip6tables nat table absent, warning at every boot
DOCKER_INSECURE_NO_IPTABLES_RAW warning at every boot
SSH exit code: 0
```

**Interpretation:** Docker created its default IPv4 bridge network and firewall/NAT chains. `docker0 DOWN` without any attached bridge endpoints is not independently a failure. The **absence of the RAW table is confirmed**. Docker's standard pre-routing direct-access filter is not active. The presence of `FORWARD DROP` does **not** by itself guarantee that container IPs or unpublished ports are inaccessible through routing. **No network container/port reachability test has yet been performed.** Likewise, missing `veth` from `/proc/modules` alone does not distinguish an absent driver from a statically compiled driver.

Upstream references: [Docker with iptables](https://docs.docker.com/engine/network/firewall-iptables/), [Docker port publishing](https://docs.docker.com/engine/network/port-publishing/).

**Next:** inspect `/sys/module/veth`, kernel config if available, `/proc/net/dev`, IPv6 settings, default bridge options and `DOCKER-USER` counters in **read-only** mode. Before introducing a bridged container or changing packet filtering, define explicit LAN scope and rollback procedure; keep Portainer disabled.

## Stage 5b — bridge capability review (2026-12-12 10:35 CET)

Read-only EX4100 diagnostics: `/sys/module/veth` absent; kernel config not accessible; `docker0` exists but reports NO-CARRIER and DOWN with no bridge containers; default bridge IPv4 host binding is `0.0.0.0`, ICC and masquerading enabled, IPv6 disabled; DOCKER-USER has no custom rules. Bridge interface reports `nf_call_iptables=0` while the global sysctl previously returned `1`. None of these observations alone establish whether veth creation is possible or whether exposed ports are properly isolated. The RAW table is still absent and Docker sets `DOCKER_INSECURE_NO_IPTABLES_RAW`. Do not enable Portainer or assume bridge security.

Next functional test: run existing cached ARMv7 hello-world with `--pull=never --network bridge --rm`, no published ports. This is a short-lived network attachment test, not an isolation/security certification.

## Stage 5c — dual-LAN bond topology verified (2026-12-12 10:38 CET)

The EX4100 has two physical 1-Gbps Ethernet ports, both assigned to `bond0` in **fault-tolerance (active-backup)** mode (bonding driver v3.7.1, MII poll 500 ms). Read-only NAS diagnostics confirmed:

- `egiga0`: **ACTIVE**, link **UP**, **1000 Mbps full duplex**, master `bond0`, one historical link failure.
- `egiga1`: **BACKUP**, link **DOWN/NO-CARRIER**, still a member of `bond0`. It must **not** be treated as an unassigned Docker interface.
- `bond0`: link UP, `<NAS_LAN_IP>/<LAN_PREFIX>`, default gateway `<LAN_GATEWAY>`; `egiga0` active slave.
- `docker0`: `172.17.0.1/16`, `NO-CARRIER`, `linkdown` route because no bridge container is currently attached.
- IPv4 route: `172.17.0.0/16 dev docker0`; default `via <LAN_GATEWAY> dev bond0`.

**Consequence:** retain the WD OS5 `bond0` configuration throughout Docker testing; avoid changing, enslaving, or reassigning `egiga0` or `egiga1`. The bond provides failover, not aggregate 2-Gbps throughput. The still-pending Docker bridge container test should neither modify bond membership nor expose ports.

## Stage 5d — Docker default bridge endpoint creation PASSED (2026-12-12 10:39:21 CET)

The owner ran the cached ARMv7 image with:
```sh
/sbin/docker run --rm --pull=never --network bridge --platform linux/arm/v7 hello-world
```

Actual output: **Hello from Docker!**, **BRIDGE Exit-Code: 0**. Before the run `docker0` showed `DOWN`, `NO-CARRIER`; afterwards `docker0` showed `UP`. `/sys/module/veth` was still absent, but the Docker log explicitly recorded successful default-bridge endpoint join:

```text
10:39:23 sbJoin: gwep4 ''->'3ca3010501f5', gwep6 ''->'' ... net=bridge
10:39:23 received task-delete event ...
10:39:23 cleaning up dead shim ...
```

**Conclusion: PASS for creation of a default-bridge Docker network endpoint and running the offline hello-world image.** A missing `/sys/module/veth` directory does not indicate a practical inability to use bridge networking on this kernel. However hello-world performs no meaningful packet transmission and **does not verify outbound LAN routing, published-port reachability, unpublished-port isolation, or firewall security**. `DOCKER_INSECURE_NO_IPTABLES_RAW` remains a serious caveat.

**Next stage:** test packets over the bridge using a locally available/offline ARMv7 image without publishing any ports; first check whether an existing image contains suitable network clients, and inspect current bridge/network/firewall state. Do not change `bond0` or activate Portainer yet.

## Stage 5e — private-LAN IPv4 reachability over Docker bridge PASSED (2026-12-12 10:40 CET)

**Privacy-safe summary only:** The owner built a temporary ARMv7 BusyBox network-test image offline and executed two short-lived `--network bridge` containers. Both ICMP checks succeeded:

| Test | Packets | Packet loss | Exit code |
| --- | --- | --- | --- |
| Container to Docker bridge gateway | 2 sent / 2 received | 0% | 0 |
| Container to LAN gateway through existing WD bonding interface | 2 sent / 2 received | 0% | 0 |

Docker's default bridge network continued using its normal private subnet; the temporary image was subsequently deleted and the SSH command completed with exit code 0.

**Result: PASS for actual IPv4 packet transmission to the Docker bridge gateway and LAN gateway.** This demonstrates the basic bridge/veth data path and LAN routing on the EX4100, but **does not** validate outbound Internet connectivity, TCP port publishing, unpublished-port protection or safe Docker firewall isolation. The missing `iptable_raw` table and `DOCKER_INSECURE_NO_IPTABLES_RAW` warning remain unresolved. Keep Portainer autostart disabled until network exposure is reviewed.

### Documentation privacy policy

Public repo documentation must **not include the user's actual NAS IP address, gateway/router IP address, MAC addresses, device/user-specific hostnames, SSH account labels, secrets, access tokens, or unfiltered diagnostics**. Use placeholders such as `<NAS_LAN_IP>` and `<LAN_GATEWAY>`, summarize tests rather than pasting raw logs, and retain only general technical identifiers needed for reproducibility. Docker's default bridge subnet may be described generically, as it is a common Docker default rather than an identification of the owner's LAN.

Earlier entries in this roadmap that contained the NAS and gateway addresses were redacted as part of this update. No networking configuration on the NAS was changed.

## Stage 5 — safe TCP port-test prerequisite audit (2026-12-12 10:43:45 CET)

The owner ran a **read-only** preflight test. No container existed, and no TCP listener was present on proposed temporary NAS port 18080. The BusyBox applet search for `httpd`, `wget`, `nc` and `netstat` returned no matches: do **not** assume the installed BusyBox includes an HTTP server or netcat. Docker's default bridge still reported host_binding_ipv4 `0.0.0.0`, inter-container communication enabled and IP masquerading enabled. The Docker and DOCKER-USER filter chains existed, with no user rules. The two WD LAN interfaces remained configured in an active-backup bond, only the primary member physically connected.

**Next read-only check:** inventory existing Python/PHP/HTTP/TCP-server tooling and binary paths on the NAS to pick an offline test server; do not download an image or change firewall/bonding settings. Once available, test explicitly bound loopback-only host port (e.g. `127.0.0.1:18080`) with no unrelated NAS port exposure, then separately analyze network isolation implications of missing `iptable_raw`. Retain redaction of all user-specific LAN addresses and MACs from public GitHub docs.

## Stage 5f — local-only Docker published-port test PASSED (2026-12-12 10:48 CET)

A temporary offline ARMv7 Python 3.9 HTTP container `ex4100-porttest` was created with published TCP port explicitly bound to `127.0.0.1:18080` on the NAS, forwarding to container TCP 8080. Docker configuration remains `userland-proxy=false`; the NAS bond configuration and firewall were not manually altered.

The first immediate local curl after container startup failed with connection refused (curl exit code 7), but subsequent diagnostics after the container was ready confirmed:

```text
Container state: running
Python HTTP server process: running
Port binding: 8080/tcp -> 127.0.0.1:18080
NAS HTTP request to 127.0.0.1:18080: HTTP 200, curl exit code 0
NAS HTTP request directly to Docker container's internal IP:8080: HTTP 200, curl exit code 0
NAT rule: TCP port 18080 on 127.0.0.1/32 -> Docker container:8080
docker0 route_localnet: 1
all route_localnet: 0
```

The Python executable required a mounted module library directory and `LD_LIBRARY_PATH` to resolve `libexpat.so.1`; after setting it, the container ran successfully. The immediate first curl failure was consistent with a startup/readiness race, not demonstrated permanent bridge/NAT failure.

**Result: PASS for actual TCP HTTP service and NAS-local published-port NAT**, but **LAN-side access protection is NOT YET VERIFIED**. `route_localnet=1` on the Docker bridge, missing `iptable_raw` and an empty `DOCKER-USER` chain are important reasons not to infer safe isolation from the loopback binding alone. The test container is still running. Next check TCP port 18080 from a *separate LAN host* using the NAS's ordinary LAN address; expected result for a loopback-only binding is no connection. Keep the porttest container for this test and avoid exposing Portainer.

**Privacy:** This entry intentionally omits the owner's NAS/router IPs, MACs, full image/container IDs, SSH user names and raw logs.

## Stage 5g — LAN client cannot reach loopback-published TCP port (2026-12-12 10:49 CET)

The owner executed **Windows PowerShell** `Test-NetConnection` from a separate computer on the same LAN, targeting the NAS's normal LAN address and temporary published TCP port **18080**. **Privacy-safe results**:

```text
NAS host reachable by ICMP ping: True
TCP connect to NAS LAN address, port 18080: Failed
TcpTestSucceeded: False
```

The preceding NAS-local checks confirmed **HTTP 200** through `127.0.0.1:18080` and **HTTP 200** directly to the Docker container's internal port 8080. Docker published `127.0.0.1:18080 -> 8080/tcp` and its NAT chain contained a destination-address-specific loopback rule.

**Conclusion: PASS for ordinary access isolation of this loopback-published port from the tested separate LAN computer.** It does **not** establish resistance to directly routed container-subnet access, alternative interfaces, or unusual L2 paths; the `iptable_raw` kernel table is still absent and `DOCKER_INSECURE_NO_IPTABLES_RAW` remains enabled. Do not equate this with a general Docker network-security certification.

The temporary `ex4100-porttest` container and `ex4100-python:porttest` image were still present after the check. Remove only these named test objects once no further tests need them. Keep Portainer autostart disabled pending security review.

**Privacy:** This section deliberately omits all actual user-specific LAN IPs, PC names, MAC addresses and full object IDs.

## Stage 5h — direct container-subnet access attempt from LAN PC (2026-12-12)

The owner ran Windows `Test-NetConnection` against the temporary test container's **internal Docker IPv4 address** and TCP port **8080**. Result: **PingSucceeded=False**, ICMP timeout; **TcpTestSucceeded=False**, TCP connection failed. Previously, NAS-local access to the same container returned HTTP 200, while LAN-PC access through the NAS's loopback-published host port failed.

**Interpretation:** Neither of these two attempted connection paths from the tested LAN PC reached the temporary container. This is the expected outcome, **but it is not proof of Docker/firewall protection against explicitly routed packets**: the LAN PC may lack a route to the Docker subnet, and no attacker-equivalent forwarding path was tested. Missing `iptable_raw` remains unresolved; avoid claims that all container ports are secure or that Portainer is ready for unrestricted LAN publishing.

**Data minimization:** This section omits the NAS/router/PC IPs, individual hostnames, MACs, and full container identifiers. The Docker default internal subnet is an ordinary platform default rather than an identifying LAN address.

**Next:** remove the named temporary test container `ex4100-porttest` and image `ex4100-python:porttest`, ensuring no unrelated Docker objects are touched. Then assess Portainer in a separately controlled phase (image availability, supported ARM architecture, port-binding policy, authentication and Docker socket privileges).

## Stage 5i — HTTP port-test cleanup PASS (2026-12-12 10:52:39 CET)

The owner stopped and removed the named `ex4100-porttest` container and removed the temporary image `ex4100-python:porttest`, with successful deletion of its imported image. After cleanup: **zero Docker containers**, only the preexisting `hello-world:latest` image remains, and Docker 29.10.2 with `native` storage is running. Overall SSH exit code: **0**. No Portainer startup, bond configuration change, Docker app replacement or manual firewall change took place.

**Next stage: Portainer readiness.** The NAS has no usable Internet access. The original `start.sh` still auto-creates `portainer/portainer-ce:2.45.2` with `-p 9000:9000 -p 9443:9443` on other WD models, whereas EX4100 intentionally skips that block. Do **not** simply remove the skip: first confirm a locally available, architecture-compatible Portainer image and establish deliberate port-binding/authentication/security policy, considering missing `iptable_raw` and privileged Docker socket access. Prefer private loopback binding and a separately authenticated/protected access path if deployment is later approved. Preserve data volumes and do not assume the temporary CI artifact ZIP remains available indefinitely.

**Privacy:** No user-specific NAS/PC/router addresses, MACs or full container IDs are included in this entry.

## Stage 6a — Portainer preflight and NAS Internet connectivity confirmed (2026-12-12 10:56 CET)

NAS Docker Engine **29.10.2**, ARMv7l architecture, `native` storage driver. No preexisting Portainer image, container or Portainer data volume; root-owned Docker socket exists; `skip_portainer` remains present and port 9443 was not listening.

**Correction to earlier offline assumption:** The NAS **does have direct Internet connectivity**. NAS-side read-only checks confirmed external DNS lookup of the Docker registry with IPv4/IPv6 responses, GitHub HTTPS **200 OK**, and Docker registry HTTPS `/v2/` **401 Unauthorized**, which is the expected registry authentication challenge and confirms HTTPS connectivity. Any earlier project note suggesting the NAS is unable to access the Internet or requires offline Portainer transfer is **superseded by this verified evidence**. The optional GitHub Actions offline export workflow exists but is not needed for the planned direct Docker pull.

**Next test:** perform only an image pull with explicit `--platform linux/arm/v7` for `portainer/portainer-ce:2.45.2`, inspect reported architecture and variant, and confirm no container starts. Do not remove `skip_portainer` or expose ports until image and security assessment are complete. No credentials, LAN/PC/router IP addresses, MACs or raw logs have been included.

## Stage 6b — direct Docker Hub Portainer ARMv7 image pull PASS (2026-12-12 10:57:34 CET)

On the EX4100, `docker pull --platform linux/arm/v7 portainer/portainer-ce:2.45.2` succeeded (exit 0). Image inspection confirmed `OS=linux`, `Architecture=arm`, `Variant=v7`. The image was downloaded directly from Docker Hub over the confirmed NAS Internet connection; no offline artifact is required. Docker reported `DISK USAGE=586MB` and `CONTENT SIZE=42.9MB` for the image, consistent with the EX4100 native snapshotter overhead. Existing `hello-world:latest` image remains. There were **no containers** at the end of the image pull, so Portainer has not yet started or exposed ports.

**Next stage:** controlled first start of Portainer with named persistent `portainer_data` volume, required read/write Docker socket mount, **loopback-only** published HTTPS port and no HTTP 9000 mapping; keep app startup unchanged and `skip_portainer` in place. Check running status, local TLS response, setup timeout/token handling and memory usage before any LAN access plan. DOCKER_INSECURE_NO_IPTABLES_RAW security caveat persists.

No LAN/router addresses, device identifiers, full image digests or raw logs are included.

## Stage 6c — Portainer CE initial secure-loopback startup PASS (2026-12-12 11:01 CET)

The owner started `portainer/portainer-ce:2.45.2` (confirmed `linux/arm/v7`) as a **separate manually managed** container, `--restart no`, named `portainer`, with `--security-opt no-new-privileges:true`, Docker socket bound at `/var/run/docker.sock`, and persistent named volume `portainer_data:/data`. Only HTTPS was published via **`127.0.0.1:19443:9443`**, with no published HTTP port 9000 or reverse tunnel port 8000. The Docker status reported **Up**, and NAS-local `curl -k https://127.0.0.1:19443/` returned **HTTP 200**, overall test exit code **0**.

Portainer initialized `portainer.db`, generated a self-signed TLS certificate and created an initial setup token. The user-provided test log redacted its token; **never publish raw Portainer logs containing setup tokens**, private keys, or device-specific details. Portainer logs note listeners on ports 8000 and 9000 **inside the container**; they were not host-published. Do not mistake Docker's EXPOSE metadata for public port mappings.

The separate Portainer container has **not** been proven to manage the Docker engine yet; the initial admin account and local Docker endpoint should be tested over a Windows SSH tunnel to `127.0.0.1:19443`. Docker socket access grants extremely broad NAS-level privileges; ensure only an administrator can reach the interface. Keep WD app `start.sh` unchanged; EX4100 Portainer autostart remains disabled. No NAS-specific LAN addresses, account names, full container IDs or setup secrets appear here.

## Stage 6d — Portainer successfully manages local Docker engine (2026-12-12)

The owner completed Portainer's initial administrator setup through the **Windows SSH tunnel** to the NAS's loopback-only HTTPS published port. In the Portainer dashboard, the `local` environment successfully appeared as **Standalone 29.10.2**, connection URL `/var/run/docker.sock`. Dashboard resource counts: **0 stacks**, **1 running container, 0 stopped**, **2 images**, **1 volume**, **3 networks**. These figures are consistent with the previously verified live Portainer container, retained `hello-world` and Portainer images, Portainer data volume, and Docker's default bridge/host/none networks.

**Conclusion: PASS for Portainer web UI, local Docker API socket connectivity, and reading Docker resource inventory on actual ARMv7 hardware.** This does not yet test creating/removing containers through the Portainer UI. No external NAS-LAN port is published for Portainer.

Portainer UI announces **2.45.5 available** while **2.45.2** is installed. Proposed next step is first verify/pull the `linux/arm/v7` 2.45.5 image, then create a private **cold backup** of `portainer_data` while the Portainer container is stopped, and recreate the container with exactly the same loopback HTTPS mapping, Docker socket and named volume. Do not remove the volume, copy credentials into logs, or alter the WD app autostart during this change. Preserve potential rollback path, noting the database may be migrated by the newer version.

Privacy: exclude NAS/PC addresses, credentials, actual setup token and any full container IDs.

## Stage 6e — Portainer CE 2.45.5 ARMv7 image staged (2026-12-12 11:17 CET)

A direct `docker pull --platform linux/arm/v7 portainer/portainer-ce:2.45.5` on the NAS succeeded. Image inspection showed `OS=linux`, `Architecture=arm`, `Variant=v7`. Docker reports image disk usage **589 MB**, content size **43.1 MB**. The preexisting Portainer 2.45.2 container was still running, with the single HTTPS binding `127.0.0.1:19443->9443/tcp`; its `portainer_data` named volume exists using the local volume driver. No update, volume migration, or change to WD app autostart has occurred yet.

**Next stage:** stop the old container, save a private cold tar backup of the named volume, verify the archive, and only then recreate Portainer 2.45.5 with identical volume/socket/network bindings. Keep the 2.45.2 image for rollback; old data may not be backwards-compatible after newer-version migration. Backup contains credentials/configuration, must be root-only and must never be uploaded to a public GitHub repository.

Privacy: exclude user's LAN IPs, SSH names, complete image hashes and secrets.

## Stage 6f — Portainer 2.45.2 cold volume backup PASS (2026-12-12 11:18 CET)

The owner stopped the running `portainer` 2.45.2 container, archived all files in the local named volume `portainer_data` to a timestamped `tar.gz` file under the private NAS `_docker/portainer-backups` directory, verified archive readability with `tar -tzf`, and restarted the old Portainer container. The private file was **13.0 KiB**, root-owned with permission **0600**; SSH script exited **0** and Docker reported Portainer 2.45.2 running again with the same loopback HTTPS mapping. File system space was ample; no changes to the WD app or network.

**Backup caution:** An archive listing check confirms basic integrity, not a fully tested restore. Keep this archive **only on the private NAS**, not in public GitHub or diagnostics. If upgrading Portainer to 2.45.5, retain the previous image and preserve the original database volume for potential rollback, which may require restoring this exact pre-update backup after stopping the newer version. An old binary should not be used directly on a database already migrated by a new binary.

Next: controlled stop/recreate on 2.45.5 with `127.0.0.1:19443:9443`, socket bind and the same persistent `portainer_data`. Confirm HTTP 200, environment inventory, and version; keep EX4100 startup skip in WD app.

## Stage 6g — Portainer CE 2.45.5 upgrade and loopback HTTPS PASS (2026-12-12 11:19 CET)

After a private, verified, offline-of-process backup of `portainer_data`, the owner stopped the running 2.45.2 container, renamed it `portainer-before-2455`, and created a new `portainer` container using `portainer/portainer-ce:2.45.5` (pre-pulled and verified as linux/arm/v7). The new container reuses **the existing `portainer_data` named volume**, Docker socket, `--security-opt no-new-privileges:true`, `--restart no`, and only HTTPS port mapping `127.0.0.1:19443:9443`; ports 8000 and 9000 were not host-published.

Readiness checks: first NAS-local HTTPS probe gave HTTP 000 during startup, second gave **HTTP 200**. Docker reports the new container **running**, published port mapping exactly as intended, measured memory use **13.78 MiB** and CPU **0.00%** at the sampled instant; SSH command exit code **0**. The preserved old container was stopped and displayed `Exited (2)` (reason not yet investigated), with original 2.45.2 image intact. The tested backup remains available privately.

**Next checks:** verify that Portainer login and the local Docker 29.10.2 environment still work through the existing Windows SSH tunnel, inspect any 2.45.5 migration/startup errors if necessary, and decide a durable restart strategy that does not publish unrestricted LAN ports. Do not remove the backup, old container/image, or `skip_portainer` until migration and persistence/restart tests pass. Portainer database upgrades may require restore of the pre-upgrade backup before rollback to 2.45.2.

Privacy: exclude LAN addresses, account identities, private setup tokens and full container IDs.

## Stage 6h — Portainer 2.45.5 restart policy + service restart PASS (2026-12-12 11:22 CET)

On the EX4100, the owner verified the active `portainer` container uses image `portainer/portainer-ce:2.45.5`, HTTPS is published **only** on `127.0.0.1:19443`, and the local named volume `portainer_data` is present. The Docker restart policy changed from `no` to **`unless-stopped`** via `docker update --restart unless-stopped portainer`.

A deliberate `docker restart portainer` succeeded. HTTPS readiness returned **HTTP 000** on the first attempt during startup, then **HTTP 200** on the second attempt; Docker reports `portainer` **running**, restart policy `unless-stopped` and the loopback binding unchanged. The preserved `portainer-before-2455` container is stopped with exit code 2; no conclusion about that exit code has been established. The private root-readable-only pre-upgrade backup remains present (about 13 KiB). SSH script exit code **0**.

**Verified:** Portainer application survives a manual container restart and restart-policy setting is persisted. **Not yet verified:** auto-recovery after Docker daemon restart or a complete NAS reboot. The WD EX4100 app's `start.sh` still deliberately exits after starting the Docker namespace and does not install or manage Portainer; the original `skip_portainer` marker remains, so the existing Portainer's recovery depends on the Docker restart manager rather than a new WD-app startup path.

**Suggested next check:** safe full NAS reboot (or daemon restart first), followed by Docker 29.10.2 health, Portainer running status, `unless-stopped`, exact localhost HTTPS mapping, and local `curl` HTTP 200. Preserve the existing volume, backup, WD app and network configuration. Do not copy passwords, setup tokens, LAN addresses or full identifiers into GitHub.

## Stage 6i — automatic Portainer recovery after Docker service restart PASS (2026-12-12 11:24 CET)

After the owner pressed the WD Docker app's **Restart Docker** button, NAS SSH verification showed Docker Engine **29.10.2**, `native` storage, and the existing `portainer` CE **2.45.5** container automatically running (`Up 20 seconds`). The persisted restart policy remained **`unless-stopped`**, container state `Running=true`, HTTPS published only as **`127.0.0.1:19443 -> 9443/tcp`**, and NAS-local HTTPS probe returned **HTTP 200**. Script exit code **0**. The preserved `portainer-before-2455` container stayed stopped and was not restarted; original backup and data volume remain untouched.

**Conclusion:** PASS for Docker-daemon restart and automatic Portainer recovery through the Docker restart manager; no WD application source change or unrestricted LAN port publishing was required. **Not yet verified:** the same result after a full NAS power/OS reboot. Once validated, consider whether an EX4100-specific app-source adjustment is needed at all; Docker's `unless-stopped` policy may already provide appropriate startup, but image upgrade/first-install policy and dashboard status links remain distinct integration tasks.

Privacy: exclude LAN addresses, usernames, credentials, full container IDs and raw system logs.

## Stage 6j — Portainer default image pin updated in WD app source (2026-12-12)

The owner asked why 2.45.2 was used and requested adopting the tested 2.45.5. The version **2.45.2 had been hardcoded in `apps/docker/start.sh`** (upstream initial Portainer creation). This branch now pins **`portainer/portainer-ce:2.45.5`** instead. The owner has already successfully pulled/started CE 2.45.5 on actual linux/arm/v7 NAS hardware and confirmed HTTPS/daemon-restart recovery.

**Scope:** This commit changes the source pin only. It does NOT rebuild or install a WD application `.bin`, upgrade existing NAS containers, remove the EX4100 commissioning guard, or enable any ports. On EX4100, `start.sh` still deliberately returns after Docker namespace startup, leaving Portainer managed separately under `unless-stopped` with `127.0.0.1:19443:9443`. On other models, the legacy first-run publishing configuration (9000 and 9443 on all host interfaces) still exists; secure EX4100 autostart integration remains a separate task, not achieved merely by bumping the version.

Privacy: exclude identifiable LAN and account data.

## Stage 6k — full EX4100 NAS reboot + automatic Portainer recovery PASS (2026-12-12 11:36 CET)

The owner performed a **full NAS system reboot**, then ran an SSH health check. NAS uptime was 8 minutes at the check; Docker Engine reported **29.10.2**, `native` storage, **cgroup v1**. The preexisting Portainer CE **2.45.5** container was automatically running (`Running=true`; Docker status `Up 5 minutes`) with restart policy **`unless-stopped`**. Its HTTPS mapping remained **`127.0.0.1:19443 -> 9443/tcp`**, and NAS-local HTTPS probe returned **HTTP 200**. The local persistent `portainer_data` volume remained present. Diagnostic command exited **0**.

**Conclusion:** PASS on real EX4100 hardware for automatic Docker Engine startup through the WD app after full reboot, Docker restart-manager restoration of the existing Portainer container, preservation of loopback HTTPS mapping, and HTTPS endpoint readiness. It is not necessary to modify EX4100 `start.sh` solely to restore this preexisting container after reboot. Separate source decisions remain for first install, new app package builds, dashboard Portainer link/status and upgrade behavior. Missing `iptable_raw`/direct-routing isolation risk still remains.

Do not upload user LAN IPs, SSH usernames, identifying hardware details, credentials, setup tokens or raw log files into the public repo. Preserve the private pre-2.45.5 database backup and old image until upgrade/persistence confidence is sufficient.

## Stage 7a — Alpine 3.22 ARMv7 container DNS and HTTPS probes exit 139 (2026-12-12 12:05 CET)

The owner pulled `alpine:3.22` successfully using explicit `--platform linux/arm/v7`, then confirmed image inspection `OS=linux`, `Architecture=arm`, `Variant=v7`. Two temporary bridge-network containers were run with `--rm`; `nslookup registry-1.docker.io` and `wget -T 10 -q -O /dev/null https://example.com/` **both exited 139** with no normal program output. Exit 139 conventionally signals a process segmentation fault (SIGSEGV), but **the underlying cause is not yet demonstrated**. Do not mark the Docker bridge, DNS or HTTPS as independently broken based only on these failures: first distinguish an Alpine ARMv7 userspace execution problem from network-specific errors using simple network-free commands in the same image.

The successful Docker Hub pull happened on the NAS itself and does not prove outbound network connectivity from inside containers. Existing Portainer CE 2.45.5 continued running with `unless-stopped` and localhost-only HTTPS mapping; the old 2.45.2 container remained stopped. No persistent test container was left. SSH diagnostic exit 0 only because the shell script did not fail-fast after the nested exit-139 results.

**Next safe tests:** `docker run --rm --network none --platform linux/arm/v7 alpine:3.22 /bin/echo ...`, `/bin/sh -c 'echo ...'`, `/bin/busybox ...` and compare against a bridge-network echo. Record exit codes and Docker security options read-only. Avoid restarting Docker/Portainer or weakening seccomp without a reason. Do not post LAN IPs, SSH names, raw logs or full image/container IDs.

## Stage 7b — Alpine 3.22 crashes even with network disabled (2026-12-12 12:06 CET)

Read-only/temporary container commands on the existing stable EX4100 Docker app:

| Image platform | Network | Entrypoint / test | Exit |
| --- | --- | --- | --- |
| Alpine 3.22, linux/arm/v7 | none | /bin/echo | 139 |
| Alpine 3.22, linux/arm/v7 | none | /bin/sh -c echo | 139 |
| Alpine 3.22, linux/arm/v7 | none | /bin/busybox --help | 139 |
| Alpine 3.22, linux/arm/v7 | bridge | /bin/echo | 139 |

Docker info shows `SecurityOptions=["name=seccomp,profile=builtin"]`. Portainer CE 2.45.5 remains running with `unless-stopped` and stable localhost HTTPS mapping.

**Conclusion:** The previous Alpine DNS and HTTPS probes **cannot** diagnose network because basic Alpine processes consistently fail before doing any networking. Exit 139 conventionally means SIGSEGV. Possible causes (not confirmed): Alpine userspace/ELF loading incompatible with ARM kernel page-size / ABI, image-specific runtime/library fault, or another container runtime restriction. Similar Alpine 3.18+ SIGSEGV behavior has been reported on some **QNAP** ARM models with 32 KiB kernel pages (https://github.com/alpinelinux/docker-alpine/issues/342), but that is **not evidence** that this WD EX4100 has such a page size.

**Next diagnostics, no host changes:** check host `getconf PAGESIZE` or `getconf PAGE_SIZE` and `/proc/meminfo`; compare `alpine:3.17`, `alpine:3.18`, and 3.22 using `--network none` and simple echo before testing network; confirm fetched images are ARM/v7 and record exit codes. Keep default seccomp and no privileged execution. If all Alpine fail, collect container state/error and kernel fault hints without exposing private info. Do not claim Docker bridge is broken until actual network-capable userspace works. Older Alpine tags are for isolated diagnosis only, not for long-term apps.

## Stage 7c — Reproduced 32 KiB kernel page-size incompatibility across Alpine versions (2026-12-12 12:07 CET)

**Hardware evidence:** WD EX4100 Linux `4.14.22-armada-18.09.3` on 32-bit ARMv7. Host `getconf PAGESIZE` returned **32768 bytes (32 KiB)**.

**Docker ARMv7 image comparison, all using `--network none` and `/bin/echo`:**

| Image | Inspected platform | Result |
| --- | --- | --- |
| `alpine:3.17` | `linux/arm/v7` | Printed `ALPINE_OK`, exit **0** |
| `alpine:3.18` | `linux/arm/v7` | No output, exit **139** |
| `alpine:3.22` | `linux/arm/v7` | No output, exit **139** |

Portainer CE 2.45.5 remained running. Pulls from Docker Hub worked.

**Root-cause assessment:** Very strong evidence of the ARMv7 ELF load-alignment incompatibility with a 32 KiB page kernel, not a DNS or Docker-bridge failure. The **same exact Alpine 3.17 → 3.18 boundary with SIGSEGV on 32-KiB ARMv7 NAS kernels** is independently documented at https://github.com/alpinelinux/docker-alpine/issues/342 and discussed by musl developers at https://openwall.com/lists/musl/2024/01/16/1 . Exact ELF alignment of the WD test binaries has not been inspected; do not claim independent disassembly confirmation.

**Impact:** `linux/arm/v7` Docker-platform compatibility alone does not guarantee runnable applications on this NAS. New app validation must include kernel page-size requirements and actual smoke execution. Alpine 3.17 is EOL: use solely as a temporary controlled diagnostic baseline, not a recommendation for production services.

**Next safe diagnostic:** run existing `alpine:3.17` image under default seccomp and ordinary Docker bridge with `nslookup`, then `wget` HTTPS; explicitly retain process exit codes. Container runs ephemeral, no volume mounts, no privilege escalation or host port publishing. If successes, establishes outbound Docker DNS and HTTPS separate from 3.18+ loader faults.

**Privacy:** Only generic kernel/build, CPU, page size and software versions are stored; omit NAS hostname, local IP, SSH identity and raw container IDs.

## Stage 7d — Outbound Docker bridge DNS and HTTPS confirmed (2026-12-12 12:08 CET)

The EX4100 owner reran the outbound connectivity probes using the confirmed runnable `alpine:3.17` ARMv7 image, with unmodified Docker defaults and ephemeral `--rm` containers.

| Test | Result |
| --- | --- |
| `alpine:3.17`, `--network none`, `/bin/echo` | Printed `ALPINE_OK`, exit **0** |
| `alpine:3.17`, `--network bridge`, `nslookup registry-1.docker.io` | Resolved DNS A and AAAA records through the configured LAN resolver, exit **0** |
| `alpine:3.17`, `--network bridge`, `wget -T 10 -q -O /dev/null https://example.com/` | HTTPS request completed, exit **0** |
| Existing Portainer CE 2.45.5 | Still running |

**Conclusion:** Outbound container connectivity, bridge DNS resolution, and HTTPS work on Docker Engine 29.10.2 using a runnable ARMv7 userspace. Previous exit-139 results from Alpine 3.18 and 3.22 were not evidence of a Docker bridge, DNS, or HTTPS failure; together with the measured 32-KiB kernel page size and Alpine 3.17 success, they strongly point to ARMv7 userspace/page-alignment incompatibility.

**Not proven:** Filtered direct access to unpublished container IP/ports, safe exposure of published ports, IPv6 connectivity (AAAA resolution alone is not an IPv6 connection), or universal compatibility of ARMv7 images. Missing `iptable_raw` remains a security issue. No host configuration, Portainer data, mounts or daemon settings were changed.

**Privacy:** DNS-server private network address and returned DNS address records are omitted; preserve only test semantics and exit codes.
