# WD EX4100 — Calibre-Web 0.6.27 (Ubuntu 26.04, ARMv7, 32 KiB)

Standalone Calibre-Web image based on the verified EX4100-specific Ubuntu 26.04 ARM/v7 base image. No modification to Paul Norman's Docker Engine 29.10.2-3, Portainer or other services.

The **production-format** image is built in two stages: Python build tools and C compilers only in `builder`; the final `runtime` stage contains Python, the application and required runtime libraries, and runs as **UID/GID 1000**. Home and settings DB are under `/config`. Ebooks are expected under `/books`. The app uses **port 8083 inside the container**, with an HTTP health check. `/config` and `/books` are VOLUME locations. Do not mount existing production Calibre library during initial verification.

**Image:** `ghcr.io/traori/ex4100-calibre-web:0.6.27-32k` (when GitHub workflow `ex4100-calibre-web-release.yml` has passed). Use the immutable digest from the successful GHCR push logs for exact version verification.

**Verified tests on actual EX4100, 2026-12-12:** Tests 37/40-50 confirmed 32KiB Ubuntu base, Python 3.14, pip dependency graph, native `lxml` and `cryptography`, complete Calibre-Web v0.6.27 install, `cps -h` and internal HTTP 200 on 127.0.0.1:8083. Those were performed with the initial *experimental* 2.59GB image, not with this optimized multi-stage image. The optimized image must be tested separately.

## First test on NAS (no production book mounts)

Choose an available host port, e.g. 18083, *after checking it is unused*. Example: use the tagged image only after successful release, preferably pin the digest:

```sh
docker pull ghcr.io/traori/ex4100-calibre-web:0.6.27-32k
docker run -d --name ex4100-calibre-web-test \
  --restart no \
  --platform linux/arm/v7 \
  -p 127.0.0.1:18083:8083 \
  ghcr.io/traori/ex4100-calibre-web:0.6.27-32k
docker logs ex4100-calibre-web-test
docker inspect ex4100-calibre-web-test --format '{{.State.Health.Status}}'
```

This example binds localhost on the NAS only, **not** to the LAN. Use an SSH tunnel to reach it from the computer; never expose default Calibre-Web credentials to the internet. This container will create its own isolated anonymous volumes for `/config` and `/books`, so it is only a disposable first run, not persistent production storage.

Persistent deployment should instead bind only newly created dedicated folders writable by numeric UID/GID 1000, and a tested Calibre book library mounted **read-only**. Do not overwrite a production `metadata.db`. Review login credentials and harden networking before allowing external LAN access.

No Calibre Desktop, ebook conversion tools, OCR tools, or production book files are bundled. This is the Calibre-Web front end with its Python dependencies and basic library functionality; format conversion requires additional tools if desired.
