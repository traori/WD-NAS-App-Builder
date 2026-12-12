#!/usr/bin/env python3
"""Streaming read-only Docker image ELF/page-size audit. No container execution."""
import argparse
import json
import os
import re
import struct
import subprocess
import sys
import tarfile
from collections import Counter

PT_LOAD = 1
PT_INTERP = 3
PT_DYNAMIC = 2
EM_ARM = 40
BLOB_RE = re.compile(r"^blobs/sha256/[0-9a-f]{64}$")

def elf_info(blob, page_size):
    if len(blob) < 52 or blob[:4] != b'\x7fELF':
        return None
    klass, data = blob[4], blob[5]
    if klass not in (1, 2) or data not in (1, 2):
        return {"error": "unsupported ELF class or encoding"}
    endian = '<' if data == 1 else '>'
    try:
        if klass == 1:
            machine = struct.unpack_from(endian + 'H', blob, 18)[0]
            phoff = struct.unpack_from(endian + 'I', blob, 28)[0]
            phentsize, phnum = struct.unpack_from(endian + 'HH', blob, 42)
            fmt, phmin = endian + 'IIIIIIII', 32
        else:
            machine = struct.unpack_from(endian + 'H', blob, 18)[0]
            phoff = struct.unpack_from(endian + 'Q', blob, 32)[0]
            phentsize, phnum = struct.unpack_from(endian + 'HH', blob, 54)
            fmt, phmin = endian + 'IIQQQQQQ', 56
        if phentsize < phmin or phoff + phentsize * phnum > len(blob):
            return {"error": "invalid program header table", "machine": machine}
        segments, interpreter, has_dynamic = [], None, False
        for i in range(phnum):
            vals = struct.unpack_from(fmt, blob, phoff + i * phentsize)
            if klass == 1:
                p_type, p_offset, p_vaddr, _, p_filesz, _, _, p_align = vals
            else:
                p_type, _, p_offset, p_vaddr, _, p_filesz, _, p_align = vals
            if p_type == PT_LOAD:
                segments.append({"offset": p_offset, "vaddr": p_vaddr, "align": p_align,
                                 "congruent": (p_vaddr - p_offset) % page_size == 0})
            elif p_type == PT_INTERP and p_offset + p_filesz <= len(blob) and p_filesz < 4096:
                interpreter = blob[p_offset:p_offset + p_filesz].split(b'\0')[0].decode('utf-8', 'replace')
            elif p_type == PT_DYNAMIC:
                has_dynamic = True
        return {"class": "ELF32" if klass == 1 else "ELF64", "machine": machine,
                "interpreter": interpreter, "has_dynamic": has_dynamic,
                "segments": segments, "page_size_incongruent": any(not s['congruent'] for s in segments),
                "small_load_alignment": any(s['align'] < page_size for s in segments)}
    except (struct.error, OverflowError, ValueError):
        return {"error": "malformed ELF headers"}

def run(cmd):
    proc = subprocess.run(cmd, check=False, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
    if proc.returncode:
        raise RuntimeError(f"command failed ({proc.returncode}): {' '.join(cmd)}\n{proc.stderr.strip()}")
    return proc.stdout

def inspect_image(image):
    details = json.loads(run(['docker', 'image', 'inspect', image]))[0]
    return {"id": details.get('Id'), "architecture": details.get('Architecture'),
            "os": details.get('Os'), "variant": details.get('Variant'),
            "entrypoint": details.get('Config', {}).get('Entrypoint'),
            "cmd": details.get('Config', {}).get('Cmd')}

def normalize_path(name):
    while name.startswith('./'):
        name = name[2:]
    return name.lstrip('/')

def candidate_layer(name):
    return name == 'layer.tar' or name.endswith('/layer.tar') or bool(BLOB_RE.fullmatch(name))

def scan_layer(stream, entries, counts, page_size, max_binary_size):
    # OCI blob candidates may contain JSON configs/manifests, not tar layers.
    try:
        layer = tarfile.open(fileobj=stream, mode='r|*')
    except (tarfile.ReadError, EOFError):
        return False
    with layer:
        for entry in layer:
            name = normalize_path(entry.name)
            parent, base = os.path.split(name)
            if base.startswith('.wh.'):
                if base == '.wh..wh..opq':
                    prefix = parent + '/' if parent else ''
                    for old in list(entries):
                        if old.startswith(prefix):
                            del entries[old]
                else:
                    entries.pop(os.path.join(parent, base[4:]), None)
                continue
            if entry.isfile():
                if entry.size > max_binary_size:
                    counts['oversize_files_skipped'] += 1
                    entries.pop(name, None)
                    continue
                handle = layer.extractfile(entry)
                if handle is None:
                    continue
                info = elf_info(handle.read(), page_size)
                if info:
                    entries[name] = info
                else:
                    entries.pop(name, None)
            elif entry.issym() or entry.islnk():
                entries.pop(name, None)
    return True

def scan(image, page_size, limit, max_binary_size):
    # Read docker's tar stream directly; /tmp does not hold a complete copy.
    proc = subprocess.Popen(['docker', 'image', 'save', image],
                            stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, bufsize=0)
    entries, counts = {}, Counter()
    try:
        with proc.stdout:
            with tarfile.open(fileobj=proc.stdout, mode='r|*') as archive:
                for member in archive:
                    name = normalize_path(member.name)
                    if not member.isfile() or not candidate_layer(name):
                        continue
                    handle = archive.extractfile(member)
                    if handle is not None and scan_layer(handle, entries, counts, page_size, max_binary_size):
                        counts['layers_examined'] += 1
        rc = proc.wait()
        if rc:
            raise RuntimeError(f'docker image save failed with exit code {rc}')
    except BaseException:
        if proc.poll() is None:
            proc.kill()
        proc.wait()
        raise
    if not counts['layers_examined']:
        raise RuntimeError('No Docker or OCI image layers found in streamed archive')
    issues, warnings = [], []
    for path, info in sorted(entries.items()):
        counts['elf_files'] += 1
        if info.get('error'):
            counts['invalid_elf'] += 1
            warnings.append({'path': path, **info})
        else:
            counts['elf32_arm' if info['class'] == 'ELF32' and info['machine'] == EM_ARM else 'other_elf'] += 1
            if info['page_size_incongruent']:
                counts['incongruent'] += 1
                issues.append({'path': path, **info})
            elif info['small_load_alignment']:
                counts['small_alignment_only'] += 1
                warnings.append({'path': path, **info})
    return {'counts': dict(counts), 'incongruent': issues[:limit], 'warnings': warnings[:limit],
            'truncated_output': len(issues) > limit or len(warnings) > limit,
            'note': ('ELF congruence is a static indicator, not an execution guarantee. '
                     'No full-image temporary file used; oversized files and unusual image formats may be skipped.')}

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('image', help='locally available image; never pulled automatically')
    parser.add_argument('--page-size', type=int, default=32768)
    parser.add_argument('--limit', type=int, default=40)
    parser.add_argument('--max-binary-mb', type=int, default=64)
    parser.add_argument('--output', help='optional JSON report file')
    args = parser.parse_args()
    if args.page_size <= 0 or args.max_binary_mb <= 0 or args.limit < 0:
        parser.error('page-size and max-binary-mb must be positive; limit >= 0')
    try:
        result = {'image': args.image, 'page_size': args.page_size, 'image_metadata': inspect_image(args.image),
                  'elf_audit': scan(args.image, args.page_size, args.limit, args.max_binary_mb * 1024 * 1024)}
        serialized = json.dumps(result, indent=2, ensure_ascii=False)
        print(serialized)
        if args.output:
            with open(args.output, 'w', encoding='utf-8') as file:
                file.write(serialized + '\n')
    except (OSError, RuntimeError, tarfile.TarError, ValueError, KeyError) as exc:
        print('ERROR:', exc, file=sys.stderr)
        return 2
    return 0

if __name__ == '__main__':
    sys.exit(main())
