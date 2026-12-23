"""Windows synthetic size trial. Run manually on an interactive desktop."""
import ctypes
import json
import multiprocessing
import os
import sys
import tempfile
import threading
import time
import zipfile
from pathlib import Path

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/"src"))
from app import App, tk, style
from store import Store, digest
from exporter import export
from inputs import messages


def sample(i):
    people = ["Mira Sommer","Lukas Abel","Lea König","Jonas Herbst","Ava Stein"]
    topics = ["Rechnung April","Anfrage zur Lieferung","Terminbestätigung","Bestellung","Kursanmeldung"]
    t = i%5
    return (f"From: {people[t]} <post@beispiel{t}.test>\r\nTo: team@example.test\r\n"
            f"Subject: {topics[t]} · {i:04}\r\nDate: {1+i%28} Apr 2026 10:{i%60:02}:00 +0200\r\n"
            f"Message-ID: <{i}@example.test>\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n"
            f"Guten Tag,\r\n\r\nhier finden Sie die Angaben zum Vorgang {i:04}.\r\n"
            f"Bitte bestätigen Sie den Eingang.\r\n\r\nFreundliche Grüße\r\n{people[t]}\r\n").encode()


def memory():
    total = 0
    for pid in [os.getpid()]+[p.pid for p in multiprocessing.active_children()]:
        handle = ctypes.windll.kernel32.OpenProcess(0x410,False,pid)
        if handle:
            info = (ctypes.c_size_t*12)()
            if ctypes.windll.psapi.GetProcessMemoryInfo(handle,ctypes.byref(info),ctypes.sizeof(info)):
                total += info[2]
            ctypes.windll.kernel32.CloseHandle(handle)
    return total


def trial(path, capture=None):
    n = 3763
    clock = time.perf_counter
    stats = {}
    files = []
    for first in range(0,n,1900):
        files.append(path/f"{first}.zip")
        with zipfile.ZipFile(files[-1],"w") as z:
            for i in range(first,min(first+1900,n)):
                z.writestr(f"{i}.eml",sample(i))
    root = tk.Tk()
    if not capture:
        root.withdraw()
    style(root)
    s = Store(path/"data")
    app = App(root,s)
    root.update()
    errors = []

    def measure(name,fn):
        def work():
            try:
                fn()
            except Exception as exc:
                errors.append(exc)
        worker = threading.Thread(target=work)
        start = last = clock()
        worker.start()
        gap = peak = 0
        while worker.is_alive():
            root.update()
            peak = max(peak,memory())
            time.sleep(.02)
            gap = max(gap,clock()-last)
            last = clock()
        worker.join()
        if errors:
            raise errors[0]
        stats[name] = dict(seconds=clock()-start,peak_MiB=peak/2**20,max_poll_ms=gap*1000)

    measure("import",lambda:s.ingest(files,"unclassified","A"))
    ids = [r["sha"] for r in s.rows()]
    assert len(ids)==n
    for i,category in enumerate(("Rechnung","Kundenanfrage","Terminbestätigung","Bestellung","Kursanmeldung")):
        s.change(ids[i:1800:5],dict(dataset="development",label="legitimate",state="confirmed",category=category))
    s.change(ids[1800:1900],dict(dataset="development",label="phishing",state="confirmed"))
    s.change(ids[1900:],dict(dataset="validation"))
    for sha in ids[1900:]:
        s.change([sha],dict(label="spam",state="confirmed"),"Synthetische Sichtung")
    s.freeze()
    stats["db_bytes"] = (s.path/"corpus.sqlite3").stat().st_size
    start = clock()
    app.refresh()
    root.update()
    stats["refresh_s"] = clock()-start
    if capture:
        capture(root,"Dashboard")
    app.browse()
    root.update()
    app.active = "Entwicklung"
    app.nav.selection_set(app.active)
    start = clock()
    app.draw()
    root.update()
    stats["filter_s"] = clock()-start
    if capture:
        app.select(ids[0])
        root.update()
        capture(root,"Nachrichten")
    app.search.insert(0,"Rechnung")
    start = clock()
    app.draw()
    root.update()
    stats["search_s"] = clock()-start
    assert len(app.visible)==380
    out = []
    measure("export",lambda:out.extend(Path(export(s,d)) for d in ("development","validation")))
    labels = {}
    for folder in out:
        for line in next(folder.rglob("manual.labels")).read_text().splitlines():
            sha,label = line.split()
            assert sha not in labels
            labels[sha] = label
    actual = [digest(raw) for folder in out for _,raw in messages(list(folder.rglob("*.zip")))]
    assert len(actual)==n and set(actual)==set(ids)==set(labels)
    stats.update(verified=len(actual),archives=sum(len(list(f.rglob("*.zip"))) for f in out))
    print(json.dumps(stats,indent=2))
    root.destroy()
    s.db.close()


if __name__=="__main__":
    with tempfile.TemporaryDirectory() as temp:
        trial(Path(temp).resolve())
