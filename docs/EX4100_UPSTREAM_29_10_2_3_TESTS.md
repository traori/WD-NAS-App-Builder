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

## Remaining checks

1. Docker stop/start and cgroup safety, with Portainer lifecycle documented.
2. Complete NAS reboot and Portainer auto-start.
3. Nginx integration and Portainer access; evaluate exposure risks.
4. Send anonymized results to upstream maintainer after evidence review.
