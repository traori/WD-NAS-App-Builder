# Original WD Anti-Virus Essentials package

Upload `WDMyCloudEX4100_clamAV_1.44.bin` here using **Git LFS**, not the GitHub web upload: the 220 MB binary exceeds GitHub's regular file limits. This directory is reserved for offline inspection of the original vendor package and does not participate in the build.

Windows (Git for Windows + Git LFS):

```powershell
git clone --branch feature/ex4100-clamav-1.5.5 https://github.com/traori/WD-NAS-App-Builder.git
cd WD-NAS-App-Builder
git lfs install
git lfs track "apps/clamav-ex4100/vendor-original/*.bin"
Copy-Item "C:\\Pfad\\WDMyCloudEX4100_clamAV_1.44.bin" "apps/clamav-ex4100/vendor-original/"
git add .gitattributes apps/clamav-ex4100/vendor-original/WDMyCloudEX4100_clamAV_1.44.bin
git commit -m "Add original WD antivirus package for offline analysis (LFS)"
git push origin feature/ex4100-clamav-1.5.5
```

**Alternative without Git/Git LFS:** attach the 220 MB `.bin` to a GitHub Release (release assets support larger files than ordinary repository uploads) and send the release URL. Avoid publishing this file if WD's redistribution terms prohibit it. Never install or execute an uninspected vendor package on the NAS.
