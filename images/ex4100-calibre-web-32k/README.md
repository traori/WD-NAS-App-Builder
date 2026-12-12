# WD EX4100 Calibre-Web 0.6.27 — experimental 32-KiB ARMv7 image

Base: the already published Ubuntu 26.04 ARMv7 image pinned to immutable GHCR digest `sha256:401df55e17c6843bfc2e631f56974bb7f45a9ce28931c4b4ec8dfa81239b26ce`. NAS Test 37 confirmed this base executes correctly on the EX4100 with `PAGESIZE=32768`.

NAS Tests 40–46 additionally confirmed native Python 3.14.4, `lxml 6.1.3`, `cryptography 47.0.0` with `cffi`, and the complete `calibreweb==0.6.27` pip install and selected imports in disposable containers. No Calibre-Web web-server startup or book library was tested yet.

This directory contains a **separate** Dockerfile for Calibre-Web. It does **not** overwrite the previously successful Ubuntu base image. The first experimental version retains native build tools for diagnostics, so it is not size-optimized or production-hardened.

The GitHub Actions workflow `ex4100-calibre-web-ghcr.yml` builds an ARM/v7 image with QEMU on GitHub Actions; the Dockerfile itself checks `pip check` and native imports, and the workflow smoke-tests these. Only after those pass may it publish `ghcr.io/traori/ex4100-calibre-web:0.6.27-32k-test`. Publication is not equivalent to a successful NAS runtime/application test; check the Actions run status and test the exact published digest on the actual NAS.

**Do not run the web UI on a publicly reachable port with default credentials**. No NAS production book library, existing Nginx, Portainer, Docker daemon, or containers need to be changed. Next NAS step: pull by digest and run only a command-line smoke test with `--network none --read-only --tmpfs /tmp` and no mounts or ports. Web UI can be tested later using a separate test-only config and a deliberately chosen nonconflicting local port.
