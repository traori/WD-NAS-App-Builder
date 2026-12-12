# EX4100 Image-Kompatibilitaetspruefer (experimentell)

Prueft lokale Docker-Images anhand von Image-Metadaten und ELF-Programm-Headern. **Startet keine Container** und veraendert weder Pauls Docker-App noch Portainer oder vorhandene Volumes.

```bash
python3 tests/image-compatibility/check_image.py ubuntu:26.04
python3 tests/image-compatibility/check_image.py alpine:3.25 --limit 25
```

Voraussetzungen: Python 3 (Standardbibliothek) und Docker CLI; das Image muss bereits lokal liegen. Es findet **kein automatisches Pull** statt. Der Befehl `docker image save` erzeugt intern eine temporaere Image-Kopie, die auf dem NAS erheblichen Speicherplatz belegen kann. Vor umfangreichen Images freien Temp-Speicher kontrollieren.

Ausgabe: JSON mit Image-Architektur, Entrypoint, CMD, Anzahl gefundener ELF-Dateien, unpassenden PT_LOAD-Segmenten und Warnungen. `incongruent` bedeutet `(p_vaddr-p_offset) % 32768 != 0`; dies ist ein starker Hinweis auf ein 32-KiB-Problem. `small_alignment_only` ist **nur eine Warnung**, wenn trotz kleiner ELF-Ausrichtung die Segmentlage kongruent ist. `other_elf` deutet auf andere Architektur hin. Die statische Untersuchung garantiert keine Lauffaehigkeit; fehlende Bibliotheken, Kernel-Features und andere Fehler bleiben moeglich.

Grenzen: Dateien ueber 64 MiB standardmaessig uebersprungen; Symlinks/Hardlinks, komplexe Layer-Whiteouts und manche OCI-Varianten nicht vollstaendig abgedeckt. Bei `--output bericht.json` wird ein JSON-Bericht gespeichert. Ein Image muss nicht automatisch ein passendes `linux/arm/v7`-Registry-Manifest haben, nur weil lokal `Architecture=arm` angezeigt wird; bei Bedarf `docker manifest inspect IMAGE` pruefen.

Bisherige WD-EX4100-Ergebnisse (12.12.2026):
- Alpine 3.17 ARMv7: laeuft.
- Alpine 3.25 ARMv7: Loader mit nicht kongruentem PT_LOAD, Exit 139.
- Ubuntu 26.04.1 ARMv7: Shell/glibc erfolgreich, Exit 0.
- QNAP-Web-Base (Ubuntu 22.04.5): Shell und `nginx -v` erfolgreich, Exit 0; HTTP-Server nicht geprueft.

Keine Docker-TCP-API aktivieren. Vor einem produktiven Einsatz ist ein isolierter Laufzeittest erforderlich.
