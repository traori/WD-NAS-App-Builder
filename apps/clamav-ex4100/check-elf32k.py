#!/usr/bin/env python3
"""Check ARM32 ELF program headers for a 32KiB Linux page size.

Static gate only, NOT a proof of runtime compatibility. Evaluate interpreter,
all shared libraries, and bundled dependencies separately.
"""
import argparse
import pathlib
import struct
import sys

PAGE = 32768
PT_LOAD = 1
PT_INTERP = 3

def check(path: pathlib.Path):
    data = path.read_bytes()
    if data[:4] != b"\x7fELF" or len(data) < 52:
        return ["not an ELF file or truncated ELF header"]
    if data[4] != 1:
        return ["not 32-bit ELF (ARMv7 requires ELFCLASS32)"]
    if data[5] not in (1, 2):
        return ["unknown ELF endianness"]
    end = "<" if data[5] == 1 else ">"
    machine = struct.unpack_from(end + "H", data, 18)[0]
    errs = [] if machine == 40 else [f"not ARM ELF (e_machine={machine})"]
    phoff = struct.unpack_from(end + "I", data, 28)[0]
    entsize, count = struct.unpack_from(end + "HH", data, 42)
    if entsize < 32 or phoff + entsize * count > len(data):
        return errs + ["invalid program header table"]
    loads = 0
    for i in range(count):
        off = phoff + i * entsize
        typ, poff, vaddr, _, filesz, _, _, align = struct.unpack_from(end + "IIIIIIII", data, off)
        if typ == PT_INTERP:
            if poff + filesz > len(data):
                errs.append("PT_INTERP outside file")
            else:
                interpreter = data[poff:poff + filesz].split(b"\x00", 1)[0].decode("utf-8", "replace")
                print(f"  interpreter: {interpreter} (must be checked as a separate ELF)")
        if typ != PT_LOAD:
            continue
        loads += 1
        print(f"  PT_LOAD[{i}] offset=0x{poff:x} vaddr=0x{vaddr:x} align=0x{align:x}")
        if (vaddr - poff) % PAGE != 0:
            errs.append(f"PT_LOAD[{i}] vaddr/offset not congruent to 32KiB")
        if align < PAGE:
            errs.append(f"PT_LOAD[{i}] p_align smaller than 32KiB")
    if not loads:
        errs.append("no PT_LOAD segments")
    return errs

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("paths", nargs="+", type=pathlib.Path)
    args = parser.parse_args()
    failed = False
    for path in args.paths:
        print(f"{path}:")
        try:
            errors = check(path)
        except (OSError, ValueError, struct.error) as exc:
            errors = [str(exc)]
        if errors:
            failed = True
            for error in errors:
                print(f"  FAIL: {error}")
        else:
            print("  Static PT_LOAD gate PASS; actual NAS runtime/dependencies still untested")
    return 1 if failed else 0

if __name__ == "__main__":
    sys.exit(main())
