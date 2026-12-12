# Docker App

Installs the Docker engine, Docker Compose and the [Portainer](https://www.portainer.io/) web UI from Docker's static binaries, so containers can be run natively on the NAS without an outdated Docker package.

- `docker`, `dockerd`, `docker-compose` and the other binaries are linked into `/sbin`. Compose is also installed as a Docker CLI plugin, so both `docker compose` *(as most guides write it)* and `docker-compose` work.
- Images, containers and volumes are stored next to the app, e.g. `/mnt/HD/HD_a2/Nas_Prog/_docker` *(linked to `/var/lib/docker`)*, and are kept across reinstalls.
- The WD kernel *(4.14)* has no `overlay` file system, so the app includes an `overlay.ko` kernel module *(plus `iptable_raw.ko`, which Docker 28+ uses to block access to unpublished container ports)*, built from WD's own GPL source by `static/docker`. With it, images are stored efficiently with overlay *(see Image storage below)*.
- A kernel module only fits the exact kernel it was built for, so each model gets its own build, and the modules are **only loaded on the model and firmware versions they were built for** *(see `MODELS`, `VERSION` and `ALSO_FITS` in `static/docker/build.sh`: the modules are built for `VERSION`, and also loaded on each older firmware in `ALSO_FITS`, whose kernel source the build checks is identical)*:

| Model | Modules | Tested on a real NAS |
| ----- | ------- | -------------------- |
| PR4100 | yes | yes |
| PR2100 | yes *(WD's kernel source and config are identical to the PR4100's)* | via the PR4100 |
| DL4100 | yes *(own kernel config)* | no |
| DL2100 | yes *(the DL4100's kernel source and config; from firmware 5.33.103 - WD's earlier GPL archives for it are truncated)* | no |
| ARM models | no | - |

- On any other model or firmware *(e.g. after a firmware update)* images are stored with containerd's `native` storage instead, which works everywhere but makes every image layer a full copy *(much more disk space, slow with large images)*. The log says when this happens; rebuild the app with `VERSION` set to the new firmware *(and `GPL_DATE` to its GPL source date)* to restore `overlayfs`, and add the previous firmware to `ALSO_FITS` if WD left the kernel alone *(the build fails if it didn't)*.
- If loading a module ever crashes the NAS, it isn't tried again: a marker file *(`_docker/.loading-<module>`)* left behind by the crash makes Docker fall back to `native` storage. Delete the marker to try again.
- Containers' published ports are forwarded by the firewall, also for connections from the NAS itself *(`"userland-proxy": false` in `daemon.json`)*: Docker's `docker-proxy` helper, which would otherwise handle connections to `127.0.0.1`, accepts them but never passes them on, on WD's NAS - so e.g. the Nginx app couldn't reach Portainer at `127.0.0.1:9000`.
- Containers' logs are capped at 30MB each *(three files of 10MB, in `daemon.json`)* - Docker keeps them on the NAS's disk, and would otherwise let them grow forever. This applies to containers created after the setting: to apply it to an existing one, recreate it *(e.g. `docker rm -f portainer`, then restart the Docker app, which creates Portainer again - its settings are kept in the `portainer_data` volume)*.
- Docker and all its containers share a limited part of the NAS's memory: half by default *(a third on devices with 1GB or less)*, adjustable on the management page from 25% to 90% *(e.g. after a memory upgrade)*. The rest is left for the NAS itself and its other apps.
- Portainer is created on first start and is available on port `9000` *(HTTP)* and `9443` *(HTTPS)*.

## Image storage

Images are stored by **containerd** *(Docker's image store since Docker 29; `"containerd-snapshotter": true` in `daemon.json`)*, laid out with `overlayfs` when the overlay module is loaded, otherwise `native`:

- WD's ext4 can't store `security.*` file attributes *(its kernel is built without them)*. Docker's older image store *(`overlay2` / `vfs`)* fails to pull any image with a file capability *(e.g. `jlesage/*`: `lsetxattr ... security.capability: operation not supported`)*; containerd skips the attribute and pulls it. Such a program loses its capability, which rarely matters: Docker already lets containers bind ports below 1024, and most run as root.
- containerd also keeps each image's compressed download next to its unpacked files, so images take roughly 30-50% more disk space than with the older store.
- Earlier versions of the app used the older store. Its images and containers stay on disk but are no longer used *(the page and the log say so)*: pull or create them again *(e.g. reinstall recipes from the Store; volumes and bind-mounted folders are kept, so Portainer keeps its settings)*, then delete `_docker/overlay2` and `_docker/image/overlay2` *(or `vfs`)* to free their space.

## Management page

Docker's page in the NAS dashboard *(Apps → Docker)* shows:

- whether Docker is running, its version and image storage, and whether the kernel modules loaded *(and if not, why: another model or firmware, or a crash marker)*
- Docker's memory limit, what its containers use and the NAS's free memory, with a choice of how much of the NAS's memory Docker may use *(applied straight away; a lower limit than the containers already use takes effect when Docker next restarts)*
- Portainer's status, with a link to it, a restart button and, until its admin account is created, the setup token
- the containers and the disk space used by images, containers, volumes and the build cache

It can restart Docker *(every container stops, and only those set to restart automatically start again)* and, after a crash marker stopped the modules from loading, retry loading them. Only NAS admins can use the page *(see [Management pages](../README.md#management-pages))*.

## Portainer

Portainer has full control of Docker, and through it the NAS itself, so give it a strong admin password. The setup page asks for a **setup token**, which Docker's management page shows. Portainer prints it to its log when it starts, so it can also be found over SSH:

```sh
docker logs portainer 2>&1 | grep -i token
```

Setup must be completed within a few minutes of Portainer starting; if the page says it has timed out, restart Portainer *(from the management page, or `docker restart portainer`)*, which also prints a new token, and try again.

Portainer is only created if no container named `portainer` exists, so upgrading the app doesn't upgrade an existing Portainer. To upgrade it, remove the container *(its settings are kept in the `portainer_data` volume)*, then disable and re-enable the app:

```sh
docker rm -f portainer
```

## Troubleshooting

- App script log: `/tmp/debug_apkg`
- Docker daemon log: `/mnt/HD/HD_a2/Nas_Prog/_docker/docker.log` *(adjust the volume to match your install)*

The daemon can also be controlled directly over SSH with `daemon.sh` in the app's install directory, e.g. `/mnt/HD/HD_a2/Nas_Prog/docker/daemon.sh status`. It accepts `setup`, `start`, `stop`, `shutdown` *(stop and unmount everything)*, `status`, `issetup` and `memory` *(apply the memory limit without restarting Docker)*.

## Building the Docker app

From the project root directory:

```bash
./build.sh docker
```

The WD bin files will be created in `packages/docker/`. The Docker Compose version is set in `build.sh` and the Portainer version in `start.sh`.

If you don't have docker installed, see the [guide](../../docker/README.md) in the `docker` directory. If you're on Windows 10 or 11, see the [Windows guide](../../docker/WINDOWS.md) for WSL / docker installation.

## EX4100 and combined cgroup-v1 mounts (packaging revision -3)

On the EX4100, the `cpu,memory` controllers may share the existing mount
`/sys/fs/cgroup`, with no `/sys/fs/cgroup/memory` directory. Docker's
startup now detects the cgroup-v1 memory controller in `/proc/self/mounts`
and checks its control files. Both combined and separated memory mounts
are supported. The WD firmware's system mounts are not unmounted.

Only the `docker` child memory group gets a memory quota. If the limit
or assignment to the cgroup cannot be established, the daemon does not
start. If the memory controller is missing altogether, `cgroupfs-mount`
is attempted, and success is judged by the actual mount state even if
the helper reports an error.

A 2-GiB EX4100 can start with 33% RAM cap: write `33` to the persistent
`_docker/memory_limit` file before app startup or select 33% on the
management page. This is a maximum, not a reservation. The existing
`_docker` directory and its data must be preserved.

For first commissioning, create the marker file `_docker/skip_portainer`
before installing the revised app. The app will start only Docker and
skip automatic Portainer creation. Once dockerd has been verified,
remove **only that marker** and restart the app to create Portainer.

**Network isolation warning:** ARM models have no bundled `iptable_raw`
module. When the kernel's raw iptables table is unavailable,
`DOCKER_INSECURE_NO_IPTABLES_RAW=1` disables Docker's direct-access
filtering. Unpublished container ports may be accessible from networks
with a route to the Docker subnet. Verify firewall and routing isolation
independently; do not expose sensitive containers to untrusted networks.

ARM models also lack a bundled `overlay` module, so containerd's
`native` snapshotter may be used, consuming extra disk space.
Kernel `devices`, `pids`, namespaces and other iptables capabilities
still require verification on real EX4100 hardware. This fix has not
been hardware-tested. No firmware, RAID or boot changes are needed.

### Devices controller on EX4100

The WD EX4100 firmware exposes the `devices` cgroup-v1 controller but does
not mount it. Docker 29 fails with `Devices cgroup isn't mounted` despite a
working memory controller. On **each daemon startup**, the app now checks
`/proc/self/mounts` for an existing devices-controller cgroup. If absent,
it mounts only `devices` under `/run/docker-cgroups/devices`, preserving
WD's combined CPU/memory mount under `/sys/fs/cgroup`. Failure to mount
returns an error rather than launching a daemon missing required isolation.
The mount under `/run` is temporary and recreated after reboot.

This change was derived from real EX4100 hardware testing: a manual devices
mount allowed Docker Engine 29.10.1 to start and respond on its Unix socket.
Container execution and firewall isolation still require separate testing.
