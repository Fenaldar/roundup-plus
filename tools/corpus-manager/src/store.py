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
    require(db.execute("PRAGMA user_version").fetchone()[0] in (1,2)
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
        self.invalidate()
        try:
            validate(self.db)
            if self.db.execute("PRAGMA user_version").fetchone()[0]==1:
                if not new:
                    self.backup()
                with self.db:
                    self.db.execute("BEGIN IMMEDIATE")
                    self.db.execute("""CREATE TABLE preparation(
                        sha TEXT PRIMARY KEY REFERENCES mail, features TEXT, used INTEGER DEFAULT 0,
                        reserved INTEGER DEFAULT 0, section TEXT DEFAULT '', hold INTEGER DEFAULT 0)""")
                    self.db.execute("""INSERT INTO preparation(sha,used,reserved)
                        SELECT sha,dataset='development',dataset='validation' FROM mail""")
                    self.db.execute("PRAGMA user_version=2")
                    validate(self.db)
            self.db.execute("SELECT features,used,reserved,section,hold FROM preparation LIMIT 0")
            require(not self.db.execute("""SELECT 1 FROM mail LEFT JOIN preparation USING(sha)
                WHERE used IS NULL OR (dataset='validation' AND (used OR NOT reserved))
                OR (dataset='development' AND (reserved OR NOT used)) LIMIT 1""").fetchone(),
                "Unvollständige oder widersprüchliche Bestandszuordnung")
        except Exception:
            self.db.close()
            raise

    def get(self, name, default=None):
        row = self.db.execute("SELECT value FROM settings WHERE name=?", (name,)).fetchone()
        return json.loads(row[0]) if row else default

    def configure(self, name, value):
        require(name in ("goals", "boxes", "controls", "automatic", "companies", "sampling"))
        with self.db:
            self.db.execute("INSERT OR REPLACE INTO settings VALUES(?,?)", (name, json.dumps(value)))

    def audit(self, sha, reason, before, after):
        self.db.execute("INSERT INTO history VALUES(?,?,?,?,?)",
                        (now(), sha, reason, json.dumps(before, ensure_ascii=False), json.dumps(after, ensure_ascii=False)))

    def ingest(self, paths, hint="unclassified", box="", folder="", progress=noop, automatic=None):
        require(hint in CLASSES and box in BOXES)
        if automatic is None:
            automatic = self.get("automatic", False)
        batch = now()+" "+uuid.uuid4().hex[:6]
        count = added = conflicts = ignored = 0
        with self.db, Analyzer() as parser:
            self.db.execute("BEGIN IMMEDIATE")
            for source, raw in messages(paths):
                count += 1
                progress(count)
                sha = digest(raw)
                old = self.db.execute("SELECT label,dataset FROM mail WHERE sha=?", (sha,)).fetchone()
                if not old:
                    meta = parser.inspect(raw, automatic)
                    features = meta.pop("features",None)
                    detail = meta.pop("detail")
                    meta.update(sha=sha, label=hint, state="unchecked" if hint=="unclassified" else "provisional",
                                box=box, folder=folder)
                    self.db.execute(f"INSERT INTO mail({','.join(meta)}) VALUES({','.join('?'*len(meta))})",
                                    tuple(meta.values()))
                    self.db.execute("INSERT INTO originals VALUES(?,?,?)", (sha, raw, detail))
                    self.db.execute("INSERT INTO preparation(sha,features) VALUES(?,?)",
                                    (sha,json.dumps(features) if features else None))
                    added += 1
                elif old[1]=="validation" and self.get("frozen"):
                    ignored += 1
                    continue
                elif hint != "unclassified" and old[0] not in ("unclassified", hint):
                    self.db.execute("UPDATE mail SET conflict=1 WHERE sha=?", (sha,))
                    conflicts += 1
                self.db.execute("INSERT INTO sources VALUES(?,?,?,?,?,?)", (sha, batch, source, hint, box, folder))
            require(count, "Keine EML gefunden")
            progress(count)
        self.undo_stack.clear()
        self.invalidate()
        result = f"{count} gelesen · {added} neu · {count-added} Dubletten · {conflicts} Konflikte"

        if ignored:
            result += f" · {ignored} gesperrte Kopien ignoriert"
        if automatic:
            try:
                result += "\n"+self.analyze(progress)
            except InterruptedError:
                result += "\nAnalyse pausiert. Unter Aufbereitung fortsetzen."
        return result

    def invalidate(self):
        self.analysis = []
        self.rules = {}

    def analyze(self, progress=noop):
        from preparation import analyze
        return analyze(self,progress)

    def rows(self):
        frozen = self.get("frozen")
        rows = [dict(r) for r in self.db.execute(
            "SELECT mail.*, (SELECT count(*) FROM sources s WHERE s.sha=mail.sha) copies FROM mail")]
        index = defaultdict(list)
        for r in rows:
            r.update(groups=[], overlap=False, locked=bool(frozen and r["dataset"]=="validation"))
            if r["dataset"]=="validation" and r["state"]!="confirmed" and not r["locked"]:
                r["label"] = "unclassified"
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
            lines.append(" · ".join([batch,os.path.basename(path)+sep+entry,"" if row[0]=="validation" else CLASSES[hint],box,folder]))
        return text+"\n\nPRÜFUNG · "+row[1]+"\nHERKUNFT\n"+"\n".join(lines)

    def freeze(self):
        with self.db:
            self.db.execute("BEGIN IMMEDIATE")
            require(not self.get("frozen") and self.db.execute(
                "SELECT 1 FROM mail WHERE dataset='validation'").fetchone(), "Kein offener Validierungsbestand")
            self.db.execute("INSERT INTO settings VALUES('frozen',?)", (json.dumps(now()),))
            self.audit("*", "Validierung eingefroren", {}, {})
        self.undo_stack.clear()
        self.invalidate()

    def change(self, ids, patch, reason="", acknowledge=False):
        require(ids and patch and set(patch) <= set(EDIT))
        self._apply(dict.fromkeys(ids, patch), reason.strip(), acknowledge)

    def _apply(self, changes, reason, acknowledge, undo=False, bulk=False, expected=None, representatives=(), review_count=0):
        reverse = {}
        with self.db:
            self.db.execute("BEGIN IMMEDIATE")
            if expected is not None:
                require(expected is self.analysis and self.version()==self.revision, "Analyse erneut starten")
            frozen = self.get("frozen")
            for sha, patch in changes.items():
                row = dict(self.db.execute("SELECT * FROM mail WHERE sha=?", (sha,)).fetchone())
                old = {k: row[k] for k in (*EDIT, "origin", "conflict")}
                new = old | patch
                require(new["label"] in CLASSES and new["state"] in STATES and new["dataset"] in SETS
                        and new["box"] in BOXES and not (new["state"]=="confirmed" and new["label"]=="unclassified"),
                        "Bitte eine gültige Klasse und einen passenden Prüfstatus wählen")
                used,reserved = self.db.execute("SELECT used,reserved FROM preparation WHERE sha=?", (sha,)).fetchone()
                if new["dataset"]=="validation":
                    require(not used, "Schon für Entwicklung vorgesehen. Unabhängige Validierung gesperrt.")
                    if old["dataset"]!="validation":
                        require(new["state"]!="confirmed", "Zuerst unbestätigt trennen, dann unabhängig sichten")
                    if new["state"]=="confirmed" and new["label"] not in ("uncertain","unclassified") and (
                            new["label"]!=old["label"] or old["state"]!="confirmed"):
                        require(len(changes)==1 and "label" in patch, "Validierung einzeln mit eigener Klasse bestätigen")
                    self.db.execute("UPDATE preparation SET reserved=1 WHERE sha=?", (sha,))
                if new["dataset"]=="development":
                    require(not reserved, "Validierung bleibt vom Lernen getrennt")
                    self.db.execute("UPDATE preparation SET used=1 WHERE sha=?", (sha,))
                locked = frozen and "validation" in (old["dataset"], new["dataset"])
                require(not locked or (reason and acknowledge and not undo), "Korrekturgrund und Bestätigung erforderlich")
                if not undo:
                    require(acknowledge or not ((old["state"]=="confirmed" and
                            (new["label"],new["state"]) != (old["label"],old["state"])) or
                            (old["conflict"] and "label" in patch)), "Änderung ausdrücklich bestätigen")
                    if new["state"]=="confirmed" and old["state"]!="confirmed":
                        require(len(changes)==1 or "label" in patch, "Klasse ausdrücklich wählen")
                    if "label" in patch or ("state" in patch and new["state"]!=old["state"]):
                        new["origin"] = ("Repräsentativ geprüft" if sha in representatives else
                                         "Gruppenprüfung · übernommen" if representatives else
                                         "Sammelbestätigung" if bulk or len(changes)>1 else
                                         "Unabhängige Sichtung" if new["dataset"]=="validation" else "Einzelprüfung")
                    if "label" in patch and acknowledge:
                        new["conflict"] = 0
                reverse[sha] = old
                self.db.execute("UPDATE mail SET "+",".join(k+"=?" for k in new)+" WHERE sha=?",
                                (*new.values(), sha))
                self.audit(sha, reason or new["origin"], old, new)
            if review_count:
                self.audit("*","Prüfgruppen bestätigt",{},dict(groups=review_count,
                           seen=len(representatives),inherited=len(changes)-len(representatives)))
        self.invalidate()
        if not undo:
            self.undo_stack.append(reverse)
            self.undo_stack = self.undo_stack[-30:]

    def version(self):
        return self.db.total_changes, self.db.execute("PRAGMA data_version").fetchone()[0]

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
