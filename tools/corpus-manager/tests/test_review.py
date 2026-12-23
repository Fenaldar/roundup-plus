import json
import os
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from practice import setup, corpus, simulate, prep, CASES, build
from domains import registered, company
from review import select, commit_reviews
from store import Store, restore, digest
from preview import parse
from exporter import export
from inputs import messages


class GroupReview(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.p = Path(temp.name).resolve()

    def load(self,records):
        s,t = setup(self.p,records)
        self.addCleanup(s.db.close)
        return s,t

    def test_practice(self):
        s,truth = self.load(corpus())
        self.assertEqual(len(truth),197)
        self.assertEqual(sum(r["state"]=="provisional" for r in s.analysis),147)
        groups = [g for g in prep.grouped(s.analysis).values() if g[0]["joint"]]
        self.assertTrue(any(len(g)==15 and len({r["address"] for r in g})==2 for g in groups))
        for g in groups:
            self.assertEqual(len({r["neutral"] for r in g}),1)
            self.assertEqual(select(g),select(g[::-1]))
        self.assertTrue({0,1,2}<={r["support"] for g in groups for r in g})
        stats = simulate(s,truth)
        self.assertLessEqual(stats["views"],44)
        self.assertEqual(stats["views"],stats["Einzelprüfungen"])
        for k in ("mixed","unsafe","missed","wrong","wrong_category","final_errors"):
            self.assertEqual(stats[k],0,k)
        s.analyze()
        self.assertEqual(prep.metrics(s.analysis)["nur gesammelt"],stats["bulk_only"])
        folder = Path(export(s,"development"))
        self.assertEqual({sha for sha in truth},
                         {digest(raw) for _,raw in messages(list(folder.rglob("*.zip")))})
        if os.environ.get("PHP_E2E"):
            from test_manager import TestManager
            TestManager.php(self,folder/"development")
        origins = json.loads(next(folder.rglob("manifest.json")).read_text("utf8"))["origins"]
        self.assertEqual(list(origins.values()).count("Repräsentativ geprüft"),stats["reps"])

    def test_guardrails(self):
        case = CASES[5]
        s,t = self.load((build(case,i),False,case[3],case[4],"") for i in range(13))
        group, = prep.grouped(s.analysis).values()
        gid = group[0]["gid"]
        ids = group[0]["sample_ids"]
        self.assertEqual(len(ids),3)
        votes = dict.fromkeys(ids,("legitimate","Rechnung"))
        for bad in ({},votes|{ids[1]:("spam","Rechnung")},votes|{ids[0]:("legitimate","Bank")}):
            with self.assertRaises(ValueError):
                commit_reviews(s,s.analysis,{gid:bad})
        old = s.analysis
        commit_reviews(s,old,{gid:votes})
        s.analyze()
        self.assertFalse(s.rules)
        with self.assertRaises(ValueError):
            commit_reviews(s,old,{gid:votes})
        s.undo()
        self.assertTrue(all(r["state"]=="provisional" for r in s.rows()))
        prep.partition(s,ids[:1],"Teilen")
        s.analyze()
        self.assertEqual(len(prep.grouped(s.analysis)),2)

    def test_cache_restore(self):
        s,t = self.load(corpus())
        with s.db:
            s.db.execute("UPDATE preparation SET features='{}'")
        snapshot = s.backup()
        target = self.p/"recovery"
        restore(snapshot,target)
        other = Store(target)
        self.addCleanup(other.db.close)
        other.analyze()
        self.assertEqual(other.db.execute("PRAGMA user_version").fetchone()[0],2)
        for table in ("mail","originals","sources","history","settings","manifests"):
            query = "SELECT * FROM "+table
            self.assertEqual(list(s.db.execute(query)),list(other.db.execute(query)))
        self.assertEqual(prep.metrics(other.analysis)["Prüfgruppen"],11)

    def test_domains(self):
        self.assertEqual(registered("a.b.co.uk"),"b.co.uk")
        self.assertEqual(registered("a.b.github.io"),"b.github.io")
        self.assertEqual(registered("a.city.kawasaki.jp"),"city.kawasaki.jp")
        for d in ("gmail.com","gmx.de","web.de","outlook.com","x.salesforce.com","eu.amazonses.com","co.uk"):
            self.assertFalse(company(d,[d]))
        self.assertFalse(company("foo.example",["other.example"]))
        self.assertTrue(company("notgmail.com",["notgmail.com"]))

    def test_provider(self):
        def records():
            for i in range(8):
                case = (("eins" if i%2 else "zwei")+"@gmail.com",*CASES[5][1:])
                yield build(case,i),False,case[3],case[4],""
        s,t = self.load(records())
        s.configure("companies",["gmail.com"])
        s.analyze()
        self.assertEqual(len(prep.grouped(s.analysis)),2)

    def test_counts(self):
        for size,count in ((1,1),(2,1),(3,2),(5,2),(6,3),(15,3),(16,4),(51,5),(100,5),(101,6)):
            group = [dict(sha=str(i),date=f"{i:04}",address="a",topic="x",structure="x",hosts="h")
                     for i in range(size)]
            self.assertEqual(len(select(group)),count)
        self.assertEqual(len(select(group[:8],(1,2,3,5,6,7))),5)

    def test_terms(self):
        for term in ("Beleg","Dokument","Rechnungsbeleg","Abrechnungsbeleg","XRechnung","E-Rechnung",
                     "ZUGFeRD-Rechnung","Facture","Factuur","Invoice"):
            raw = (f"From: a@b.test\r\nSubject: {term}\r\n\r\nEin allgemeiner Hinweis zur Ablage.").encode()
            self.assertEqual(parse(raw,True)["features"]["category"]=="Rechnung",term not in ("Beleg","Dokument"))

    @unittest.skipUnless(os.name=="nt" or os.environ.get("DISPLAY"),"Tk")
    def test_assistant(self):
        from app import App, tk, style
        from workspace import Workspace
        from tkinter import ttk
        case = CASES[5]
        s,t = self.load((build(case,i),False,case[3],case[4],"") for i in range(13))
        root = tk.Tk()
        self.addCleanup(root.destroy)
        style(root)
        win = Workspace(App(root,s))
        win.auto.set(False)
        root.update()
        win.next_group()
        root.update()
        modal = win.w.grab_current()
        buttons = {b.cget("text"):b for frame in modal.winfo_children() for b in frame.winfo_children()
                   if isinstance(b,(ttk.Radiobutton,ttk.Button))}
        with patch("assistant_ui.messagebox.askyesnocancel",return_value=True):
            for _ in range(3):
                buttons["Legitim"].invoke()
                buttons["Nächste / Abschließen"].invoke()
        self.assertEqual(len(win.staged),1)
        self.assertFalse(any(r["state"]=="confirmed" for r in s.rows()))
        with patch("assistant_ui.messagebox.askyesno",return_value=True),patch.object(win,"run"):
            win.finish()
        self.assertEqual(sum(r["origin"]=="Repräsentativ geprüft" for r in s.rows()),3)
        self.assertEqual(sum(r["origin"]=="Gruppenprüfung · übernommen" for r in s.rows()),10)
