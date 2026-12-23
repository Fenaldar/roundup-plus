import os
import sqlite3
import tempfile
import unittest
import zipfile
from pathlib import Path
from unittest.mock import patch

from trial import message, digest, Store, export, App, style, tk, TYPES
from dataset_split import plan
from preparation import grouped, sample, control, confirm, partition
from preview import parse
from store import SCHEMA, restore


class Automation(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.p = Path(temp.name).resolve()
        self.s = Store(self.p/"test")
        self.addCleanup(self.s.db.close)

    def ingest(self,raw,auto=True):
        z = self.p/"sample.zip"
        with zipfile.ZipFile(z,"w") as out:
            for i,b in enumerate(raw):
                out.writestr(f"{i}.eml",b)
        self.s.ingest([z],box="A",folder="Test",automatic=auto)
        return list(map(digest,raw))

    def train(self,extra=()):
        ids = self.ingest([message(i,0) for i in range(8)]+list(extra))
        self.assertTrue(all(r["proposal"]=="uncertain" for r in self.s.analysis))
        self.s.change(ids,dict(dataset="development"))
        for sha in ids[:3]:
            self.s.change([sha],dict(state="confirmed",label="legitimate",category="Rechnung"))
        self.s.analyze()
        return ids

    def test_patterns(self):
        with patch("socket.socket",side_effect=AssertionError),patch("socket.getaddrinfo",side_effect=AssertionError):
            for t,(cat,*_) in enumerate(TYPES):
                self.assertEqual(parse(message(10,t),True)["features"]["category"],cat)
        ids = self.ingest([message(i,1) for i in range(4)])
        self.assertEqual(len(grouped(self.s.analysis)),1)
        self.assertFalse(self.s.rules)
        partition(self.s,ids[:2],"Teilen")
        self.s.analyze()
        self.assertEqual(len(grouped(self.s.analysis)),2)
        for mode in ("Zufällig","Je Gruppe","Je Kategorie","Je Postfach"):
            a = sample(self.s.analysis,mode,1,"2026")
            self.assertEqual(len(a),2 if mode=="Je Gruppe" else 1)
            self.assertEqual(a,sample(self.s.analysis[::-1],mode,1,"2026"))

    def test_spoof_and_bulk(self):
        ids = self.train(message(100+i,0,i) for i in range(1,8))
        s = self.s
        allowed = {r["sha"]:dict(label="legitimate",category="Rechnung",state="confirmed")
                   for r in s.analysis if r["queue"]==0}
        self.assertEqual(set(allowed),set(ids[3:8]))
        # The fresh contact also links to an unrelated domain.
        self.assertEqual({r["sha"] for r in sample(s.analysis,"Ausreißer",100,"x")},set(ids[8:]))
        with self.assertRaises(ValueError):
            confirm(s,s.analysis,allowed|{ids[-1]:allowed[ids[3]]})
        self.assertEqual(len(next(Path(export(s,"development")).rglob("manual.labels")).read_text().splitlines()),3)
        s.analyze()
        snapshot = s.analysis
        confirm(s,snapshot,allowed)
        s.analyze()
        self.assertEqual(next(iter(s.rules.values()))[2],3)
        self.assertEqual(s.db.execute("SELECT count(*) FROM history WHERE reason='Sammelbestätigung'").fetchone()[0],5)
        with self.assertRaises(ValueError):
            confirm(s,snapshot,allowed)
        s.undo()
        self.assertEqual(sum(r["state"]=="confirmed" for r in s.rows()),3)

    @unittest.skipUnless(os.environ.get("PHP_E2E"),"PHP unter Linux")
    def test_bulk_php(self):
        from test_manager import TestManager
        ids = self.train([message(75,7)])
        self.s.change(ids[-1:],dict(label="spam",state="confirmed",category="Unerwünschte Werbung"))
        self.s.analyze()
        confirm(self.s,self.s.analysis,{sha:dict(label="legitimate",state="confirmed",category="Rechnung")
                                      for sha in ids[3:8]})
        for zipped in (True,False):
            folder = Path(export(self.s,"development",zipped=zipped))/"development"
            TestManager.php(self,folder)

    def test_rules(self):
        s = self.s
        ids = self.train()
        key = list(s.rules)
        for action in ("Nachprüfen","Inaktiv","Gelöscht","Aktiv","Zurücksetzen"):
            control(s,key,action)
            s.analyze()
            self.assertEqual(any(r["queue"]==0 for r in s.analysis),action=="Aktiv")
        control(s,[],"Aktiv")
        s.change([ids[0]],dict(label="spam"),acknowledge=True)
        s.analyze()
        self.assertEqual(sum(r["queue"]==4 for r in s.analysis),5)
        s.change([ids[0]],dict(state="excluded"),acknowledge=True)
        s.analyze()
        self.assertEqual(sum(r.get("queue")==2 for r in s.analysis),5)

    def test_separation(self):
        s = self.s
        ids = self.train()
        s.change([ids[0]],dict(dataset="inbox"))
        with self.assertRaises(ValueError):
            s.change([ids[0]],dict(dataset="validation",state="unchecked"),acknowledge=True)
        v = self.ingest([message(40,0),message(41,0)])
        s.change(v,dict(dataset="validation"))
        with self.assertRaises(ValueError):
            s.change(v,dict(label="legitimate",state="confirmed"))
        s.change(v[:1],dict(label="spam",state="confirmed"),"Unabhängig")
        s.analyze()
        self.assertFalse(s.rules)
        self.assertFalse(any(r["queue"]==0 for r in s.analysis))
        s.freeze()
        s.analyze()
        from diagnosis import compare
        self.assertIn(("Vergleich","Offen",5,5),compare(s))
        self.assertFalse(any("gid" in r for r in s.analysis if r["sha"] in v))
        with self.assertRaises(ValueError):
            s.change(v,dict(dataset="development"),"Korrektur",True)

    def test_plan_and_thread(self):
        ids = self.ingest([message(1,1),b"References: <1@example.test>\r\n"+message(2,2),
                           message(3,3),message(4,4)])
        rows = self.s.analysis
        a,skipped = plan(rows,"Ausgewogen")
        self.assertFalse(skipped)
        self.assertEqual(a,plan(rows[::-1],"Ausgewogen")[0])
        self.assertEqual(a[ids[0]],a[ids[1]])
        self.assertEqual(len({x["dataset"] for x in a.values()}),2)
        self.assertEqual(len(plan(rows,"Stichtag",50,"2026-04-03")[1]),2)
        self.s.change(ids[:1],dict(dataset="development"))
        self.s.analyze()
        self.assertIn(ids[1],plan(self.s.analysis,"Nur Validierung")[1])

    def test_resume(self):
        self.ingest([message(i,1) for i in range(36)],False)
        def stop(text):
            if text=="Merkmale 34/36":
                raise InterruptedError()
        with self.assertRaises(InterruptedError):
            self.s.analyze(stop)
        self.assertEqual(self.s.db.execute("SELECT count(features) FROM preparation").fetchone()[0],32)
        self.s.analyze()
        self.assertEqual(len(self.s.analysis),36)

    def test_upgrade(self):
        p = self.p/"legacy"
        p.mkdir()
        db = sqlite3.connect(p/"corpus.sqlite3")
        raw = message(1,1)
        sha = digest(raw)
        db.executescript(SCHEMA)
        db.execute("""INSERT INTO mail(sha,valid,label,state,category,dataset,tags,notes,origin)
                      VALUES(?,1,'legitimate','confirmed','Newsletter','development','Tag','Notiz','Manuell')""",(sha,))
        db.execute("INSERT INTO originals VALUES(?,?,'Vorschau')",(sha,raw))
        db.execute("INSERT INTO sources VALUES(?,'a','b','spam','A','Test')",(sha,))
        db.commit()
        db.close()
        import store
        validate = store.validate
        def fail(conn):
            validate(conn)
            if conn.execute("PRAGMA user_version").fetchone()[0]==2:
                raise ValueError()
        with patch("store.validate",fail),self.assertRaises(ValueError):
            Store(p)
        db = sqlite3.connect(p/"corpus.sqlite3")
        self.assertEqual(db.execute("PRAGMA user_version").fetchone()[0],1)
        db.close()
        s = Store(p)
        self.addCleanup(s.db.close)
        backup = next((p/"backups").iterdir())
        dest = self.p/"copy"
        restore(backup,dest)
        old = sqlite3.connect(dest/"corpus.sqlite3")
        self.addCleanup(old.close)
        self.assertEqual(old.execute("PRAGMA user_version").fetchone()[0],1)
        for name in ("mail","originals","sources"):
            sql = "SELECT * FROM "+name
            self.assertEqual(list(map(tuple,s.db.execute(sql))),old.execute(sql).fetchall())

    @unittest.skipUnless(os.name=="nt" or os.environ.get("DISPLAY"),"Grafik erforderlich")
    def test_workspace(self):
        from workspace import Workspace
        self.train()
        root = tk.Tk()
        self.addCleanup(root.destroy)
        style(root)
        app = App(root,self.s)
        win = Workspace(app)
        root.update()
        win.plausible()
        root.update()
        self.assertEqual(len(win.members.get_children()),5)
        self.assertIn("Einzelprüfungen",win.text.get("1.0","end"))
        win.close()
