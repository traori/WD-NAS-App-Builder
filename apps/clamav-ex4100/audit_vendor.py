#!/usr/bin/env python3
"""Read-only static review of WD Anti-Virus Essentials release asset.

Does not execute binaries, scripts, installers, or connect to update servers.
Reports small scripts/configuration as an ephemeral Actions artifact, not stdout.
"""
import argparse
import hashlib
import io
import json
from pathlib import Path
import re
import struct
import tarfile

PAGE = 32768
SCRIPT_SUFFIXES = (".sh", ".rc", ".conf", ".xml")
PROGRAMS = ("clamav/bin/", "clamav/lib/")
DBS = ("clamav/db/main.cvd", "clamav/db/daily.cld", "clamav/db/daily.cvd", "clamav/db/bytecode.cvd")
VERSION_RE = re.compile(rb"(?:ClamAV|clamav)[ /-]?(?:v)?[0-9]+\.[0-9]+(?:\.[0-9]+)?", re.I)


def elf(data):
    if data[:4] != b"\x7fELF" or len(data) < 52:
        return None
    endian = "<" if data[5] == 1 else ">"
    if data[5] not in (1, 2):
        return {"error": "unknown ELF byte order"}
    result = {"bits": 32 if data[4] == 1 else 64, "machine": struct.unpack_from(endian + "H", data, 18)[0], "loads": []}
    if data[4] != 1:
        return result
    phoff = struct.unpack_from(endian + "I", data, 28)[0]
    entrysize, count = struct.unpack_from(endian + "HH", data, 42)
    if entrysize < 32 or phoff + count * entrysize > len(data):
        result["error"] = "invalid ELF program headers"
        return result
    for i in range(count):
        fields = struct.unpack_from(endian + "IIIIIIII", data, phoff + entrysize * i)
        ptype, off, vaddr, _, size, _, _, align = fields
        if ptype == 3 and off + size <= len(data):
            result["interpreter"] = data[off:off + size].split(b"\0")[0].decode("utf-8", "replace")
        if ptype == 1:
            result["loads"].append({"offset": off, "vaddr": vaddr, "alignment": align,
                                    "page32k_ok": align >= PAGE and (vaddr - off) % PAGE == 0})
    result["static_page32k_ok"] = bool(result["loads"]) and all(x["page32k_ok"] for x in result["loads"])
    result["version_hints"] = sorted(set(x.decode("latin1") for x in VERSION_RE.findall(data)))[:25]
    return result


def cvd(data):
    hdr = data[:512].split(b"\0", 1)[0].decode("ascii", "replace")
    if hdr.startswith("ClamAV-VDB:"):
        parts = hdr.split(":")
        return {"format": "ClamAV-VDB", "build_time": parts[1] if len(parts) > 1 else None,
                "database_version": parts[2] if len(parts) > 2 else None,
                "signatures": parts[3] if len(parts) > 3 else None,
                "required_flevel": parts[4] if len(parts) > 4 else None}
    return {"format": "unrecognized", "header_prefix": hdr[:55]}


def inspect(path):
    report = {"filename": path.name, "sha256": hashlib.sha256(path.read_bytes()).hexdigest(),
              "bytes": path.stat().st_size, "entries": [], "elf_files": {}, "databases": {}, "scripts": {}}
    with tarfile.open(fileobj=io.BytesIO(path.read_bytes()[204:]), mode="r:*") as archive:
            for member in archive:
                if not member.isfile():
                    continue
                name = member.name
                report["entries"].append({"name": name, "size": member.size})
                if name.lower().startswith(PROGRAMS) or name.lower() in DBS or (name.startswith("clamAV/") and name.endswith(SCRIPT_SUFFIXES)):
                    member_file = archive.extractfile(member)
                    if member_file is None:
                        continue
                    if name.lower() in DBS:
                        report["databases"][name] = cvd(member_file.read(512))
                    elif name.lower().startswith(PROGRAMS):
                        data = member_file.read(min(member.size, 8_000_000))
                        report["elf_files"][name] = elf(data) or {"format": "non-ELF", "size": member.size}
                    elif member.size <= 120000:
                        report["scripts"][name] = member_file.read().decode("utf-8", "replace")
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("package", type=Path)
    parser.add_argument("--out", type=Path, default=Path("vendor_detailed_report.json"))
    args = parser.parse_args()
    result = inspect(args.package)
    args.out.write_text(json.dumps(result, indent=2, ensure_ascii=False), encoding="utf-8")
    print("SHA256:", result["sha256"])
    print("entries:", len(result["entries"]))
    for name, db in result["databases"].items():
        print("DATABASE", name, json.dumps(db))
    for name, obj in result["elf_files"].items():
        print("ELF", name, "bits", obj.get("bits"), "machine", obj.get("machine"),
              "32K static", obj.get("static_page32k_ok"), "version hints", obj.get("version_hints"))
    print("Recorded scripts/configs:", ", ".join(sorted(result["scripts"])))
    print("Detailed report is an Actions artifact (not checked into the repository).")


if __name__ == "__main__":
    main()
