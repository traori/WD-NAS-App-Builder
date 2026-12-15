#!/usr/bin/env python3
"""Read-only WD .bin archive inventory. Runs no installer and extracts no files."""
import argparse
import hashlib
import io
import json
from pathlib import Path
import re
import tarfile
import zipfile

MATCH = re.compile(r"clam|fresh|sigtool|\.cvd$|\.cld$|\.conf$|\.sh$|apkg|update|scan", re.I)


def inspect(path):
    data = path.read_bytes()
    result = {
        "filename": str(path),
        "bytes": len(data),
        "sha256": hashlib.sha256(data).hexdigest(),
        "archives": [],
    }
    offsets = {0}
    for magic in (b"\x1f\x8b\x08", b"BZh", b"\xfd7zXZ\x00", b"PK\x03\x04"):
        start = 0
        while len(offsets) < 200:
            pos = data.find(magic, start)
            if pos < 0:
                break
            offsets.add(pos)
            start = pos + 1
    for offset in sorted(offsets):
        stream = io.BytesIO(data[offset:])
        try:
            with tarfile.open(fileobj=stream, mode="r:*") as archive:
                files = []
                for item in archive.getmembers():
                    if item.isfile() and MATCH.search(item.name):
                        entry = {"path": item.name, "size": item.size}
                        if item.size <= 64000 and (item.name.endswith((".sh", ".rc", ".conf", ".cfg"))):
                            fp = archive.extractfile(item)
                            if fp:
                                entry["text"] = fp.read().decode("utf-8", "replace")
                        files.append(entry)
                result["archives"].append({"format": "tar", "offset": offset, "total": len(archive.getmembers()), "files": files})
                continue
        except (tarfile.TarError, ValueError, OSError, EOFError):
            pass
        try:
            stream.seek(0)
            with zipfile.ZipFile(stream) as archive:
                if archive.testzip() is not None:
                    continue
                files = []
                for item in archive.infolist():
                    if not item.is_dir() and MATCH.search(item.filename):
                        files.append({"path": item.filename, "size": item.file_size})
                result["archives"].append({"format": "zip", "offset": offset, "total": len(archive.infolist()), "files": files})
        except (zipfile.BadZipFile, ValueError, OSError, EOFError):
            pass
    if not result["archives"]:
        result["warning"] = "No tar/zip archive found; examine vendor format separately."
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("package", type=Path)
    parser.add_argument("--report", type=Path, default=Path("clamav_vendor_report.json"))
    args = parser.parse_args()
    if not args.package.is_file():
        parser.error("Package not found: " + str(args.package))
    result = inspect(args.package)
    args.report.write_text(json.dumps(result, indent=2, ensure_ascii=False), encoding="utf-8")
    print("SHA256:", result["sha256"])
    print("Archives:", len(result["archives"]))
    for archive in result["archives"]:
        print(archive["format"], "@", archive["offset"], "entries:", archive["total"], "relevant:", len(archive["files"]))
    print("Report:", args.report)


if __name__ == "__main__":
    main()
