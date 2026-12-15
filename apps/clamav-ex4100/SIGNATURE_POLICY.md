# Isolated signature updates

`clamav-ex4100_ctl.sh config` creates a **private** FreshClam configuration in `Nas_Prog/_clamav-ex4100/config/freshclam.conf`, with signatures in `Nas_Prog/_clamav-ex4100/db`.

`update` is disabled unless `CLAMAV_EX4100_ENABLE_UPDATES=1` is explicitly supplied **after** successful EX4100 hardware checks. Even when enabled, it requires the candidate binary and its own bundled dynamic loader and libraries. It never uses the original WD paths `/usr/bin/freshclam`, `/etc/clamav`, or `/var/lib/clamav`. No cron job is installed by this prototype. The official ClamAV database mirror and standard scripted updates are used with 2 checks per day when polling is later scheduled, not high-frequency download loops.

Signature database revisions (`main`, `daily`, `bytecode`) are independent from the engine package version `1.5.5-1`. Engine updates need a new app package; DB updates do not.

**Known missing prerequisite:** the experimental source compilation must bundle an EX4100-32K-compatible ARMv7 runtime loader and all dynamic dependencies. Until then `update` intentionally fails closed.
