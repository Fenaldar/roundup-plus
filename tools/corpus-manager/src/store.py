import hashlib
import json
import os
import sqlite3
import uuid
from collections import defaultdict
from datetime import datetime, timezone

from inputs import local, messages, require
from preview import Analyzer

CLASSES = dict(unclassified="Unklassifiziert", legitimate="Legitim", spam="Spam",
               phishing="Phishing", uncertain="Unklar")
STATES = dict(unchecked="Nicht geprüft", provisional="Vorläufig", confirmed="Bestätigt",
              review="Erneut prüfen", excluded="Ausgeschlossen")
SETS = dict(inbox="Eingang", development="Entwicklung", validation="Validierung")
BOXES = ("", "A", "B", "C", "D")
GOALS = [
    (150, "Rechnung", "Gutschrift"), (150, "Kundenanfrage", "Antwort"),
    (100, "Bestellung", "Lieferung"), (100, "Bank", "Zahlungsdienstleister"),
    (100, "Newsletter", "Erwünschte Werbung"), (100, "Geschäftspartner", "Lieferant"),
    (100, "Kursanmeldung", "Terminbestätigung"), (50, "Behörde", "Versicherung"),
    (50, "Mahnung", "Zahlungsaufforderung"), (50, "Personal", "Steuerberatung"), (50, "Sonstiges")
]
CATEGORIES = sorted({c for _, *cats in GOALS for c in cats} |
                    {"Zahlungsbestätigung", "Angebot", "Private Korrespondenz",
                     "Weitergeleitete Nachricht", "Phishing", "Unerwünschte Werbung"})
GROUPS = dict(campaign="Kampagne", edition="Ausgabe", thread="Unterhaltung", similar="Text")
EDIT = ("label", "state", "dataset", "category", "box", "tags", "notes", "folder", "period")
SCHEMA = """
CREATE TABLE mail(
 sha TEXT PRIMARY KEY, valid INTEGER NOT NULL, date TEXT DEFAULT '', name TEXT DEFAULT '',
 address TEXT DEFAULT '', domain TEXT DEFAULT '', subject TEXT DEFAULT '', attachments INTEGER DEFAULT 0,
 campaign TEXT DEFAULT '', edition TEXT DEFAULT '', thread TEXT DEFAULT '', similar TEXT DEFAULT '',
 label TEXT NOT NULL, state TEXT NOT NULL, dataset TEXT DEFAULT 'inbox', category TEXT DEFAULT '',
 box TEXT DEFAULT '', tags TEXT DEFAULT '', notes TEXT DEFAULT '', folder TEXT DEFAULT '',
 period TEXT DEFAULT '', origin TEXT DEFAULT 'Import', conflict INTEGER DEFAULT 0);
CREATE TABLE originals(sha TEXT PRIMARY KEY REFERENCES mail, raw BLOB NOT NULL, detail TEXT NOT NULL);
CREATE TABLE sources(sha TEXT REFERENCES mail, batch TEXT, source TEXT, hint TEXT, box TEXT, folder TEXT);
CREATE INDEX provenance ON sources(sha);
CREATE TABLE history(at TEXT, sha TEXT, reason TEXT, before TEXT, after TEXT);
CREATE TABLE settings(name TEXT PRIMARY KEY, value TEXT);
CREATE TABLE manifests(name TEXT PRIMARY KEY, data TEXT);
PRAGMA user_version=1;
"""


def now():
    return datetime.now(timezone.utc).isoformat(timespec="seconds")


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def noop(*args):
    pass


def private_dir(path):
    path = local(path, True)
    path.mkdir(mode=0o700, exist_ok=True)
    return path


def database(path):
    return local(path / "corpus.sqlite3", True)


def validate(db):
    require(db.execute("PRAGMA user_version").fetchone()[0] == 1
            and db.execute("PRAGMA quick_check").fetchone()[0] == "ok"
            and not db.execute("PRAGMA foreign_key_check").fetchone()
            and db.execute("SELECT count(*) FROM originals").fetchone()[0]
            == db.execute("SELECT count(*) FROM mail").fetchone()[0], "Datenbank beschädigt oder inkompatibel")


class Store:
    def __init__(self, path):
        self.path = private_dir(path)
        file = database(self.path)
        new = not file.exists()
        if new:
            require(not any(self.path.iterdir()), "Neuen leeren Korpusordner auswählen")
        for suffix in ("-journal", "-wal", "-shm"):
            local(str(file)+suffix, True)
        self.db = sqlite3.connect(file, check_same_thread=False)
        self.db.row_factory = sqlite3.Row
        self.undo_stack = []
        self.db.executescript("PRAGMA trusted_schema=OFF; PRAGMA foreign_keys=ON; PRAGMA temp_store=MEMORY;")
        if new:
            if os.name != "nt":
                file.chmod(0o600)
            self.db.executescript(SCHEMA)
        validate(self.db)

    def get(self, name, default=None):
        row = self.db.execute("SELECT value FROM settings WHERE name=?", (name,)).fetchone()
        return json.loads(row[0]) if row else default

    def configure(self, name, value):
        require(name in ("goals", "boxes"))
        with self.db:
            self.db.execute("INSERT OR REPLACE INTO settings VALUES(?,?)", (name, json.dumps(value)))

    def audit(self, sha, reason, before, after):
        self.db.execute("INSERT INTO history VALUES(?,?,?,?,?)",
                        (now(), sha, reason, json.dumps(before, ensure_ascii=False), json.dumps(after, ensure_ascii=False)))

    def ingest(self, paths, hint="unclassified", box="", folder="", progress=noop):
        require(hint in CLASSES and box in BOXES)
        batch = now()+" "+uuid.uuid4().hex[:6]
        count = added = conflicts = 0
        with self.db, Analyzer() as parser:
            self.db.execute("BEGIN IMMEDIATE")
            for source, raw in messages(paths):
                count += 1
                progress(count)
                sha = digest(raw)
                old = self.db.execute("SELECT label FROM mail WHERE sha=?", (sha,)).fetchone()
                if not old:
                    meta = parser.inspect(raw)
                    detail = meta.pop("detail")
                    meta.update(sha=sha, label=hint, state="unchecked" if hint=="unclassified" else "provisional",
                                box=box, folder=folder)
                    self.db.execute(f"INSERT INTO mail({','.join(meta)}) VALUES({','.join('?'*len(meta))})",
                                    tuple(meta.values()))
                    self.db.execute("INSERT INTO originals VALUES(?,?,?)", (sha, raw, detail))
                    added += 1
                elif hint != "unclassified" and old[0] not in ("unclassified", hint):
                    self.db.execute("UPDATE mail SET conflict=1 WHERE sha=?", (sha,))
                    conflicts += 1
                self.db.execute("INSERT INTO sources VALUES(?,?,?,?,?,?)", (sha, batch, source, hint, box, folder))
            require(count, "Keine EML gefunden")
            progress(count)
        self.undo_stack.clear()
        return f"{count} gelesen · {added} neu · {count-added} Dubletten · {conflicts} Konflikte"

    def rows(self):
        frozen = self.get("frozen")
        rows = [dict(r) for r in self.db.execute(
            "SELECT mail.*, (SELECT count(*) FROM sources s WHERE s.sha=mail.sha) copies FROM mail")]
        index = defaultdict(list)
        for r in rows:
            r.update(groups=[], overlap=False, locked=bool(frozen and r["dataset"]=="validation"))
            for k in GROUPS:
                if r[k]:
                    index[k, r[k]].append(r)
        for (k, h), group in index.items():
            if len(group) < 2:
                continue
            cross = {"development", "validation"} <= {r["dataset"] for r in group}
            sum_visible = sum(not r["locked"] for r in group)
            for r in group:
                r["overlap"] |= cross
                if not r["locked"] and sum_visible >= 2:
                    r["groups"].append(GROUPS[k]+" "+h[:8])
        for r in rows:
            if r["locked"]:
                for k in ("name", "address", "date", "domain", "subject", "notes", "tags", "folder",
                          "period", "box", "category", "attachments", *GROUPS):
                    r[k] = ""
                r["subject"] = "Validierung gesperrt"
        return rows

    def detail(self, sha):
        row = self.db.execute("SELECT dataset,origin FROM mail WHERE sha=?", (sha,)).fetchone()
        if row[0]=="validation" and self.get("frozen"):
            return "Eingefroren · Inhalte ausgeblendet"
        text = self.db.execute("SELECT detail FROM originals WHERE sha=?", (sha,)).fetchone()[0]
        sources = self.db.execute("SELECT batch,source,hint,box,folder FROM sources WHERE sha=?", (sha,))
        lines = []
        for batch,source,hint,box,folder in sources:
            path,sep,entry = source.partition(" / ")
            lines.append(" · ".join([batch,os.path.basename(path)+sep+entry,CLASSES[hint],box,folder]))
        return text+"\n\nPRÜFUNG · "+row[1]+"\nHERKUNFT\n"+"\n".join(lines)

    def freeze(self):
        with self.db:
            self.db.execute("BEGIN IMMEDIATE")
            require(not self.get("frozen") and self.db.execute(
                "SELECT 1 FROM mail WHERE dataset='validation'").fetchone(), "Kein offener Validierungsbestand")
            self.db.execute("INSERT INTO settings VALUES('frozen',?)", (json.dumps(now()),))
            self.audit("*", "Validierung eingefroren", {}, {})
        self.undo_stack.clear()

    def change(self, ids, patch, reason="", acknowledge=False):
        require(ids and patch and set(patch) <= set(EDIT))
        self._apply(dict.fromkeys(ids, patch), reason.strip(), acknowledge)

    def _apply(self, changes, reason, acknowledge, undo=False):
        reverse = {}
        with self.db:
            self.db.execute("BEGIN IMMEDIATE")
            frozen = self.get("frozen")
            for sha, patch in changes.items():
                row = dict(self.db.execute("SELECT * FROM mail WHERE sha=?", (sha,)).fetchone())
                old = {k: row[k] for k in (*EDIT, "origin", "conflict")}
                new = old | patch
                require(new["label"] in CLASSES and new["state"] in STATES and new["dataset"] in SETS
                        and new["box"] in BOXES and not (new["state"]=="confirmed" and new["label"]=="unclassified"),
                        "Bitte eine gültige Klasse und einen passenden Prüfstatus wählen")
                locked = frozen and "validation" in (old["dataset"], new["dataset"])
                require(not locked or (reason and acknowledge and not undo), "Korrekturgrund und Bestätigung erforderlich")
                if not undo:
                    require(acknowledge or not ((old["state"]=="confirmed" and
                            (new["label"],new["state"]) != (old["label"],old["state"])) or
                            (old["conflict"] and "label" in patch)), "Änderung ausdrücklich bestätigen")
                    if "label" in patch or "state" in patch:
                        new["origin"] = "Manuell"
                    if "label" in patch and acknowledge:
                        new["conflict"] = 0
                reverse[sha] = old
                self.db.execute("UPDATE mail SET "+",".join(k+"=?" for k in new)+" WHERE sha=?",
                                (*new.values(), sha))
                self.audit(sha, reason or "Manuell", old, new)
        if not undo:
            self.undo_stack.append(reverse)
            self.undo_stack = self.undo_stack[-30:]

    def undo(self):
        require(self.undo_stack, "Keine Änderung verfügbar")
        self._apply(self.undo_stack[-1], "Rückgängig", True, True)
        self.undo_stack.pop()

    def backup(self, progress=noop):
        folder = private_dir(self.path/"backups")
        target = folder / uuid.uuid4().hex
        snapshot(self.db, target, progress)
        return str(target)


def snapshot(source, target, progress):
    target = private_dir(target)
    require(not any(target.iterdir()), "Ziel muss leer sein")
    temp = target / (uuid.uuid4().hex+".partial")
    with temp.open("xb"):
        pass
    try:
        db = sqlite3.connect(temp)
        try:
            db.execute("PRAGMA trusted_schema=OFF")
            source.backup(db, pages=128, progress=lambda s,r,t: progress(t-r))
            validate(db)
            for i, (sha, raw) in enumerate(db.execute("SELECT sha,raw FROM originals")):
                progress(i)
                require(sha == digest(raw), "Fehlerhafte Originalbytes")
        finally:
            db.close()
        if os.name != "nt":
            temp.chmod(0o600)
        dest = database(target)
        require(not dest.exists())
        temp.rename(dest)
    finally:
        temp.unlink(missing_ok=True)


def restore(folder, target, progress=noop):
    file = database(local(folder, True))
    db = sqlite3.connect(file.as_uri()+"?mode=ro&immutable=1", uri=True)
    try:
        snapshot(db, target, progress)
    finally:
        db.close()
    return str(target)
