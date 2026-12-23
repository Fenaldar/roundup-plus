import json
import os
import subprocess
import sys
import tempfile
import unittest
import zipfile
from pathlib import Path
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT/"src"))
from exporter import export, report, cell
from inputs import messages, local, MESSAGE
from store import Store, restore, digest
from preview import parse

RAW = (b"From: =?utf-8?Q?J=C3=B6rg?= <a@xn--bcher-kva.test>\r\n"
       b"Subject: =?utf-8?Q?Gr=C3=BC=C3=9Fe?=\r\nDate: Fri, 10 Apr 2026 10:00:00 +0200\r\n"
       b"Message-ID: <001@test>\r\n\r\nEine Nachricht mit mindestens dreissig Zeichen.")
OTHER = RAW.replace(b"001",b"002")
A,B = map(digest,(RAW,OTHER))


class TestManager(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.p = Path(temp.name).resolve()
        self.s = Store(self.p/"corpus")
        self.addCleanup(self.s.db.close)
        self.eml = self.p/"one.EML"
        self.eml.write_bytes(RAW)
        self.zip = self.p/"two.zip"
        with zipfile.ZipFile(self.zip,"w") as z:
            z.writestr("a/b.eml", OTHER)
            z.writestr("a/c.eml", RAW)

    def test_preview(self):
        meta = parse(RAW)
        self.assertEqual((meta["subject"],meta["name"]),("Grüße","Jörg"))
        self.assertIn("bücher.test",meta["detail"])
        self.assertFalse(parse(b"From: x\r\n"+RAW)["address"])
        with patch("socket.socket",side_effect=AssertionError):
            data = parse(b"From: bad\nContent-Type: multipart/mixed; boundary=X\n\n"
                         b"--X\nContent-Type: text/html; charset=unknown\n\n"
                         b"<script>secret</script><img src='http://pixel.test'><a href='javascript:x'>ok</a>\n"
                         b"--X\nContent-Type: application/octet-stream\nContent-Disposition: attachment; filename=x.exe\n\n"
                         b"never-render\n--X--\n")
        self.assertEqual(data["attachments"],1)
        self.assertIn("javascript:x", data["detail"])
        for x in ("secret","pixel.test","never-render"):
            self.assertNotIn(x,data["detail"])

    def test_import(self):
        self.s.ingest([self.p,self.zip,self.zip],"legitimate","B","Eingang")
        self.assertEqual(sum(r["copies"] for r in self.s.rows()),5)
        self.assertEqual(len(self.s.rows()),2)
        self.assertEqual(self.s.db.execute("SELECT raw FROM originals WHERE sha=?",(A,)).fetchone()[0],RAW)
        self.s.change([A,B],dict(label="spam",state="confirmed",category="Test",dataset="development"))
        self.s.undo()
        self.assertEqual(self.s.rows()[0]["box"],"B")
        self.assertEqual(self.s.rows()[0]["state"],"provisional")
        self.s.change([A],dict(state="confirmed",dataset="development"))
        self.s.ingest([self.eml],"spam")
        self.assertEqual(self.s.rows()[0]["conflict"],1)
        with self.assertRaises(ValueError):
            export(self.s,"development")
        with self.assertRaises(ValueError):
            self.s.change([A],dict(label="spam"))
        self.s.change([A],dict(label="legitimate"),acknowledge=True)
        self.assertEqual(self.s.rows()[0]["dataset"],"development")

    def test_freeze(self):
        self.s.ingest([self.zip])
        self.s.change([A],dict(dataset="validation"))
        self.s.change([B],dict(dataset="development"))
        self.assertTrue(all(r["overlap"] for r in self.s.rows()))
        self.s.freeze()
        self.assertNotIn("Grüße",self.s.detail(A))
        for ids in ([B,A],[A],[B]):
            with self.assertRaises(ValueError):
                self.s.change(ids,dict(dataset="validation" if ids==[B] else "inbox"))
        self.s.change([A],dict(dataset="inbox"),"Verwechslung",True)
        self.assertEqual(self.s.rows()[0]["dataset"],"development")

    def test_reports_backup(self):
        self.s.ingest([self.zip])
        self.s.change([A,B],dict(state="confirmed",label="spam",dataset="development",category="=2"))
        self.assertEqual(cell(" =x"),"' =x")
        d = Path(report(self.s,"Statistik"))
        for f in d.iterdir():
            for value in (A,"Grüße","xn--","Jörg","http","=2"):
                self.assertNotIn(value,f.read_text(encoding="utf-8-sig"))
        d = Path(export(self.s,"development",limit=1))
        self.assertEqual(len(list(d.rglob("*.zip"))),2)
        backup = self.s.backup()
        dest = self.p/"restore"
        restore(backup,dest)
        with self.assertRaises(ValueError):
            restore(backup,dest)
        copy = Store(dest)
        self.addCleanup(copy.db.close)
        self.assertEqual(copy.rows(),self.s.rows())
        self.assertEqual(copy.db.execute("SELECT count(*) FROM manifests").fetchone()[0],1)

    def test_abort(self):
        def stop(i):
            if i>=2:
                raise InterruptedError()
        with self.assertRaises(InterruptedError):
            self.s.ingest([self.zip],progress=stop)
        self.assertFalse(self.s.rows())
        self.eml.write_bytes(b"broken")
        self.s.ingest([self.eml,self.zip])
        self.s.change([A,B,digest(b"broken")],dict(state="confirmed",label="spam",dataset="development"))
        with self.assertRaises(InterruptedError):
            export(self.s,"development",progress=stop)
        self.assertFalse(list((self.s.path/"exports").iterdir()))
        self.assertEqual(len(list(Path(export(self.s,"development",zipped=False)).rglob("*.eml"))),2)

    def test_paths(self):
        if (ROOT.parents[1]/".git").exists():
            with self.assertRaises(ValueError):
                local(ROOT,True)
        for name in ("../a.eml","/a.eml","C:/evil.eml","a\\b.eml","a//b.eml"):
            with zipfile.ZipFile(self.zip,"w") as z:
                z.writestr(name.replace("\\","!"), RAW)
            if "\\" in name:
                self.zip.write_bytes(self.zip.read_bytes().replace(b"a!b.eml",b"a\\b.eml"))
            with self.assertRaises(ValueError):
                list(messages([self.zip]))
        with zipfile.ZipFile(self.zip,"w",zipfile.ZIP_DEFLATED) as z:
            z.writestr("a.eml",b"0"*100000)
        with self.assertRaises(ValueError):
            list(messages([self.zip]))
        with self.eml.open("wb") as f:
            f.truncate(MESSAGE+1)
        with self.assertRaises(ValueError):
            list(messages([self.eml]))

    def test_eligibility(self):
        self.s.ingest([self.zip],"spam")
        self.s.change([A,B],dict(dataset="validation"))
        for state in ("provisional","unchecked","excluded","review"):
            self.s.change([A,B],dict(state=state))
            with self.assertRaises(ValueError):
                export(self.s,"validation")
        self.s.change([A,B],dict(label="uncertain",state="confirmed"))
        with self.assertRaises(ValueError):
            export(self.s,"validation")
        self.s.change([A],dict(label="legitimate"),acknowledge=True)
        self.s.freeze()
        with self.assertRaises(ValueError):
            export(self.s,"development")
        out = Path(export(self.s,"validation"))
        self.assertEqual(next(out.rglob("manual.labels")).read_bytes(),(A+" legitimate\n").encode())
        with self.s.db:
            self.s.db.execute("UPDATE originals SET raw=? WHERE sha=?",(b"damaged",A))
        with self.assertRaises(ValueError):
            export(self.s,"validation")
        with self.assertRaises(ValueError):
            self.s.backup()

    def test_damaged_and_nested(self):
        self.zip.write_bytes(b"PK\x03\x04invalid")
        with self.assertRaises(ValueError):
            list(messages([self.zip]))
        data = RAW
        for i in range(20):
            boundary = f"edge{i}".encode()
            data = (b"Content-Type: multipart/mixed; boundary="+boundary+b"\r\n\r\n--"+boundary+
                    b"\r\n"+data+b"\r\n--"+boundary+b"--\r\n")
        with self.assertRaises(ValueError):
            parse(data)
        alias = self.p/"alias.eml"
        alias.hardlink_to(self.eml)
        with self.assertRaises(ValueError):
            list(messages([alias]))

    @unittest.skipUnless(os.name=="nt" or os.environ.get("DISPLAY"),"Grafische Sitzung erforderlich")
    def test_desktop(self):
        from app import App, tk, style
        self.s.ingest([self.zip])
        root = tk.Tk()
        self.addCleanup(root.destroy)
        style(root)
        app = App(root,self.s)
        root.update()
        app.browse()
        root.update()
        app.search.focus_force()
        root.update()
        app.search.event_generate("<KeyPress-s>")
        root.update()
        self.assertTrue(all(r["label"]=="unclassified" for r in self.s.rows()))
        app.view.focus_force()
        root.update()
        app.search.delete(0,"end")
        app.view.event_generate("<KeyPress-l>")
        root.update()
        self.assertEqual(sum(r["label"]=="legitimate" for r in self.s.rows()),1)
        app.undo()
        self.assertTrue(all(r["label"]=="unclassified" for r in self.s.rows()))

    def test_export(self):
        self.s.ingest([self.zip])
        self.s.change([A,B],dict(state="confirmed",label="phishing",dataset="development"))
        self.s.change([B],dict(label="legitimate"),acknowledge=True)
        for zipped in (True,False):
            root = Path(export(self.s,"development",zipped=zipped))/"development"
            self.assertEqual(json.loads((root/"manifest.json").read_text())["labels"],{A:"spam",B:"legitimate"})
            for label,raw in (("spam",RAW),("legitimate",OTHER)):
                self.assertEqual(list(messages(list((root/label).iterdir())))[0][1],raw)
            if os.environ.get("PHP_E2E"):
                self.php(root)

    def php(self, root):
        config = root/"config"
        config.mkdir(mode=0o700)
        conf = config/"profiles.conf"
        conf.write_text('[profile bypass]\nenabled = []\ndefault = "inbox"\n[mailbox A]\nprofile = "bypass"\n')
        conf.chmod(0o600)
        cli = ROOT.parents[1]/"sources/benchmark.php"
        subprocess.run(["php",cli,"--labels",root/"manual.labels",config,"A",root/"spam",
                        root/"results",root/"legitimate"],check=True)
        self.assertTrue((root/"results/COMPLETE").exists())


if __name__=="__main__":
    unittest.main()
