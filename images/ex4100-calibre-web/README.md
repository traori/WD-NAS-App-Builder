# WD EX4100: Ubuntu 26.04 + Calibre-Web (experimentell)

Ziel: Ein **neues** ARMv7-Docker-Image mit Ubuntu 26.04 und Calibre-Web 0.6.27. **Keine Veraenderung** an Pauls Docker Engine, bestehenden Images, Containern, Portainer, Nginx oder produktiven Buchbibliotheken.

## Reihenfolge

1. Manuelles GitHub-Actions-Experiment `.github/workflows/ex4100-libacl-armv7-32k.yml` ausfuehren. Momentan **noch nicht ausgefuehrt/validiert**.
2. Build-Log pruefen. Die `libacl.so` muss ARM ELF32 sein, alle PT_LOAD-Segmente muessen zu 32 KiB kongruent liegen und mindestens 32 KiB ausgerichtet sein.
3. Quell- und Ubuntu-ABI-Kompatibilitaet separat pruefen. Der Workflow baut den GNU-Upstream-Stand 2.3.2, nicht das Ubuntu-patchgleiche Quellpaket 2.3.2-2.
4. Eine **getestete** `libacl.so.1.1.2302` in dieses Verzeichnis neben `Dockerfile` legen. **Nicht** die defekte Bibliothek aus dem offiziellen Ubuntu-Image verwenden. Die Build-Artefaktdatei kann zunaechst einen anderen Versions-Suffix haben; nicht blind umbenennen oder in Produktion uebernehmen, sondern SONAME, Symbols und benoetigte glibc-Versionen vergleichen.
5. Erst danach ein **eigenstaendiges neues** Image erzeugen, moeglichst auf einer externen ARMv7 Build-Umgebung (oder ueber die vorhandene Docker Engine nach kontrollierter Testphase).
6. Die neue Image-Version mit `check_image.py` auf der EX4100 lesen, vor einem isolierten Start.
7. In einem Container ohne NAS-Mounts erst `cp`, `mv`, `tar`, Python, `cps --help` testen. Danach mit einer *synthetischen* Calibre-Buchdatenbank und nur internem Netzwerk die Weboberflaeche pruefen.

## Geplanter Build (noch nicht freigegeben)

```sh
docker build --platform linux/arm/v7 -t ex4100-calibre-web:0.6.27-test images/ex4100-calibre-web
```

Der Dockerfile-Build kann scheitern, wenn native Python-Abhaengigkeiten fuer ARMv7 nicht als Wheels verfuegbar sind oder Ubuntu-Pakete weitere 32-KiB-inkompatible Binaries enthalten. Das ist zum aktuellen Zeitpunkt **ungeprueft**. Calibre Desktop, E-Book-Konvertierung, kepubify, ImageMagick/Ghostscript sind **nicht** Teil dieser minimalen Calibre-Web-Version.

Upstream: https://github.com/janeczku/calibre-web/releases (Version 0.6.27, Stand 2026-12-12).
Die erstmaligen Calibre-Web-Anmeldedaten laut Upstream muessen vor jeder Freigabe des Webinterfaces geaendert werden. Bis dahin **keine NAS-Ports veroeffentlichen**.
