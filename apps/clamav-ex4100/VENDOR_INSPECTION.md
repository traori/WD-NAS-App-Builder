# Original WD Anti-Virus Essentials 1.44 package: offline inspection

The vendor file could not be downloaded from the analysis environment on 2026-12-13 (network/DNS restrictions). Therefore its contents, bundled engine version, architecture and signature age **have not yet been verified**.

Direct package URL:
https://downloads.mycloud.com/os5-apps/apps/GZA/GZA_WDMyCloudEX4100/clamAV/WDMyCloudEX4100_clamAV_1.44.bin

On Windows, download the file **without installing it**, then in PowerShell:

```powershell
curl.exe -L --fail --retry 3 "https://downloads.mycloud.com/os5-apps/apps/GZA/GZA_WDMyCloudEX4100/clamAV/WDMyCloudEX4100_clamAV_1.44.bin" -o WDMyCloudEX4100_clamAV_1.44.bin
python .\analyze_vendor_bin.py .\WDMyCloudEX4100_clamAV_1.44.bin --report .\clamav_vendor_report.json
```

The Python script uses only the standard library. It does not execute install scripts or extract files, only inventories recognizable embedded tar/zip archives and selected small script/config contents. It does not handle every proprietary WD package wrapper and does not prove that the binary is safe. SHA256 is included to track the exact specimen.

Review `clamav_vendor_report.json` before using any candidate vendor installer. The report may contain installation paths and system configuration, so review before publishing it. Do not copy signature databases into the installed vendor app or replace active services yet.

Next checks: vendor package structure, bundled ClamAV engine and database versions, path layout, service startup, 32 KiB-compatible binaries, reversible freshclam integration.
