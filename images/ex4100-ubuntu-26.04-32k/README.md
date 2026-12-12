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
