# EX4100 Image-Kompatibilitaetspruefer (experimentell)

Prueft lokale Docker-Images anhand von Image-Metadaten und ELF-Programm-Headern. **Startet keine Container** und veraendert weder Pauls Docker-App noch Portainer oder vorhandene Volumes.

```bash
python3 tests/image-compatibility/check_image.py ubuntu:26.04
python3 tests/image-compatibility/check_image.py alpine:3.25 --limit 25
```

Voraussetzungen: Python 3 (Standardbibliothek) und Docker CLI; das Image muss bereits lokal liegen. Es findet **kein automatisches Pull** statt. Die aktuelle Streaming-Version (v0.2) liest `docker image save` direkt ueber stdout. Es wird keine vollstaendige temporaere Image-Kopie unter `/tmp` abgelegt. Das Archiv und dessen Layer werden sequenziell untersucht; der Python-Prozess speichert lediglich Metadaten und den Inhalt jeweils einer geprueften Datei bis zum konfigurierten Grenzwert (standardmaessig 64 MiB) im RAM. Docker selbst kann intern Speicherplatz benoetigen.

Ausgabe: JSON mit Image-Architektur, Entrypoint, CMD, Anzahl gefundener ELF-Dateien, unpassenden PT_LOAD-Segmenten und Warnungen. `incongruent` bedeutet `(p_vaddr-p_offset) % 32768 != 0`; dies ist ein starker Hinweis auf ein 32-KiB-Problem. `small_alignment_only` ist **nur eine Warnung**, wenn trotz kleiner ELF-Ausrichtung die Segmentlage kongruent ist. `other_elf` deutet auf andere Architektur hin. Die statische Untersuchung garantiert keine Lauffaehigkeit; fehlende Bibliotheken, Kernel-Features und andere Fehler bleiben moeglich.

Grenzen: Dateien ueber 64 MiB standardmaessig uebersprungen; Symlinks/Hardlinks, komplexe Layer-Whiteouts und manche OCI-Varianten nicht vollstaendig abgedeckt. Bei einem OCI-Archiv erkennt der Streaming-Scanner Layer durch ihren tar-Inhalt, ohne das OCI-Manifest vorab vollstaendig auszuwerten; Images mit ungewoehnlichen Layouts sind deshalb nur eingeschraenkt geprueft. Der Test wird auf dem NAS per `docker image save` als Lesestrom ausgefuehrt und kann bei sehr grossen Images CPU/RAM beanspruchen. Der Matcher fuer OCI-Blob-Dateien unter `blobs/sha256/` ist bewusst auf SHA256 begrenzt. Bei `--output bericht.json` wird ein JSON-Bericht gespeichert. Ein Image muss nicht automatisch ein passendes `linux/arm/v7`-Registry-Manifest haben, nur weil lokal `Architecture=arm` angezeigt wird; bei Bedarf `docker manifest inspect IMAGE` pruefen.

Streaming-Version 0.2 wurde mit kuenstlichem OCI-Archiv und zwei Layern lokal getestet; der Test auf echter EX4100 steht noch aus.\n\nBisherige WD-EX4100-Ergebnisse (12.12.2026):
- Alpine 3.17 ARMv7: laeuft.
- Alpine 3.25 ARMv7: Loader mit nicht kongruentem PT_LOAD, Exit 139.
- Ubuntu 26.04.1 ARMv7: Shell/glibc erfolgreich, Exit 0.
- QNAP-Web-Base (Ubuntu 22.04.5): Shell und `nginx -v` erfolgreich, Exit 0; HTTP-Server nicht geprueft.

Keine Docker-TCP-API aktivieren. Vor einem produktiven Einsatz ist ein isolierter Laufzeittest erforderlich.

## WD EX4100 hardware validation: Test 19 (2026-12-12 15:38)

Streaming checker from fixed commit `1dce8ff1f63b08be14472c4e161dbe28081e1ef5` was downloaded and executed via Python 3.9.2:

```sh
python3 /tmp/ex4100_check_image_v02.py alpine:3.25 --page-size 32768 --limit 0
```

Observed OCI `layers_examined=1`, `elf_files=17`, `elf32_arm=17`, `small_alignment_only=6`, `incongruent=11`, exit code **0**, and the v0.2 text `No full-image temporary file used`. This confirms actual use of the streaming implementation on EX4100. `--limit 0` hides detailed offending-file records but retains counts. The previous Test 18 used an older script and should not be cited as streaming validation. Next: test `ubuntu:26.04` with the same fixed checker and compare ELF counts.
