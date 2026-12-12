# WD My Cloud EX4100 — Docker 29.10.2-4 hardware validation

**Validation date:** 2026-12-12 (Europe/Berlin, CET)  
**Hardware:** WD My Cloud EX4100, ARMv7, WD OS5, Linux 4.14.22-armada-18.09.3  
**WD app package:** `docker` version **29.10.2-4**  
**Engine:** Docker **29.10.2**, official ARMv7 static distribution  
**Development branch:** [`fix/ex4100-cgroup-v1`](https://github.com/traori/WD-NAS-App-Builder/tree/fix/ex4100-cgroup-v1)  
**Build:** [GitHub Actions run 48952654808](https://github.com/traori/WD-NAS-App-Builder/actions/runs/48952654808), **success**  
**Build commit:** `ebd6918d850c4fa9a8f5e96aae8c5c048dc793f6`  
**Scope:** The *specific package built at the commit above* was installed and tested on the owner's actual NAS. These results do not certify every model, future build or networking configuration.

## Summary

**PASS — the original EX4100 Docker 29 cgroup-v1 startup problem is resolved for the tested configuration.** The GitHub-generated WD OS5 `.bin` was installed, the WD app automatically started Docker in a **private mount namespace**, an already-present ARMv7 `hello-world` image ran **offline** with exit code 0, the app stopped and started cleanly, and the same app automatically started after a **full NAS reboot**. A final offline `hello-world` test also passed **after reboot**.

This is successful **hardware acceptance testing for the basic offline/no-network container lifecycle**, **not** unrestricted production approval. Bridge networking, direct-access protection without `iptable_raw`, shutdown with active containers, and long-term reliability still require validation.

## Test matrix (all times CET on 2026-12-12)

| Time | Test | Observed result | Verdict |
| --- | --- | --- | --- |
| 09:51 | GitHub Actions packaging | Run `48952654808` completed successfully; `docker-WDMyCloudEX4100-bin` artifact created | PASS |
| 09:57–09:58 | WD OS5 app installation and automatic daemon start | Package `29.10.2-4`; keeper PID 9062, `dockerd` 9273, `containerd` 9301; existing `_docker` reused | PASS |
| 09:58 | Runtime configuration and namespace isolation | Docker 29.10.2; `native` storage; `cgroupfs`, cgroup v1; host `mnt:[4026531840]`, keeper `mnt:[4026532257]` | PASS |
| 09:59 | First container from installed app | `hello-world` output; container exit code **0**, `--pull=never --network none --platform linux/arm/v7` | PASS |
| 10:00 | WD app shutdown | `stop.sh` exit code **0**; `dockerd`, `containerd`, keeper gone; keeper files removed; host cgroups unchanged | PASS |
| 10:01–10:02 | WD app startup after stop | `start.sh` exit code **0**; new keeper PID 18239, `dockerd` 18363, `containerd` 18383 | PASS |
| 10:02 | Second offline container | `hello-world` exit code **0** | PASS |
| 10:08 | Full WD OS5 reboot / automatic startup | NAS uptime ~3 min; keeper PID 7131, `dockerd` 7758, `containerd` 7779; Docker info exit code **0** | PASS |
| 10:08 | Isolation after reboot | Host `mnt:[4026531840]`, keeper `mnt:[4026532256]`; host firmware `cpu,memory` cgroup mount retained | PASS |
| 10:10 | Offline container **after full reboot** | `Hello from Docker!`; **exit code 0**; `native`, `cgroupfs`, cgroup v1 confirmed | PASS |

**GitHub artifact:** `docker-WDMyCloudEX4100-bin` ZIP (contains WD-installable `.bin`). The artifact is temporary; the repository source and exact build commit provide the reproducible reference. The NAS has no direct internet access; the binary was transferred via an internet-connected PC.

## Verified runtime values

```text
Version=29.10.2 Driver=native CgroupDriver=cgroupfs CgroupVersion=1

# After reboot:
Host namespace:   mnt:[4026531840]
Keeper namespace: mnt:[4026532256]
```

**Container test command** (used before and after the reboot):

```sh
/sbin/docker run --rm --pull=never --network none --platform linux/arm/v7 hello-world
```

The standard `hello-world` text says Docker pulled an image, but that is **static text** in the image. The test image already existed, `--pull=never` forbids a pull, and the offline NAS did not download an image during the test.

## Why this configuration works

- The EX4100 firmware exposes a combined cgroup-v1 `cpu,memory` mount at `/sys/fs/cgroup`, which is incompatible with the expected Docker 29 layout when used directly.
- `ex4100-runtime.sh` creates a **private mount namespace** and makes mount propagation private before replacing the inherited mount layout **inside the private namespace only**. The WD host's original `/sys/fs/cgroup` mount is not unmounted.
- Inside the Docker namespace, the standard `cpu,memory` and `devices` cgroup-v1 mounts and `cpu`/`memory` symlinks are available.
- `start.sh`/`stop.sh` use the EX4100 namespace controller; `daemon.sh` refuses an EX4100 host-namespace start.
- `daemon.ex4100.json` explicitly enables `containerd-snapshotter` and `storage-driver: native`, avoiding overlayfs on this kernel.
- The WD OS5 restart test confirms the system recreates this configuration after boot. After reboot, no separate `/run/docker-cgroups/devices` mount appeared in the *host* namespace, which is expected.

## Operational constraints and outstanding tests

1. **Network security remains unverified.** Missing `iptable_raw` triggers `DOCKER_INSECURE_NO_IPTABLES_RAW=1`; Docker's usual direct-access filtering is disabled. Containers with bridge networking and unpublished/published ports must not be assumed isolated or safe. The successful tests used `--network none`.
2. **No active-container shutdown test yet.** The stop/start sequence was tested with no running containers. Restart policies, shims and long-running container cleanup remain open.
3. **Memory limit:** Docker's configured cgroup memory quota was **33% of 2 GiB** (`704249856` bytes) in the installation/startup logs. Dashboard memory display/editing has not been fully validated.
4. **Known log noise:** `ex4100-runtime ERROR: Docker namespace not active` was logged repeatedly while Docker was intentionally stopped, apparently during periodic management queries. It did not prevent successful restart. Root cause requires confirmation.
5. **Unavailable kernel modules:** `overlay` and `iptable_raw` are not built for this model; `exportfs` failed to load. These were not blockers for tested offline execution. Other limitations reported by Docker include missing cpuset/blkio throttling and cgroup-v1 deprecation.
6. **Offline installation:** Download the GitHub Actions artifact ZIP on an internet-connected PC, extract the `.bin`, and install through the NAS's local WD OS5 interface. The package does not include arbitrary Docker images; transfer compatible images separately when required.
7. **Preserve persistent data:** The successful upgrade reused `/mnt/HD/HD_a2/Nas_Prog/_docker`. Do not delete the Docker data or force-remount the WD host cgroups while testing.

## References

- [Build result and artifact](https://github.com/traori/WD-NAS-App-Builder/actions/runs/48952654808)
- [Source integration and historical test diary](EX4100_APP_INTEGRATION.md)
- [Earlier manual investigation and 09:05 proof of concept](EX4100_DOCKER_29_DIAGNOSTICS.md)
- [Development pull request #1](https://github.com/traori/WD-NAS-App-Builder/pull/1)

**Conclusion:** **29.10.2-4 is a successfully installed and reboot-tested EX4100 preview**, with functioning offline Docker containers. Treat the preview as a validated **baseline** while keeping network exposure and active-container lifecycle explicitly out of scope.
