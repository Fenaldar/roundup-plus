import csv
import json
import os
import shutil
import uuid
import zipfile
from collections import Counter
from contextlib import contextmanager

from inputs import ARCHIVE, MIB, TOTAL, require
from store import CLASSES, STATES, SETS, digest, noop, now, private_dir


def counts(rows):
    total = sum(r["copies"] for r in rows)
    stats = {"Importiert":total, "Eindeutig":len(rows), "Dubletten":total-len(rows),
             "Überschneidung (Nachrichten)":sum(r["overlap"] for r in rows),
             "Konflikte":sum(r["conflict"] for r in rows)}
    for field, names in (("label", CLASSES), ("state", STATES), ("dataset", SETS)):
        data = Counter(r[field] for r in rows)
        stats.update({title:data[key] for key,title in names.items()})
    return stats


def cell(x):
    value = str(x)
    return "'"+value if value.lstrip().startswith(("=", "+", "-", "@")) or value.startswith(("\t","\r","\n")) else value


@contextmanager
def output(store, kind):
    base = private_dir(store.path/"exports")
    name = kind+"-"+uuid.uuid4().hex[:12]
    temp, final = base/(name+".partial"), base/name
    temp.mkdir(mode=0o700)
    try:
        yield temp, final
        require(not final.exists(), "Ausgabe existiert bereits")
        temp.rename(final)
    finally:
        if temp.exists():
            shutil.rmtree(temp)


def report(store, mode, progress=noop):
    require(mode in ("Statistik", "Inventar", "Prüfungen"))
    with output(store, mode) as (temp, final):
        with (temp/"bericht.csv").open("x", encoding="utf-8-sig", newline="") as stream:
            writer = csv.writer(stream, delimiter=";")
            if mode=="Statistik":
                stats = counts(store.rows())
                writer.writerow(("Kennzahl","Anzahl"))
                writer.writerows(stats.items())
                (temp/"bericht.md").write_text("# Korpus\n\n"+"\n".join(f"- {k} · {v}" for k,v in stats.items()), encoding="utf8")
            else:
                sql = ("SELECT sha,label,state,dataset,category,box,origin FROM mail" if mode=="Inventar"
                       else "SELECT * FROM history")
                cur = store.db.execute(sql)
                writer.writerow([d[0] for d in cur.description])
                for i,row in enumerate(cur):
                    progress(i)
                    writer.writerow(map(cell,row))
    return str(final)


def export(store, dataset, selection="both", zipped=True, limit=500, mib=128, progress=noop):
    require(dataset in ("development","validation") and selection in ("both","legitimate","spam"))
    require(1 <= limit <= 2000 and 1 <= mib <= ARCHIVE//MIB)
    manifest = {}
    origins = {}
    db = store.db
    with db, output(store, dataset) as (temp, final):
        db.execute("BEGIN IMMEDIATE")
        root = temp/dataset
        root.mkdir(mode=0o700)
        for label in ("spam", "legitimate"):
            if selection not in ("both", label):
                continue
            rows = db.execute("""SELECT sha,raw,origin FROM mail JOIN originals USING(sha)
                WHERE dataset=? AND state='confirmed' AND valid=1 AND conflict=0 AND
                (label=? OR (?='spam' AND label='phishing')) ORDER BY sha""", (dataset,label,label))
            folder = root/label
            total = number = members = size = 0
            archive = None
            try:
                for index,(sha,raw,origin) in enumerate(rows,1):
                    progress(len(manifest)+1)
                    total += len(raw)
                    require(index <= 2000 and total <= TOTAL, "PHP-Grenze je Klasse überschritten")
                    require(sha == digest(raw) and sha not in manifest, "Original beschädigt")
                    if index==1:
                        folder.mkdir(mode=0o700)
                    name = sha+".eml"
                    if zipped:
                        # ZIP_STORED: two ASCII filenames plus fixed local and central records.
                        cost = len(raw)+76+2*len(name)
                        require(cost+22 <= mib*MIB, "Archivgröße für eine Nachricht zu klein")
                        if not archive or members>=limit or size+cost>mib*MIB:
                            if archive:
                                archive.close()
                            number += 1
                            require(number<=64, "Maximal 64 Archive je Klasse. Größere Archive wählen.")
                            archive = zipfile.ZipFile(folder/f"{number:03}.zip", "x", allowZip64=False)
                            members, size = 0, 22
                        archive.writestr(name, raw)
                        members += 1
                        size += cost
                    else:
                        with (folder/name).open("xb") as f:
                            f.write(raw)
                    manifest[sha] = label
                    origins[sha] = origin
            finally:
                if archive:
                    archive.close()
        require(manifest, "Keine bestätigten, konfliktfreien und lesbaren Nachrichten")
        progress(len(manifest))
        (root/"manual.labels").write_bytes("".join(f"{h} {l}\n" for h,l in manifest.items()).encode())
        data = json.dumps(dict(dataset=dataset, created=now(), labels=manifest, origins=origins), indent=2)
        (root/"manifest.json").write_text(data, encoding="utf8")
        (temp/"export-summary.md").write_text(f"# {SETS[dataset]}\n\n{len(manifest)} geprüfte Nachrichten\n", encoding="utf8")
        if os.name!="nt":
            for item in temp.rglob("*"):
                item.chmod(0o700 if item.is_dir() else 0o600)
        db.execute("INSERT INTO manifests VALUES(?,?)", (final.name,data))
    return str(final)
