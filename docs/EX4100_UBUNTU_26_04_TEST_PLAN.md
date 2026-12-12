# WD EX4100 – Ubuntu 26.04 ARMv7 / 32 KiB compatibility test plan

Date: 2026-12-12

## Goal

Determine whether the official Ubuntu 26.04 container image provides `linux/arm/v7` and whether its ELF programs can execute on WD EX4100 with 32 KiB kernel memory pages, using Paul's unmodified Docker 29.10.2-3.

## Existing observations

- WD EX4100: ARMv7, Linux 4.14.22-armada-18.09.3, `getconf PAGESIZE=32768`.
- Docker Engine 29.10.2 works; Portainer CE 2.45.5 via Nginx unaffected.
- Alpine 3.17 ARMv7 works; Alpine 3.25 ARMv7 direct musl loader and BusyBox fail with exit status 139.
- Third-party QNAP 32K container project reports Ubuntu 22.04 as compatible and Ubuntu 24.04 as incompatible on its QNAP hardware. These observations are **not verified on WD EX4100**.

## Steps (one at a time)

1. **Read-only remote registry check:** `docker manifest inspect ubuntu:26.04`, report available platforms and locate `linux/arm/v7` if present. No image download and no container execution.
2. If available, explicitly agree on a new-image download and run `docker pull --platform linux/arm/v7 ubuntu:26.04`; verify image architecture and digest. Do not pull if `arm/v7` is unavailable.
3. Analyze existing image filesystem from `docker image save` as a read-only stream, recording `/etc/os-release` and ELF program headers of `/bin/sh`, loader and libc, resolving symlinks properly.
4. Only after inspection, run one disposable isolated image test with `--rm --network none --read-only` and no mounts, ports or privilege; record exit status.
5. If Ubuntu 26.04 ARMv7 is unavailable or incompatible, check Ubuntu 22.04, using the same staged approach.

## Strict boundaries

Never change the NAS kernel, cgroups, Docker package, Portainer, Nginx, other containers, volumes or host settings. No privileged containers, published ports, bind mounts or blanket cleanups. Do not assume official `armhf` distribution packages imply an official `linux/arm/v7` Docker Hub image. Preserve raw user test output and distinguish upstream third-party claims from measured WD EX4100 observations.

## Test 12 result — 2026-12-12 14:50 local

Read-only `docker manifest inspect ubuntu:26.04` returned an OCI image index with an official **linux/arm/v7** entry. ARMv7 platform manifest digest: `sha256:6d35431a23b103bf7aa2ff7c6da0291e4a3d622c575ab24a08b7620dcd5a8012`. No layer downloaded and no container executed. Next: explicitly pull the ARMv7 image, then inspect ELF without running it. 32 KiB runtime compatibility remains unverified.

## Test 13 result — 2026-12-12 14:50 local

`docker pull --platform linux/arm/v7 ubuntu:26.04` succeeded (exit 0). OCI local image ID: `sha256:a8417def3fc37c2d8cf513fe69ef871d415a45a27847779fae461c5047710edd`; architecture `arm` variant `v7`. No container launched; no host configuration changed. Next step: read-only ELF header inspection of official Ubuntu 26.04 rootfs files before any execution.

## Test 14 result — 2026-12-12 14:52 local

Read-only analysis of local official `ubuntu:26.04` ARMv7 OCI image layers using Python tar and ELF header parser (no container execution or host writes):

| File | PT_LOAD #1 offset / vaddr / align | PT_LOAD #2 offset / vaddr / align | Both 32 KiB congruent? |
| --- | --- | --- | --- |
| `usr/bin/bash` | `0x0 / 0x0 / 0x10000` | `0xddbd4 / 0xedbd4 / 0x10000` | Yes |
| `usr/bin/dash` | `0x0 / 0x0 / 0x10000` | `0x1f58c / 0x2f58c / 0x10000` | Yes |
| `usr/lib/arm-linux-gnueabihf/ld-linux-armhf.so.3` | `0x0 / 0x0 / 0x10000` | `0x1f330 / 0x2f330 / 0x10000` | Yes |
| `usr/lib/arm-linux-gnueabihf/libc.so.6` | `0x0 / 0x0 / 0x10000` | `0x11e818 / 0x12e818 / 0x10000` | Yes |

Bash and Dash PT_INTERP: `/lib/ld-linux-armhf.so.3`; `usr/bin/sh` is a symlink to dash, `usr/lib/ld-linux-armhf.so.3` points to arm-linux-gnueabihf loader. Four ELF binaries examined. Unlike official Alpine 3.25 musl loader, all four examined Ubuntu files have 64 KiB p_align and 32 KiB congruence. This is encouraging but does **not** establish working runtime or universal compatibility of Ubuntu packages. Next: isolated, one-shot `docker run --rm --network none --read-only --entrypoint /bin/sh ubuntu:26.04 -c '...'` with no ports, volumes or privileges.

## Test 15 result — 2026-12-12 14:53 local — SUCCESS

On WD My Cloud EX4100 running Paul's unmodified Docker Engine 29.10.2, official `ubuntu:26.04` `linux/arm/v7` image started successfully in an isolated disposable container:

```sh
docker run --rm --platform linux/arm/v7 --network none --read-only --entrypoint /bin/sh ubuntu:26.04 -c 'echo SHELL_OK; cat /etc/os-release; uname -m; getconf PAGESIZE; /lib/ld-linux-armhf.so.3 --version'
```

Observed: `SHELL_OK`; `PRETTY_NAME="Ubuntu 26.04.1 LTS"`; `uname -m=armv7l`; `getconf PAGESIZE=32768`; dynamic loader `ld.so (Ubuntu GLIBC 2.43-2ubuntu2.7)`, glibc version 2.43; **container exit code 0**. No network, host mounts, privileges, published ports, or persistent test containers. No change to Docker app, existing containers, Portainer or Nginx.

**Interpretation:** Ubuntu 26.04.1 LTS official ARMv7 image's basic shell, core utilities and glibc loader can execute under WD's 32 KiB page-size kernel. Alongside test 14, sampled ELF PT_LOAD segments were 64 KiB-aligned and congruent. This establishes core runtime compatibility of the tested image, **not blanket compatibility of every Ubuntu package or third-party application**. Unlike the reported Ubuntu 24.04 results on QNAP, this 26.04.1 result is verified specifically on WD EX4100. Next steps: share result with Paul; select narrowly scoped additional application tests only if needed.

## Test 16 — QNAP 32K web-base image successfully starts on WD EX4100 (2026-12-12 15:25 local)

Image: `ghcr.io/laroy-sh/qnap-web-base:latest`; pulled with `--platform linux/arm/v7`, reported digest `sha256:d5274041af69cc950feba6f5c1be6d5b164bba81321b988c770575ea4a25d828`.

Test invocation used a disposable container with `--rm --platform linux/arm/v7 --network none --read-only --cap-drop ALL --security-opt no-new-privileges --pids-limit 64 --memory 128m --entrypoint /bin/sh` and shell commands `echo SHELL_OK; cat /etc/os-release; uname -m; getconf PAGESIZE; nginx -v`.

Observed: `SHELL_OK`, `Ubuntu 22.04.5 LTS`, `armv7l`, `32768`, `nginx version: nginx/1.18.0 (Ubuntu)`, **container exit code 0**. This independently verifies the QNAP project's base image shell and nginx version invocation on WD EX4100. It does NOT yet demonstrate nginx serving requests or compatibility of the project's other application images. Existing Docker/Portainer/Nginx deployment unchanged.

## Test 20 — Ubuntu 26.04 32-KiB streaming ELF audit (2026-12-12 15:38 local)

Official `ubuntu:26.04` ARMv7 image ID `sha256:a8417def3fc37c2d8cf513fe69ef871d415a45a27847779fae461c5047710edd` examined directly on WD EX4100 using the streaming checker v0.2 (Test 19's fixed-commit copy):

```sh
python3 /tmp/ex4100_check_image_v02.py ubuntu:26.04 --page-size 32768 --limit 10
```

Exit code **0**, `layers_examined=2`, `elf_files=684`, `elf32_arm=684`, `incongruent=1`, no other warnings, no truncated result. Sole detected problem:

`usr/lib/arm-linux-gnueabihf/libacl.so.1.1.2302`: ARM ELF32 DYN, second PT_LOAD `p_offset=19988`, `p_vaddr=24084`, `p_align=4096`, difference 4096, **not congruent modulo 32768**. This 4-KiB alignment is a strong incompatibility warning for this ACL library; real-world load failure not yet confirmed. The other **683 ELF files** have no detected segment congruence issue in this scan. This does **not** certify their overall runtime compatibility or all possible Ubuntu packages. Basic Ubuntu shell/glibc functionality previously verified with exit 0 in Test 15.

Next step: isolated direct dynamic loader test for `libacl.so.1.1.2302` and check its dependencies, with `docker run --rm --network none --read-only`; no existing NAS deployments modified. Consider documenting any resulting crash to upstream Ubuntu, and evaluate whether libacl is required for target services.

## Test 21 — Ubuntu 26.04 libacl runtime rejection confirmed (2026-12-12 15:40 local)

Isolated container `ubuntu:26.04` (ARMv7, 32 KiB EX4100 kernel), `--rm --network none --read-only --cap-drop ALL --security-opt no-new-privileges`, started a baseline `/bin/sh -c 'echo NORMAL_OK'` successfully. Test then ran `LD_PRELOAD=/usr/lib/arm-linux-gnueabihf/libacl.so.1.1.2302 /bin/sh -c 'echo LIBACL_LOADED'`.

Loader reported:

```
ERROR: ld.so: object '/usr/lib/arm-linux-gnueabihf/libacl.so.1.1.2302' from LD_PRELOAD cannot be preloaded (ELF load command address/offset not page-aligned): ignored.
LIBACL_LOADED
```

**Important:** Exit code was 0 **only because the loader explicitly ignored the preload**, and `/bin/sh` then ran without libacl. This is **confirmed runtime load rejection**, not success; earlier ELF audit Test 20 correctly flagged this library as 32-KiB incongruent. No SIGSEGV occurred in this test. File metadata: size 21824 bytes, mtime May 2, 2024, as reported by `ls -l`. Ubuntu 26.04 core shell/glibc remains verified to execute, but any package depending on libacl may fail to start or function. Next examine libacl dependencies/use cases, and avoid declaring the entire Ubuntu image 32-KiB compatible.

## Test 22 — libacl dependency impact on Ubuntu 26.04 (2026-12-12 15:42 local)

Read-only isolated `ubuntu:26.04` container on WD EX4100, `linux/arm/v7`, 32768-byte kernel pages:

- `dpkg -S /usr/lib/arm-linux-gnueabihf/libacl.so.1.1.2302` identified `libacl1:armhf`.
- Direct `ldd` on library reported `not a dynamic executable` (not proof library is static; use loader on linked executable instead).
- `ldd /usr/bin/cp`, `/usr/bin/mv` and `/usr/bin/tar` all reported `error while loading shared libraries: libacl.so.1: ELF load command address/offset not page-aligned`.
- `ldd /usr/bin/ls`, `/usr/bin/bash`, `/usr/bin/dash` did not show libacl-related errors (filtered output; not evidence of exhaustive execution testing).

**Impact:** important core utilities depending on libacl cannot load as distributed on the NAS's 32-KiB kernel. This is a material obstacle to using unmodified Ubuntu 26.04 as an application base, despite successful basic shell/glibc Test 15 and 683/684 ELF program files with no detectable alignment incongruence in Test 20. The specific library is a candidate for replacement with a compatible ARMv7 build; do not conclude that replacing only this file makes arbitrary workloads safe. Next: examine a known working Ubuntu 22.04 ARMv7 libacl as a potential reference, using non-mutating image inspection before designing a controlled compatibility experiment.

## Test 23 — QNAP Ubuntu 22.04 full static ELF audit as comparator (2026-12-12 15:45 local)

Image `ghcr.io/laroy-sh/qnap-web-base:latest`, ID `sha256:d5274041af69cc950feba6f5c1be6d5b164bba81321b988c770575ea4a25d828`, `linux/arm/v7`, inspected using streaming checker v0.2 on WD EX4100.

Results: `layers_examined=2`, `elf_files=763`, `elf32_arm=763`, **`incongruent=0`**, warnings empty, `truncated_output=false`. This indicates no 32-KiB PT_LOAD congruence violations among the detected ELF files in that image, **not** a universal runtime guarantee.

In isolated read-only container: `dpkg-query -W libacl1` => `libacl1:armhf 2.3.1-1`; `libacl.so.1 -> libacl.so.1.1.2301` (21824 bytes, mtime Aug 29 2021). `cp --version` => GNU coreutils 8.32; `mv --version` => GNU coreutils 8.32; `tar --version` => GNU tar 1.34; their output appeared, but commands were piped through `head` and the printed `PIPESTATUS` marker was not a reliable exit-code check. File-operation tests pending.

Comparison with Test 20 official Ubuntu 26.04: 684 ELF files, one noncongruent libacl.so.1.1.2302 which was rejected by the dynamic loader in Test 21 and blocked `cp/mv/tar` in Test 22. This makes the QNAP image a presently better confirmed compatibility baseline for WD EX4100. Next isolated test should use a container-private tmpfs, no host mounts/ports, to verify real cp/mv/tar operations and return codes without pipelines. Do not copy older Ubuntu libacl into newer Ubuntu without ABI/dependency verification.

## Test 24 — QNAP Ubuntu 22.04 file operations confirmed (2026-12-12 15:47 local)

Ran disposable ARMv7 `ghcr.io/laroy-sh/qnap-web-base:latest` container on WD EX4100 with `--rm --network none --read-only --tmpfs /tmp:rw,nosuid,nodev,size=8m --cap-drop ALL --security-opt no-new-privileges`. Inside the container: created `/tmp/original.txt`, copied it with `cp`, compared contents using `cmp`, moved the copy with `mv`, compared again, created a tar archive of both files and listed its contents via `tar -tf`.

Observed `CP_OK`, `MV_OK`, `TAR_OK`, `TEST ERFOLGREICH` and **container exit code 0**. Confirms actual coreutils/tar operations and functional 32-KiB-compatible runtime in this QNAP image, beyond version reporting and static ELF audits. All writes were confined to isolated 8-MiB container tmpfs; no ports, host mounts or changes to installed Docker/Portainer/Nginx. Does not verify every installed application or general kernel compatibility.

## Test 26 — Ubuntu 26.04 armhf package details (2026-12-12 15:50 local)

Corrected isolated read-only `dpkg-query` run on WD EX4100 confirmed:

| Package | Version | Source | Depends |
|---|---|---|---|
| libacl1:armhf | 2.3.2-2 | acl | libc6 (>= 2.38) |
| libattr1:armhf | 1:2.5.2-4ubuntu0.1 | attr | libc6 (>= 2.4) |
| libc6:armhf | 2.43-2ubuntu2.7 | — | — |

All report `install ok installed` and architecture `armhf`. Container exit code **0**. Test 25's blank versions were a shell expansion issue, not missing package metadata. The known incompatible file `/usr/lib/arm-linux-gnueabihf/libacl.so.1.1.2302` belongs to `libacl1:armhf` 2.3.2-2. Consider a reproducible 32-KiB-compatible rebuild of this package, not unverified binary swapping from Ubuntu 22.04. Before any rebuild, verify the host's available linker/toolchain, package source availability and test a repaired library in an isolated container. No modifications to installed NAS services.

## Test 27 — Ubuntu 26.04 armhf build-tool availability (2026-12-12 15:53 local)

In isolated read-only `ubuntu:26.04` ARMv7 container on EX4100, `gcc`, `ld`, `make` and `dpkg-buildpackage` all reported **not installed**. `apt-cache=/usr/bin/apt-cache` and `apt-get=/usr/bin/apt-get` are present. Active binary apt sources: `http://ports.ubuntu.com/ubuntu-ports/`, suites `resolute`, `resolute-updates`, `resolute-backports`, `resolute-security`, components `main universe restricted multiverse`. Sources indicated `Types: deb` only; no `deb-src` entries observed.

`dpkg -L libacl1` confirmed `/usr/lib/arm-linux-gnueabihf/libacl.so.1.1.2302`, symlink `libacl.so.1`, documentation. Container exit code 0. No compiler or build dependencies were installed and no existing services changed. Next check source package availability and select a reproducible, isolated build strategy; apt source retrieval would need enabling deb-src within a disposable build environment. Prior Test 22 shows this image's cp/mv/tar depend on currently invalid libacl, so installing toolchain packages on-device could fail during maintainer scripts and should not be attempted on the NAS without a carefully isolated plan.

## Test 28 — Ubuntu 26.04 ARMv7 loader verified (2026-12-12 15:56 local)

In disposable read-only `ubuntu:26.04` ARMv7 container on EX4100:

- `/lib/ld-linux-armhf.so.3 -> arm-linux-gnueabihf/ld-linux-armhf.so.3`.
- `/usr/lib/arm-linux-gnueabihf/ld-linux-armhf.so.3` size 1,111,752 bytes, executable.
- Loader invoked successfully: `ld.so (Ubuntu GLIBC 2.43-2ubuntu2.7)`, exit code **0**.
- `libacl1:armhf 2.3.2-2` and `libc6:armhf 2.43-2ubuntu2.7` confirmed.

### Experimental libacl rebuild workflow prepared

Manual workflow: `.github/workflows/ex4100-libacl-armv7-32k.yml` (added in commit `b0ba9187b036934d3a17363b4eb023ec9d34a0e0`). Uses GitHub-hosted Ubuntu 24.04 runner and ARMHF cross-compiler to compile upstream acl 2.3.2, setting `-Wl,-z,max-page-size=65536`; statically audits the resulting ELF32 ARM PT_LOAD segments for 32-KiB congruence before uploading an **experimental artifact**. It does NOT run on NAS, replace binaries, change official Ubuntu or build a Debian/Ubuntu package. **Workflow is prepared but has not been executed or validated.** Upstream acl tarball is not the identical Ubuntu-patched 2.3.2-2 source; ABI/symbol/dependency compatibility still needs verification before a container-only runtime trial. Pin/verify source checksum before relying on artifact in production.

## Tests 29–30 — Calibre-Web candidate image registry checks (2026-12-12 16:05–16:06 local)

- `lscr.io/linuxserver/calibre-web:latest`: manifest platforms `linux/amd64`, `linux/arm64`, **no linux/arm/v7** (Test 29, registry query succeeded).
- `bestlibre/armv7-calibre-web:latest`: `docker manifest inspect` returned a **single-image manifest**; architecture **not yet verified**, no download or runtime test performed (Test 30).
- `cndrbrbr/calibre:latest`: registry returned `no such manifest: docker.io/cndrbrbr/calibre:latest`; other tags not examined (Test 30).

Next step: use `docker manifest inspect --verbose` to check the single-image platform, without pulling or changing any existing images. If ARMv7, evaluate image age/base and 32-KiB ELF alignment via existing checker before attempting an isolated runtime launch. Do not modify working third-party images.

## Test 31 — bestlibre Calibre-Web image architecture (2026-12-12 16:07 local)

`docker manifest inspect --verbose bestlibre/armv7-calibre-web:latest` on WD EX4100 reports descriptor digest `sha256:81b46980990942feac529e7d7706e8ea0ea8b8167dfe17b198a5452d0ec8c7be`, OS `linux`, architecture `arm`, **no explicit variant**, config digest `sha256:0dccf4625e3e60a12835dfc23c488e8df36e7e112aa58610601ee61eb40327e3`. This indicates 32-bit ARM but does not yet independently verify ARMv7, nor 32-KiB loader compatibility. No image download or runtime execution yet. Next inspect locally pulled image and run existing read-only streaming ELF checker; avoid modifying previously working packages or installed services.

## GitHub Actions libacl experiment — first run failed; root cause and fix (2026-12-12)

GitHub Actions run `48989905026` status `completed`, conclusion **failure** (not cancelled). ARMHF cross-compiler setup and acl 2.3.2 source download both passed. The `Cross-build ARMv7 library` configure step failed with `FATAL ERROR: attr/error_context.h does not exist. Install the extended attributes (attr) development package.` No libacl artifact was built or uploaded; no NAS state changed.

Workflow updated in commit `7bf9250e5327b5bfd972d5f9b447c9dcd2db301b`: fetch attr 2.5.2 upstream source (SHA256-verified), cross-build/install development headers in isolated staging directory, set acl `CPPFLAGS`/ `LDFLAGS` to point to staged attr. **Fix unverified until a subsequent Actions run succeeds.** Confirm not to label build as cancelled or solved without a green build. Artifact remains experimental; upstream acl 2.3.2 is not a byte-identical Ubuntu-patched 2.3.2-2 source and needs ABI/runtime validation.

## GitHub Actions libacl experiment — fourth run SUCCESS (2026-12-12)

Run `48990350948`, conclusion **success**, all steps completed successfully (including attr 2.5.2 cross-build, acl 2.3.2 cross-build, ELF audit and artifact upload). Built `stage/usr/lib/arm-linux-gnueabihf/libacl.so.1.1.2302` as ARM ELF32 DYN hard-float with SONAME `libacl.so.1`; readelf dependencies `libc.so.6` and `ld-linux-armhf.so.3`.

ELF PT_LOAD segments:

```
PT_LOAD offset=0x0    vaddr=0x0     align=0x10000
PT_LOAD offset=0xfef0 vaddr=0x1fef0 align=0x10000
PASS: ARM ELF32 PT_LOAD congruent and aligned for 32KiB
```

Uploaded artifact `ex4100-libacl-armhf-32k-experiment`, artifact ID `16624065428`, run artifact URL `https://github.com/traori/WD-NAS-App-Builder/actions/runs/48990350948/artifacts/16624065428`; ZIP size 191063 bytes, artifact ZIP SHA256 `80f6d1c2ceaa2158effe13ef29e53f8ae6c45e026adb8fc1a5910ae3789110f8`.

**Important:** Build success and aligned segments do **not** yet prove compatibility with Ubuntu 26.04 glibc (our cross toolchain is Ubuntu 24.04 with glibc 2.39), package-level ABI/symbol versioning, or actual loading on the NAS's 32KiB kernel. Next test must be confined to a disposable Ubuntu 26.04 container; do not overwrite any original NAS binaries or working images. The upstream source is not Ubuntu's patched libacl1 2.3.2-2 source.

## Test 33 — custom 64KiB-aligned libacl works in isolated Ubuntu 26.04 on EX4100 (2026-12-12 16:22 local)

User copied artifact binary to WD NAS host path `/tmp/ex4100-libacl.so.1.1.2302` (216824 bytes). Host BusyBox shell lacks `sha256sum` (`sh: sha256sum: not found`); checksum therefore **not yet verified independently on NAS**, but this did not abort the script.

Ran official `ubuntu:26.04` with `--rm --platform linux/arm/v7 --network none --read-only --tmpfs /tmp:rw,nosuid,nodev,size=8m --cap-drop ALL --security-opt no-new-privileges`; overlaid **only** `/usr/lib/arm-linux-gnueabihf/libacl.so.1.1.2302` using a read-only bind mount of the compiled binary. In container, `LD_PRELOAD=/usr/lib/arm-linux-gnueabihf/libacl.so.1.1.2302 /bin/sh -c 'echo LIBACL_OK'` printed `LIBACL_OK` **without loader rejection/error**; file creation, `cp`, `cmp`, `mv` and `tar` operations all worked (`CP_OK`, `MV_OK`, `TAR_OK`, archive listed `original.txt` and `verschoben.txt`). **Container exit code 0**.

This confirms the custom upstream acl 2.3.2 ARMv7 64KiB-aligned libacl can load and restore actual cp/mv/tar behavior on the EX4100 32KiB kernel. **Not** complete Ubuntu 26.04 ABI coverage or full app compatibility. Original Ubuntu image, existing NAS containers, Portainer and Nginx unchanged. Next: verify artifact SHA256 using Python 3 (host lacks sha256sum) and construct a *new*, versioned derived Ubuntu 26.04 test image with the custom library; subsequently investigate Calibre-Web dependencies.

## Test 34 — Custom libacl file hash and Docker disk usage (2026-12-12 16:24 local)

NAS-side Python 3 read `/tmp/ex4100-libacl.so.1.1.2302`: size **216824 bytes**, ELF header magic `7f454c46`, SHA256 `abbf0e9615eb12c8140b8cf63dc84c30b5ba41030bf7cd08f173959eed23ebcb`. This is a local reference hash; a direct comparison with the GitHub Actions artifact binary has **not** yet been performed. Test 33 already verified runtime load and basic file operations in disposable Ubuntu 26.04 container.

`docker system df` reports images: 9 total, 2 active, 1.669 GB size (493.9 MB reclaimable); containers 3 total, 1 active, 445.3 MB size (296.6 MB reclaimable); 1 volume 787.8 kB, no build cache. Next: construct a separately tagged derived Ubuntu 26.04 ARMv7 32-KiB image containing only the verified replacement libacl as a first stage; do not prune images, restart containers or touch existing services. Disk free space itself was **not** reported by `docker system df`; check if build encounters capacity issues.

## Test 35 — standalone derived Ubuntu 26.04 ARMv7 32K image successfully built on EX4100 (2026-12-12 16:25 local)

NAS-side custom libacl SHA256 rechecked: `abbf0e9615eb12c8140b8cf63dc84c30b5ba41030bf7cd08f173959eed23ebcb` (`SHA256_OK`). Legacy `docker build --network none` based on official `ubuntu:26.04` copied only the tested libacl binary to `/usr/lib/arm-linux-gnueabihf/libacl.so.1.1.2302`; `RUN cp --version && mv --version && tar --version` succeeded. Tagged resulting image `ex4100-ubuntu:26.04-32k`; ID `sha256:67ad6c5eecde87d2800cbff3c84eb674ea5af8a093641ff13311e977d632555a`, architecture `arm`, size `408357354` bytes.

Isolated `docker run --rm --platform linux/arm/v7 --network none --read-only --tmpfs /tmp:rw,nosuid,nodev,size=8m --cap-drop ALL --security-opt no-new-privileges` performed write/copy/move/compare/tar within container tmpfs successfully, printed `CP_MV_TAR_OK` and `getconf PAGESIZE=32768`. Exit code 0. Existing containers, services and base image left intact. Docker emitted legacy-builder deprecation notice, not an error. Next: isolated apt/Python dependency availability test in new containers (without modifying this verified base tag), before incorporating Calibre-Web.

## Test 37 — GHCR image successfully pulled anonymously and smoke-tested on EX4100 (2026-12-12 16:50 local)

Pulled published image by **exact immutable digest** `ghcr.io/traori/ex4100-ubuntu@sha256:401df55e17c6843bfc2e631f56974bb7f45a9ce28931c4b4ec8dfa81239b26ce` with `docker pull --platform linux/arm/v7`, without explicit credentials. All layers downloaded. Image inspect: `ID=sha256:401df55e17c6843bfc2e631f56974bb7f45a9ce28931c4b4ec8dfa81239b26ce`, `ARCH=arm`, `SIZE=530251571` bytes.

Isolated container on WD EX4100 (`--rm --platform linux/arm/v7 --network none --read-only --tmpfs /tmp:rw,nosuid,nodev,size=8m --cap-drop ALL --security-opt no-new-privileges`) reported `Ubuntu 26.04.1 LTS (Resolute Raccoon)`, kernel `getconf PAGESIZE=32768`. Custom `libacl.so.1.1.2302` loaded with `LD_PRELOAD`: `LIBACL_OK`. Container-only file operations printed `CP_OK`, `MV_OK`, `CMP_OK`, listed `test.txt` and `moved.txt`, and printed `TAR_OK`. Container exit code **0**, SSH exit code **0**, `GHCR_IMAGE_OK`.

This completes independent end-to-end verification (GitHub Actions build + publication + NAS pull + actual execution) for the *basic Ubuntu base image*, **not Calibre-Web or APT/Python yet**. Existing local image and running services remain untouched. Next step: isolated package-repository/Python dependency test with networking, then a separate Calibre-Web image.

## Test 38 — Ubuntu apt diagnostic blocked by overly restrictive Linux capabilities (2026-12-12 16:53 local)

In disposable `ghcr.io/traori/ex4100-ubuntu@sha256:401df55e17c6843bfc2e631f56974bb7f45a9ce28931c4b4ec8dfa81239b26ce` ARMv7 container, `apt-get update` **failed with exit code 100** before evaluating package availability, because it was run with `--cap-drop ALL` and `--security-opt no-new-privileges`. APT's drop from root to the `_apt` user failed: `setgroups 65534 failed (EPERM)`, `setegid 65534 failed`, `seteuid 42 failed`, `Method http has died unexpectedly`, `Sub-process http returned an error code (112)`. Container exits nonzero; outer SSH script nonetheless reports exit code 0 because it printed trailing text. No definitive network/repo/Python-package conclusion yet. Source configuration includes `http://ports.ubuntu.com/ubuntu-ports/`, `resolute`, `resolute-updates`, `resolute-backports`, `resolute-security`.

Next step: retry only in a disposable bridge-network container **without `--cap-drop ALL` / no-new-privileges** so APT can perform its routine uid/gid transition; avoid mounts, avoid changing working images, inspect `apt-cache policy` only after a successful `apt-get update`.

## Test 39 — APT succeeds with normal Docker capabilities (2026-12-12 16:55 local)

In disposable ARMv7 container from immutable GHCR digest `sha256:401df55e17c6843bfc2e631f56974bb7f45a9ce28931c4b4ec8dfa81239b26ce`, `apt-get update` **succeeded** using default Docker capabilities and bridge network, fetching 23.6 MB package indexes (26 seconds) for Ubuntu resolute/main/universe/restricted/multiverse plus updates/backports/security. `apt-cache policy` returned available ARMHF candidates: `python3=3.14.3-0ubuntu2`, `python3-venv=3.14.3-0ubuntu2`, `python3-pip=25.1.1+dfsg-1ubuntu2`, `python3-dev=3.14.3-0ubuntu2`, `libxslt1.1=1.1.45-0.1`. No candidate under exact names `libmagic1` or `libxml2`; investigate renamed package names instead of assuming libraries unavailable. `APT_PYTHON_OK`, container exit 0. No packages installed or images changed. Next: use disposable container to inspect package name replacements and actually install/test Python 3.14 + pip/venv before building a distinct Calibre-Web image.

## Test 40 — Ubuntu Python 3.14 runtime, venv/pip and core libraries confirmed on 32KiB EX4100 (2026-12-12 16:58 local)

User executed isolated test container from GHCR Ubuntu 26.04 32K base; `apt-get update -qq` succeeded and `apt-get install -y --no-install-recommends python3 python3-venv python3-pip` succeeded (24 newly installed packages, 2 upgrades **inside disposable container only**, 14.8 MB downloaded). Python resolved to **3.14.4** from resolute-updates; virtual environment `/tmp/ex4100-python-test` created and its pip **25.1.1** worked. Imports `sqlite3`, `ssl`, `hashlib`, `ctypes` all passed (`PYTHON_IMPORTS_OK`). SQLite **3.46.1** and OpenSSL **3.5.5**. Container exit 0 and `PYTHON_314_OK`.

ARMHF package names identified: `libmagic1t64` replaces legacy `libmagic1`; `libxml2-16` replaces legacy `libxml2`; `libxslt1.1` exists. All results relate to the disposable container; no base image change, no Calibre-Web installed or tested yet. Next inspect Calibre-Web Python 3.14 dependencies and attempt in separate disposable test environment before publishing app-specific image.

## Test 41 — Calibre-Web 0.6.27 binary-only pip dependency resolution fails on Flask-Principal (2026-12-12 17:03 local)

In disposable Ubuntu 26.04 ARMv7 GHCR base, Python 3.14.4, pip, and venv installed successfully. `pip install --dry-run --only-binary=:all: calibreweb==0.6.27` reaches PyPI and fetches Calibre-Web wheel metadata but fails while resolving `Flask-Principal>=0.3.2,<0.5.1`, with `No matching distribution found`. Container exit **1**, `CALIBRE_WHEELS_PRUEFEN`; outer SSH exit 0 only because of trailing output. Checked PyPI: Flask-Principal **0.4.0 exists only as source distribution**, explaining why the binary-only resolver excludes it. This **does not establish Calibre-Web incompatibility** with ARMv7/Python 3.14. Next test allow source builds in disposable container, initially only dry-run; further native dependencies may require compilation and page alignment checks. No existing images or services modified.

## Test 42 — Calibre-Web 0.6.27 pip dependency dry-run succeeds on ARMv7 Python 3.14 (2026-12-12 17:08 local)

User executed isolated container from published GHCR Ubuntu 26.04 ARMv7 32-KiB image. Installed Python 3.14.4, pip, `build-essential`, `python3-dev`, `libffi-dev` and `libssl-dev` **within disposable container only**. A `venv` was created. `pip install --dry-run Flask-Principal==0.4.0` succeeded in downloading its source tarball, installing build metadata dependencies and preparing wheel metadata. `pip install --dry-run calibreweb==0.6.27` successfully resolved the whole dependency graph (`Would install ...`) including ARMv7 binary wheels for `lxml==6.1.3`, `cryptography==47.0.0`, `netifaces-plus==0.12.5`, `nh3==0.3.8`, `MarkupSafe==3.0.4`, and source candidates for `tornado==6.5.10`, `regex==2026.1.15`, `cffi==2.1.1`, `Flask-Principal==0.4.0`. Container exit 0, `CALIBRE_DEPENDENCIES_OK`.

**Important:** Pip resolution / dry-run is not a successful installed/runtime application. Native ARMv7 prebuilt wheels may still contain 4-KiB-incongruent ELF segments; next isolate and runtime-test `lxml` extension on EX4100 before attempting full Calibre-Web image. The build toolchain and original GHCR image remain unchanged.

## Test 43 — lxml 6.1.3 ARMv7 prebuilt CPython 3.14 wheel works on real EX4100 32KiB kernel (2026-12-12 17:15 local)

With published Ubuntu 26.04 ARMv7 GHCR base image in disposable bridge-network container, installed Python 3.14 plus venv, then `pip install --only-binary=:all: lxml==6.1.3`. Downloaded `lxml-6.1.3-cp314-cp314-manylinux_2_31_armv7l.whl` (4.7 MB) and installed successfully. Runtime Python `from lxml import etree`; `etree.fromstring(b'<test><item>EX4100</item></test>')`; `root.findtext('item')` printed `XML_RESULT: EX4100`, `LXML_VERSION: (6, 1, 3, 0)`, `LXML_IMPORT_OK`. Container exit 0, `LXML_32K_OK`. This is actual native execution, not just wheel discovery; it does not prove all transitive libraries or remaining native packages work with 32KiB. No changes to working Docker images or NAS services.

## Test 44 — cryptography ARMv7 wheel installs; runtime blocked by missing cffi due to --no-deps (2026-12-12 17:22 local)

In disposable ARMv7 Ubuntu 26.04 base container, Python 3.14/venv installed successfully and `pip install --only-binary=:all: --no-deps cryptography==47.0.0` installed the `cryptography-47.0.0-cp311-abi3-manylinux_2_31_armv7l.whl` (4.3 MB). However `from cryptography.hazmat.primitives import hashes` failed with `ModuleNotFoundError: No module named '_cffi_backend'` during `from cryptography.hazmat.bindings._rust import openssl as rust_openssl`. Container exit 1 / `CRYPTO_TEST_FEHLER`. **This is an incomplete dependency installation caused by explicitly passing `--no-deps`, not evidence of 32KiB ELF failure.** Next test install `cryptography==47.0.0` with dependencies and native build prerequisites for `cffi`, then execute SHA256 hashing, in an isolated disposable container. No production service or original image changed.

## Test 45 — cryptography 47.0.0 plus native cffi succeeds on EX4100 32KiB (2026-12-12 17:26 local)

In disposable ARMv7 Ubuntu 26.04 base container, APT installed Python 3.14/venv/dev and `build-essential libffi-dev ca-certificates`. `pip install cryptography==47.0.0` **with dependencies** succeeded. pip downloaded `cryptography-47.0.0-cp311-abi3-manylinux_2_31_armv7l.whl`, built native ARMv7 wheel `cffi-2.1.1-cp314-cp314-linux_armv7l.whl` from source, and installed `pycparser 3.12`. `import _cffi_backend` printed `CFFI_BACKEND_OK`. Native `cryptography.hazmat.primitives.hashes.SHA256()` on `b'EX4100'` returned `d256a5221688d04ef55baec079faee83e51b3d1753758f552c6d6e4a342cab25`, and `CRYPTOGRAPHY_32K_OK`. Container exit **0**, `CRYPTO_TEST_OK`; SSH exit 0. Thus the missing backend from Test 44 was solely due to the prior `--no-deps` switch. No existing image/service changed.

Next step: full Calibre-Web 0.6.27 installation inside a disposable isolated container (no host library or config mounts, no exposed ports), then basic application imports/CLI diagnostics; native dependencies still need evaluation across the full app.

## Test 46 — Complete Calibre-Web 0.6.27 installation and native Python imports succeed on EX4100 (2026-12-12 17:33 local)

In disposable ARMv7 Docker container from published GHCR Ubuntu 26.04 32K base image, installed Python 3.14, build-essential, python3-dev, libffi-dev, libssl-dev, and Ubuntu 26.04 renamed runtime packages `libmagic1t64`, `libxml2-16`, `libxslt1.1`. Created an isolated virtualenv. `pip install --no-cache-dir calibreweb==0.6.27` **completed successfully**. Source wheels built locally for `Flask-Principal 0.4.0`, `regex 2026.1.15`, `tornado 6.5.10` and `cffi 2.1.1`; downloaded ARMv7 wheels for `lxml 6.1.3`, `cryptography 47.0.0`, `nh3` etc. `python -m pip check`: **No broken requirements found**. Runtime imports for `lxml.etree`, `_cffi_backend`, `cryptography.hazmat.primitives.hashes`, `regex`, `tornado`, `nh3`, and `sqlalchemy` succeeded. Installed package metadata version `calibreweb==0.6.27`. Output `NATIVE_MODULES_OK`, `CALIBRE_WEB_INSTALL_OK`, container exit **0**, SSH exit 0.

This confirms full install + selected native imports on actual EX4100; **Calibre-Web UI startup and access to a Calibre SQLite library are not tested yet**. Test container had no host mounts or published ports; existing images and live services untouched. Next step: reproducible separately tagged Calibre-Web ARMv7 image via GitHub Actions, then isolated NAS runtime tests and optionally non-conflicting web port.

## GitHub Actions Calibre-Web image first publication successful (2026-12-12 17:47 local)

Workflow `ex4100-calibre-web-ghcr.yml` run **48999096883**, job **150711247046**, completed **success**. Built separate ARMv7 Calibre-Web 0.6.27 experimental Docker image using the previously verified Ubuntu 26.04 32K image digest. Build-time output `CALIBRE_WEB_DEPS_OK`. Isolated QEMU `docker run --network none --read-only --tmpfs /tmp --cap-drop ALL --security-opt no-new-privileges` runtime Python smoke test output `CALIBRE_WEB_CI_OK`. Authenticated using default `GITHUB_TOKEN`, GHCR tag **`ghcr.io/traori/ex4100-calibre-web:0.6.27-32k-test`**, immutable registry manifest digest **`sha256:42566807db6a3e7af5fafb7142fe335a93c74d9debdc1ed0efc027c98aa3dae9`**, image ID `sha256:a1bb23fdd9b1c88c9214346747705ae967b0692be05eaeab38d19b94fc5a7970`. Run URL https://github.com/traori/WD-NAS-App-Builder/actions/runs/48999096883 . **Actual EX4100 run of this new Calibre-Web image still pending.** Next test pull by immutable digest and isolated `python`/native imports + `cps --help` if safe; no NAS mounts or port mappings. Do not mix registry digest with Docker image ID.

## Test 47 — GHCR Calibre-Web image runs on physical EX4100 32KiB kernel (2026-12-12 17:49 local)

Pulled anonymously from GHCR using immutable digest `ghcr.io/traori/ex4100-calibre-web@sha256:42566807db6a3e7af5fafb7142fe335a93c74d9debdc1ed0efc027c98aa3dae9`. `docker image inspect` on NAS reported `ID=sha256:42566807db6a3e7af5fafb7142fe335a93c74d9debdc1ed0efc027c98aa3dae9`, `ARCH=arm`, `SIZE=2591701911` bytes (~2.59 GB uncompressed Docker-reported). The isolated `docker run --rm --platform linux/arm/v7 --network none --read-only --tmpfs /tmp:rw,nosuid,nodev,size=16m --cap-drop ALL --security-opt no-new-privileges --entrypoint /opt/calibre-web-venv/bin/python` test printed `PAGESIZE: 32768`, `CALIBREWEB: 0.6.27`, successful imports `lxml.etree`, `_cffi_backend`, `cryptography.hazmat.primitives.hashes`, `regex`, `tornado`, `nh3`, `sqlalchemy`, and `CALIBRE_WEB_32K_OK`. Container exit **0**, `TEST_47_ERFOLGREICH`, SSH exit **0**.

This confirms the published GHCR image is genuinely executable on actual hardware with 32KiB pages. It does NOT yet confirm Calibre-Web's `cps` server can start, HTTP port works, or library operations. Keep existing services untouched. Experimental image is large due to build-essential and dev packages; plan multi-stage image optimization after UI testing.

## Test 48 — cps CLI startup stopped by intentionally read-only root home (2026-12-12 18:02 local)

User ran published digest `ghcr.io/traori/ex4100-calibre-web@sha256:42566807db6a3e7af5fafb7142fe335a93c74d9debdc1ed0efc027c98aa3dae9` with `--network none --read-only --tmpfs /tmp:rw,nosuid,nodev,size=16m --cap-drop ALL --security-opt no-new-privileges` and entrypoint `/opt/calibre-web-venv/bin/cps -h`. Python entered the application import chain `calibreweb.__main__` -> `cps.main` -> `cps.logger` -> `cps.constants`, then `os.makedirs(home_dir)` failed with `OSError: [Errno 30] Read-only file system: '/root/.calibre-web'`. Container exit **1** (`CPS_STARTPROGRAMM_FEHLER`); outer SSH script exit 0 due to trailing reporting. **Not a demonstrated 32KiB ELF failure**; the test's read-only filesystem prevented the app's initial config creation. Next Test 49 repeat isolated `cps -h` with `-e HOME=/tmp` and writable `--tmpfs /tmp` so it may create `/tmp/.calibre-web`. No NAS mounts, no published ports or persistent state.

## Test 49 — Calibre-Web cps CLI runs with writable temporary HOME on EX4100 (2026-12-12 18:11 local)

Repeated Test 48's isolated read-only, `--network none`, `--tmpfs /tmp:rw,nosuid,nodev,size=32m`, `--cap-drop ALL`, `--security-opt no-new-privileges` container using `-e HOME=/tmp` and `--entrypoint /opt/calibre-web-venv/bin/cps ... -h`. Calibre-Web successfully printed full CLI usage `cps.py [-h] [-p path] [-g path] [-c path] [-k path] [-o path] [-v] [-i ip-address] [-m] [-s user:pass] [-l] [-d] [-r]` and help. Container exit **0**, `CPS_STARTPROGRAMM_OK`, SSH exit **0**. Proves imports and CLI entrypoint execute on actual ARMv7 32KiB kernel when writable HOME supplied. No web server or HTTP request tested yet. Next use isolated loopback-only self-test inside container with no published ports, no NAS mounts, ephemeral config on /tmp.

## Test 50 — Calibre-Web actual HTTP server starts and returns 200 on physical EX4100 (2026-12-12 18:17 local)

User executed isolated container from immutable GHCR digest `ghcr.io/traori/ex4100-calibre-web@sha256:42566807db6a3e7af5fafb7142fe335a93c74d9debdc1ed0efc027c98aa3dae9` with `--network none --read-only --tmpfs /tmp:rw,nosuid,nodev,size=64m --cap-drop ALL --security-opt no-new-privileges -e HOME=/tmp`, no NAS mounts or published ports. Within container, Python subprocess ran `cps -p /tmp/calibre-web-test.db -i 127.0.0.1 -m`; internal `urllib.request.urlopen('http://127.0.0.1:8083/')` returned **HTTP_STATUS: 200**, `CALIBRE_WEB_HTTP_OK`. App log: `Calibre-Web: server started on 127.0.0.1:8083`. Test terminated app process and container exited **0**, `CALIBRE_WEB_HTTP_OK`; SSH exit 0. This verifies an actual HTTP server works on real 32KiB ARMv7 hardware, not yet specific page/login UI rendering or Calibre library operations. Keep test data isolated and ports unexposed until separate checks pass.

## Final multi-stage Calibre-Web 0.6.27 ARMv7 release published (2026-12-12 18:31 local)

GitHub Actions workflow `ex4100-calibre-web-release.yml`, run **49003572297**, job **150725768981**, concluded **success**. Separate multi-stage `images/ex4100-calibre-web-32k/Dockerfile` builds compiler/development dependencies only in the builder and copies venv to minimal runtime with UID/GID 1000, `/config` + `/books` volumes, internal port 8083 and healthcheck. QEMU smoke tests passed: `RELEASE_IMPORTS_OK`, `cps -h`, actual `Calibre-Web: server started on 127.0.0.1:8083`, `RELEASE_HTTP_STATUS: 200`, `RELEASE_HTTP_OK`.

Published **`ghcr.io/traori/ex4100-calibre-web:0.6.27-32k`**, immutable manifest digest **`sha256:cda54d3c29521d0f911528da64694e0a3248ddac055f0b098052a8757f894b1b`**, Docker image ID **`sha256:8f5f28b60e16f3188e54fe241d848767e23c6bc2cbd5a438c9cb6b48431a984f`**, uncompressed image size **328,386,045 bytes**, vs experimental image 2,591,701,911 bytes (~87% smaller). Actual NAS test of THIS optimized release is still pending. No existing NAS services were altered by GitHub release. 
