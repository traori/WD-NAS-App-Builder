# WD EX4100 — Ubuntu 26.04 (32-KiB-kompatible libacl)

**NAS-Test 35 erfolgreich (2026-12-12).** Dies sind die reproduzierbaren Dockerfile-Bauanweisungen. Das tatsaechlich auf dem NAS gebaute Docker-Image **liegt noch lokal auf dem NAS** und ist **noch nicht zu GHCR gepusht**.

- NAS-Image: `ex4100-ubuntu:26.04-32k`
- Vollstaendige Image-ID: `sha256:67ad6c5eecde87d2800cbff3c84eb674ea5af8a093641ff13311e977d632555a`
- Image-Architektur: `arm` (ARMv7-Laufzeit auf EX4100)
- Image-Groesse: `408357354` Bytes
- Custom-Bibliothek: `libacl.so.1.1.2302`, 216824 Bytes
- NAS-seitige SHA256 der Bibliothek: `abbf0e9615eb12c8140b8cf63dc84c30b5ba41030bf7cd08f173959eed23ebcb`
- GitHub Actions fuer die Bibliothek: Run `48990350948`, Artifact `16624065428`.

Die binaere `libacl.so.1.1.2302` ist **absichtlich nicht im Git-Repository enthalten**. Sie stammt aus dem eigens erstellten ARMv7-Workflow; der erfolgreiche Workflow-Artefakt-Download erfordert ggf. GitHub-Anmeldung.

## Reproduzieren

Binaere Bibliothek aus GitHub Actions herunterladen und in denselben Ordner wie die Dockerfile legen. SHA256 zuerst pruefen. Dann auf ARMv7 bauen:

```sh
docker build --network none -t ex4100-ubuntu:26.04-32k .
```

Dieser Dockerfile entspricht dem im erfolgreichen NAS-Test 35 benutzten Dockerfile. Die `RUN`-Pruefungen und der isolierte Container-Test ergaben `CP_MV_TAR_OK`, `getconf PAGESIZE=32768`. Kein vorhandenes Docker-Image oder laufender Dienst wurde geaendert.

## Veroeffentlichung des existierenden NAS-Images (separater Schritt)

Das **bereits gebaute** NAS-Image laesst sich ohne erneuten Build zu GHCR pushen:

```sh
docker tag ex4100-ubuntu:26.04-32k ghcr.io/traori/ex4100-ubuntu:26.04-32k
docker push ghcr.io/traori/ex4100-ubuntu:26.04-32k
```

Davor `docker login ghcr.io -u traori` interaktiv vornehmen; dazu ist ein geeignetes GitHub-Token mit `write:packages` erforderlich. **Token niemals in SSH-Logs, Shell-Skripte oder GitHub-Commits schreiben.** Nach dem Push muessen Paket-Sichtbarkeit und Digest auf GitHub kontrolliert werden. Diese README behauptet keine bereits erfolgte Registry-Veroeffentlichung.

## Grenzen

Nur die Grundfunktionen und `libacl` wurden auf dem 32-KiB-Kernel getestet. Calibre-Web, APT/Python und weitere ARMv7-Pakete sind noch nicht validiert. Bestehende produktive NAS-Container nicht anfassen.

## GitHub Actions: build and publish to GHCR without a personal token

The separate workflow [`ex4100-ubuntu-26.04-ghcr.yml`](../../.github/workflows/ex4100-ubuntu-26.04-ghcr.yml) automatically cross-builds `attr` and `libacl`, validates ARM ELF32 32-KiB-congruent PT_LOAD segments, assembles and smoke-tests a new ARMv7 Ubuntu image, and **only then** uses GitHub's built-in `GITHUB_TOKEN` (`packages: write`) to push to `ghcr.io/traori/ex4100-ubuntu:26.04-32k`. It does not need any personal access token. The publish workflow operates only in the experimental test branch, and the original on-NAS image remains untouched.

Initial workflow run: [48993098191](https://github.com/traori/WD-NAS-App-Builder/actions/runs/48993098191). **Run result: SUCCESS; GHCR push confirmed by job log.** GHCR package visibility defaults can be private; a logged-in owner can change visibility in the package settings after publication if desired. Docker image digest and ID may differ from the locally built NAS reference due to rebuilding.

## First GHCR publication result (2026-12-12)

Workflow run [48993098191](https://github.com/traori/WD-NAS-App-Builder/actions/runs/48993098191): **completed/success**. ELF audit, Docker ARMv7 build, `CP_MV_TAR_OK` smoke test and GitHub Container Registry login all succeeded. Registry push output:

```
ghcr.io/traori/ex4100-ubuntu:26.04-32k
Registry digest: sha256:401df55e17c6843bfc2e631f56974bb7f45a9ce28931c4b4ec8dfa81239b26ce
GitHub-built image ID: sha256:1fa49833619582e9f0fd966f1dbfe63ad25b6d6204acb0def7660303e3de1637
```

This is a **rebuilt image**, not the byte-for-byte identical original image previously built on the EX4100 (`sha256:67ad6c5eecde...`). GHCR visibility might default to **private**; if a public anonymous pull is desired, set the package visibility accordingly using GitHub settings and test separately. The container has **not yet been pulled and verified on the NAS from GHCR**.
