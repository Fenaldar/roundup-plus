"""Explicit local inputs only. Never unpack archives."""
import os
import re
import stat
import struct
import zipfile
from pathlib import Path

MIB = 1024**2
MESSAGE, TOTAL, ARCHIVE = 32*MIB, 512*MIB, 256*MIB


def require(ok, reason="Ungültige Eingabe oder Größenlimit überschritten"):
    if not ok:
        raise ValueError(reason)


def local(path, private=False):
    p = Path(path).absolute()
    require(".." not in p.parts and not str(p).startswith(("\\\\", "//")), "Lokalen Pfad wählen")
    if os.name == "nt":
        import ctypes
        require(ctypes.windll.kernel32.GetDriveTypeW(p.anchor) in (2, 3, 6)
                and all(":" not in part and not part.endswith((" ", "."))
                        for part in p.parts[1:]), "Lokales Laufwerk erforderlich")
    for item in [*reversed(p.parents), p]:
        try:
            info = item.lstat()
        except FileNotFoundError:
            continue
        require(not stat.S_ISLNK(info.st_mode) and not getattr(info, "st_file_attributes", 0) & 1024,
                "Links und Reparse Points sind gesperrt")
        if private and stat.S_ISDIR(info.st_mode):
            require(not os.path.lexists(item / ".git"), "Bitte außerhalb von Git speichern")
        if not stat.S_ISDIR(info.st_mode):
            require(stat.S_ISREG(info.st_mode) and info.st_nlink == 1, "Keine Sonderdateien oder Hardlinks")
    return p


def archive(stream):
    size = stream.seek(0, 2)
    require(22 <= size <= ARCHIVE)
    stream.seek(max(0, size-65557))
    tail = stream.read(65557)
    i = tail.rfind(b"PK\x05\x06")
    require(0 <= i <= len(tail)-22, "ZIP-Ende fehlt")
    disk, start, n, count, length, offset, comment = struct.unpack_from("<4H2LH", tail, i+4)
    require(not disk and not start and n == count <= 2000 and length <= 4*MIB
            and length+offset+22+comment == size and i+22+comment == len(tail)
            and tail[max(0, i-20):i-16] != b"PK\x06\x07", "Ungültiges ZIP-Verzeichnis")
    seen = set()
    expanded = 0
    with zipfile.ZipFile(stream) as z:
        require(len(z.infolist()) == count)
        for entry in z.infolist():
            name = entry.orig_filename
            require(name == entry.filename and len(name.encode()) <= 512
                    and not re.search(r'[\\:\x00-\x1f\x7f]|^/|//|(?:^|/)\.{1,2}(?:/|$)', name)
                    and name not in seen and not entry.external_attr & 1024
                    and stat.S_IFMT(entry.external_attr >> 16) in (0, stat.S_IFDIR if entry.is_dir() else stat.S_IFREG),
                    "Unsicherer oder doppelter ZIP-Pfad")
            seen.add(name)
            expanded += entry.file_size
            require(entry.compress_type in (0, 8) and not entry.flag_bits & 1
                    and expanded <= TOTAL and entry.file_size <= min(MESSAGE, 200*max(1, entry.compress_size)))
            if name.lower().endswith(".eml"):
                with z.open(entry) as part:
                    raw = part.read(MESSAGE+1)
                    require(len(raw) == entry.file_size)
                    yield name, raw


def selected(paths):
    for source in paths:
        p = local(source)
        if p.is_dir():
            for child in p.iterdir():
                if child.suffix.lower() == ".eml":
                    yield local(child)
        else:
            yield p


def messages(paths):
    for p in selected(paths):
        with p.open("rb") as stream:
            if p.suffix.lower() == ".zip":
                for name, raw in archive(stream):
                    yield f"{p} / {name}", raw
            else:
                require(p.suffix.lower() == ".eml", "Nur EML oder ZIP auswählen")
                raw = stream.read(MESSAGE+1)
                require(len(raw) <= MESSAGE)
                yield str(p), raw
