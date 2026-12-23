"""Synthetic messages only. Never fetch links or unpack attachments."""
import os
import tempfile
import unittest
from email.message import EmailMessage
from email.policy import SMTP
from pathlib import Path
from unittest.mock import patch
from uuid import UUID

from practice import setup, prep
from preview import parse
from findings import SEC, CATALOG, deceptive
from diagnosis import compare, render
from store import digest

TEXT = "Ihre monatliche Abrechnung für Wartung und Pflege der Anlage finden Sie im Anhang."
FROM = "invoice@example.com"


def mail(i,extra="",subject="Rechnung zu deiner Bestellung",sender=FROM,bounce=None,
         link="",shown="Details",images=False,file=None,html=False,alternative=False):
    m = EmailMessage(policy=SMTP)
    m["From"] = sender
    m["Message-ID"] = f"<lab-{i}@labor.test>"
    m["Date"] = f"{1+i%27} Apr 2026 10:00:00 +0200"
    m["Subject"] = f"{subject} #{1000+i}"
    if bounce:
        m["Return-Path"] = f"<{bounce}>"
    body = TEXT+"\n"+extra
    if html or link or images:
        markup = "<p>"+body+"</p>"
        if link:
            markup += f'<a href="{link}">{shown}</a>'
        if images:
            markup += "".join(f'<img src="cid:{k}">' for k in ("logo","spacer","sign"))
        if alternative:
            m.set_content(body)
            m.add_alternative(markup,subtype="html")
        else:
            m.set_content(markup,subtype="html")
        if images:
            for k in ("logo","spacer","sign"):
                m.add_related(b"\x89PNG\r\n\x1a\nsynthetic",maintype="image",subtype="png",
                              cid="<"+k+">",disposition="inline",filename=f"{k}-{UUID(int=i)}.png")
    else:
        m.set_content(body)
    if file:
        data,subtype,name = file
        m.add_attachment(data,maintype="application",subtype=subtype,filename=name)
    for n,part in enumerate(m.walk()):
        if part.is_multipart():
            part.set_boundary(f"lab-{i}-{n}")
    return m.as_bytes()


def records():
    for i in range(197):
        series = i%5
        raw = mail(i,"Zahlung per Lastschrift." if i%2 else "Hinweis zur E-Rechnung und XRechnung.",
                   sender=f"buchung@serie{series}.example",bounce=f"{i}@bounce.serie{series}.example",
                   link=f"https://serie{series}.example/order/{10000+i}?utm_source=test&token={i}",
                   images=True,file=(b"%PDF-1.6\nsynthetic","octet-stream",f"Rechnung-{10000+i}.pdf"))
        yield raw,i<50,"Rechnung","Rechnung",""


class Findings(unittest.TestCase):
    def load(self,rows):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        s,_ = setup(Path(tmp.name).resolve(),rows)
        self.addCleanup(s.db.close)
        return s

    def series(self,raw,refs=0):
        s = self.load((b,i<refs,"Rechnung","Rechnung","") for i,b in enumerate(raw))
        index = {r["sha"]:r for r in s.analysis}
        return [index[digest(b)] for b in raw]

    @unittest.skipUnless(os.name=="nt" or os.environ.get("DISPLAY"),"Tk")
    def test_diagnostic_filter(self):
        from app import App, tk, style
        from workspace import Workspace
        from tkinter import ttk
        s = self.load((mail(i,"Neue Bankverbindung." if i==0 else ""),False,"Rechnung","Rechnung","")
                      for i in range(4))
        root = tk.Tk()
        self.addCleanup(root.destroy)
        style(root)
        win = Workspace(App(root,s))
        win.report(compare(s))
        root.update()
        dialog = win.w.grab_current()
        controls = [widget for frame in dialog.winfo_children() for widget in frame.winfo_children()]
        next(w for w in controls if isinstance(w,ttk.Combobox)).set("BANK")
        next(w for w in controls if isinstance(w,ttk.Button) and w.cget("text")=="Nachrichten filtern").invoke()
        root.update()
        self.assertEqual(len(win.subset),1)
        self.assertEqual(len(win.data),1)
        self.assertFalse(any(r["queue"]==8 for r in win.rows))

    def test_legacy_comparison(self):
        from practice import corpus
        s = self.load(corpus())
        old = prep.evaluate(s,lambda _:None,legacy=True)[0]
        self.assertEqual([prep.metrics(old)[k] for k in ("Einzelprüfungen","Prüfgruppen","Auffälligkeiten")],[42,11,10])
        self.assertIn(("Vergleich","Auffällige Nachrichten",10,9),compare(s))

    def test_same_subject(self):
        a = "Zusammenfassung sämtlicher Lieferungen unserer regionalen Produktionsstätten im letzten Quartal."
        b = "Digitale Kopie aller archivierten Lizenzbescheinigungen aus dem vergangenen Kalenderjahr."
        rows = self.series([mail(i,a if i<4 else b) for i in range(8)])
        self.assertEqual(len({r["gid"] for r in rows}),2)
        self.assertTrue(all(r["joint"] and "TEMPLATE" in r["codes"] for r in rows))

    def test_return(self):
        for addr,code in [(FROM,None),("a@example.com","RETURN_LOCAL"),
                          ("12345@bounces.example.com","RETURN_SUB"),("uuid@awsses.example.com","RETURN_SUB"),
                          ("b@external-mail.example","RETURN_UNKNOWN"),("b@eu.amazonses.com","RETURN_SERVICE"),
                          ("b@example.com.attacker.test","RETURN_SIMILAR"),("b@examp1e.com","RETURN_SIMILAR")]:
            f = parse(mail(1,bounce=addr),True)["features"]
            self.assertEqual([x for x in f["codes"] if x.startswith("RETURN")],[code] if code else [])
        self.assertFalse(deceptive("xn--bcher-kva.de","post.xn--bcher-kva.de"))
        self.assertIn("RETURN_UNKNOWN",parse(mail(2,sender="a@abc.github.io",bounce="a@xyz.github.io"),True)["features"]["codes"])

    def test_series_and_comparison(self):
        s = self.load(records())
        current = s.analysis
        version = s.version()
        with patch("socket.socket",side_effect=AssertionError):
            result = compare(s)
        self.assertIs(s.analysis,current)
        self.assertEqual(version,s.version())
        self.assertEqual(sum(r["queue"]==8 for r in current),50)
        self.assertEqual(len(current),197)
        for r in current:
            self.assertTrue({"INLINE","LOGO","SPACER","PDF_GENERIC","RETURN_SUB","URL_TRACK","URL_TOKEN"}<=set(r["codes"]))
            self.assertFalse(r["warnings"])
            self.assertEqual(r["neutral"],"Rechnung")
        self.assertLessEqual(prep.metrics(current)["Einzelprüfungen"],44)
        for ext in ("csv","md"):
            report = render(result,ext)
            for private in ("serie0","buchung@",".pdf","https://","10000","Wartung","Bestellung"):
                self.assertNotIn(private,report)
        self.assertIn(("Vergleich","Sichtungen gesamt",147,20),result)

    def test_danger(self):
        risks = [("Unsere Bankverbindung wird sich ändern.", "BANK"),
                 ("Beachten Sie die Änderung der Bankverbindung.","BANK"),
                 ("Bitte verwenden Sie die neue IBAN.","BANK"),
                 ("Ab sofort überweisen Sie bitte an Z.","PAYMENT"),
                 ("Bitte Zahlungsdaten aktualisieren.","PAYMENT"),
                 ("Payment instructions have changed.","PAYMENT"),
                 ("Please pay immediately.","PRESSURE"),
                 ("Bitte geben Sie Ihre Zugangsdaten ein.","ACCESS"),
                 ("New beneficiary for this invoice.","PAYEE"),
                 ("Geänderter Zahlungsempfänger.","PAYEE"),
                 ("Neue Vertragsnummer.","ACCOUNT_ID")]
        raw = [mail(0)]+[mail(i+1,clause,bounce=FROM) for i,(clause,_) in enumerate(risks)]
        for r,(_,code) in zip(self.series(raw,1)[1:],risks):
            self.assertIn(code,r["warnings"])
            self.assertFalse(r["joint"])
            if code!="ACCOUNT_ID":
                self.assertEqual(r["queue"],5)

    def test_silent_field_change(self):
        rows = self.series([mail(i,"Zahlungsempfänger: "+("A" if i<2 else "B")) for i in range(3)],1)
        self.assertIn("PAYEE",rows[-1]["warnings"])
        rows = self.series([mail(i,"Kundennummer: "+str(10+(i==2))) for i in range(3)],1)
        self.assertIn("ACCOUNT_ID",rows[-1]["warnings"])

    def test_links_and_files(self):
        raw = [mail(0,link="https://example.com/1"),mail(1,link="https://neuland.test/1"),
               mail(2,link="https://a.example.com/2"),mail(3,link="https://other.test",shown="https://example.com"),
               mail(4,file=(b"MZinert","pdf","report.pdf")),mail(5,file=(b"PK\x03\x04","zip","report.zip")),
               mail(6,file=(b"GIF89a","pdf","report.pdf")),mail(7,link="https://example.com/?r=https%3A%2F%2Fother.test")]
        for r,c in zip(self.series(raw,1)[1:],("LINK_NEW","LINK_SUB","LINK_MASK","FILE_ACTIVE","FILE_ACTIVE","FILE_TYPE","LINK_REDIRECT")):
            self.assertIn(c,r["codes"])
            self.assertFalse(r["joint"])

    def test_multiple_and_dedup(self):
        raw = mail(1,"Neue Bankverbindung! Neue Bankverbindung! Passwort bestätigen.",
                   bounce="x@example.com.bad.test",file=(b"MZ","pdf","x.pdf"))
        r, = self.series([raw])
        self.assertTrue({"BANK","ACCESS","RETURN_SIMILAR","FILE_ACTIVE"}<=set(r["warnings"]))
        self.assertEqual(len(r["codes"]),len(set(r["codes"])))
        self.assertEqual(r["reason"].count("Bankverbindung einzeln prüfen"),1)
        self.assertEqual(r["queue"],5)

    def test_ordinary_and_categories(self):
        for extra in ("Zahlbar in 14 Tagen.","Zahlung per Lastschrift.","Bankverbindung bleibt unverändert.",
                      "Our bank details have not changed.","Neue Geschäftszeiten.","Rechnungsbetrag 22 EUR."):
            f = parse(mail(1,extra),True)["features"]
            self.assertFalse(any(CATALOG[c][0]==SEC for c in f["codes"]),extra)
        rows = self.series([mail(i,subject="Ihre Rechnung und Bestellung") for i in range(2)])
        self.assertTrue(all("CATEGORY" in r["warnings"] and not r["joint"] for r in rows))

    def test_templates(self):
        rows = self.series([mail(i,subject="Hosting Rechnung "+("a.test, b.test" if i%2 else "c.test"),
                                extra="Neue E-Rechnung mit UBL und CII." if i%2 else "") for i in range(4)]
                           +[mail(i,subject="Sammelrechnung Rechnung") for i in range(4,8)])
        self.assertEqual(len({r["gid"] for r in rows}),2)
        self.assertTrue(all(r["joint"] and "NO_REF" in r["codes"] for r in rows))

    def test_structure(self):
        rows = self.series([mail(i,html=bool(i%2),link=f"https://example.com/{i}" if i%2 else "") for i in range(6)])
        self.assertTrue(any("MIME" in r["codes"] for r in rows))
        self.assertFalse(any(r["warnings"] for r in rows))
        bad = b"Content-Type: text/plain\r\n"+mail(9)
        self.assertIn("MIME_ERROR",parse(bad,True)["features"]["codes"])


if __name__=="__main__":
    with tempfile.TemporaryDirectory() as tmp:
        store,_ = setup(Path(tmp).resolve(),records())
        try:
            print(render(compare(store),"md"))
        finally:
            store.db.close()

