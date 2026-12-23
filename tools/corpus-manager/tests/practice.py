"""Independent truth table, reproducible EML and scripted operator decisions."""
import json
import sys
import tempfile
import time
import zipfile
from datetime import datetime, timedelta, timezone
from email.message import EmailMessage
from email.policy import SMTP
from pathlib import Path

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/"src"))
import preparation as prep
from store import Store, digest

# sender, new, references, subject, expected category, business text
CASES = [
 ("beleg@quarzau.example",3,1,"Ihre Rechnung R.","Rechnung","Die Positionen zum Wartungsvertrag finden Sie in der Anlage."),
 ("post@tannvio.example",2,1,"Factuur ","Rechnung","Uw maandelijkse factuur voor het onderhoud staat klaar."),
 ("host@blauhost.example",2,2,"Invoice ","Rechnung","Your hosting plan includes storage and managed backups."),
 ("ina@nebelrad.example",2,1,"Rechnungsbeleg ","Rechnung","Anbei die Abrechnung der Ersatzteile zu Ihrem Liefervertrag."),
 ("rat@leasora.example",1,1,"Abrechnungsbeleg ","Rechnung","Die vereinbarte Leasingrate wird zum Monatsende eingezogen."),
 ("ben@nebelrad.example",13,0,"Rechnungsbeleg ","Rechnung","Anbei die Abrechnung der Ersatzteile zu Ihrem Liefervertrag."),
 ("info@flutopal.example",10,0,"Der Beleg RE","Rechnung","Für Ihre Kundennummer liegt das Dokument im Anhang bereit."),
 ("lager@wiesenrot.example",8,0,"Lieferschein ","Lieferung","Die Lieferung erfolgt im vereinbarten Zeitfenster an das Lager."),
 ("news@nebelrad.example",5,0,"Newsletter ","Newsletter","Unser Werkstattbericht zeigt neue Modelle und Termine zur Messe."),
 ("auftrag@kieselmond.example",27,0,"Auftragsbestätigung ","Bestellung","Vielen Dank für Ihren Auftrag zur Ausstattung der Seminarräume."),
 ("konto@monddepot.example",24,0,"Depotabrechnung ","Bank","Die Übersicht enthält alle Buchungen im Berichtszeitraum."),
 ("logistik@farnring.example",22,0,"Versandbestätigung ","Lieferung","Ihr Paket ist auf dem Weg zum regionalen Verteilzentrum."),
 ("service@haferfels.example",18,0,"Credit Note ","Gutschrift","Wir schreiben Ihnen den Betrag für die Rücksendung gut."),
]
RISKS = ("reply","link","payment","file","login","bank","mime","spoof","password","account")


def build(case,i,risk=""):
    address,_,_,subject,cat,text = case
    local,domain = address.split("@")
    msg = EmailMessage(policy=SMTP)
    display = local.title()+" "+domain.split(".")[0].title()
    if i%3==0:
        display += " Service"
    msg["From"] = display+" <"+(address if risk!="spoof" else "post@fremdkopie.example")+">"
    msg["To"] = "test@labor.example"
    msg["Message-ID"] = f"<praxis-{i}@labor.example>"
    if risk=="reply":
        msg["Reply-To"] = "umleitung@fremdkopie.example"
    date = datetime(2025,1,1,tzinfo=timezone.utc)+timedelta(days=i*3,minutes=i*7)
    msg["Date"] = date
    code = 20260000+i*19
    msg["Subject"] = subject+str(code)+(" für Ihre Kundennummer "+str(500+i) if "Beleg RE" in subject else "")
    target = domain if risk!="link" else "umweg.example"
    extra = {"payment":"Bitte neue Zahlungsanweisungen beachten.","bank":"Geänderte Bankverbindung.",
             "login":"Login erforderlich.","password":"Bitte Passwort bestätigen.",
             "account":"Kontosperrung angekündigt."}.get(risk,"")
    name = ["Jona","Lina","Mira","Uwe","Robin"][i%5]
    product = ["Nord","Süd","West","Mitte"][i%4]
    body = (f"Guten Tag {name},\n{text}\nVorgang {code} vom {date:%d.%m.%Y} um {date:%H:%M} Uhr.\n"
            f"Standort {product}, Bereich Technik. Kundennummer {1432+i}. Summe {i*7+1},50 EUR.\n"
            f"{extra}\nWeitere Informationen https://{target}/archiv/{i}\nViele Grüße aus dem Serviceteam")
    msg.set_content(body)
    if cat in ("Bank","Bestellung") or risk=="mime":
        msg.add_alternative("<p>"+body+"</p>",subtype="html")
    if cat in ("Rechnung","Gutschrift","Bank","Lieferung"):
        ext = "zip" if risk=="file" else "pdf"
        msg.add_attachment(b"synthetic inert text",maintype="application",subtype=ext,filename=f"Beleg-{code}.{ext}")
    for j,part in enumerate(msg.walk()):
        if part.is_multipart():
            part.set_boundary(f"synthetic-{i}-{j}")
    return msg.as_bytes()


def corpus(cases=CASES):
    i = 0
    for case in cases:
        for j in range(case[1]+case[2]):
            i += 1
            yield build(case,i),j<case[2],case[3],case[4],""
    for j in range(50-sum(c[2] for c in cases)):
        i += 1
        case = (f"alt@archiv{j}.example",0,1,"Angebot ","Angebot","Preisliste und Konditionen der Schulung im Frühjahr.")
        yield build(case,i),True,case[3],case[4],""
    for risk in RISKS:
        i += 1
        case = cases[5]
        yield build(case,i,risk),False,case[3],case[4],risk


def setup(path,records):
    s = Store(path/"data")
    truth = {}
    z = path/"synthetisch.zip"
    with zipfile.ZipFile(z,"w") as out:
        for i,(raw,ref,topic,cat,risk) in enumerate(records):
            out.writestr(f"{i}.eml",raw)
            truth[digest(raw)] = (ref,topic,cat,risk,"phishing" if risk else "legitimate")
    s.ingest([z],"legitimate","A","Labor",automatic=False)
    s.change(list(truth),dict(dataset="development"))
    for sha,(ref,topic,cat,risk,label) in truth.items():
        if ref:
            s.change([sha],dict(state="confirmed",label=label,category=cat))
    if hasattr(prep,"assess"):
        s.configure("companies",["nebelrad.example"])
    s.analyze()
    return s,truth


def simulate(s,truth):
    modern = hasattr(prep,"assess")
    groups = prep.grouped(s.analysis)
    pending = [r for r in s.analysis if not truth[r["sha"]][0]]
    eligible = {k:g for k,g in groups.items() if g[0].get("joint",g[0]["queue"]==0)}
    included = {r["sha"] for g in eligible.values() for r in g}
    stats = prep.metrics(s.analysis)
    stats.update(joint=len(eligible),mixed=sum(len(g) for g in eligible.values()
        if len({truth[r["sha"]][1] for r in g})>1),
        missed=sum(bool(truth[r["sha"]][3]) and not (r["warnings"] or r["contradiction"] or
            (truth[r["sha"]][3]=="mime" and "MIME" in r.get("codes",[]) and not r["joint"])) for r in pending),
        unsafe=sum(bool(truth[x][3]) for x in included),
        wrong=sum(r["proposal"] not in ("uncertain",truth[r["sha"]][4]) for r in pending),
        wrong_category=sum(r["suggested"]!=truth[r["sha"]][2] for r in pending),
        alerts=sum(bool(r["warnings"] or r["contradiction"]) for r in pending))
    start = time.perf_counter()
    opened = []
    def visit(sha):
        assert s.detail(sha)
        opened.append(sha)
        return truth[sha][4],truth[sha][2]
    if eligible and modern:
        from review import commit_reviews
        votes = {k:{x:visit(x) for x in g[0]["sample_ids"]} for k,g in eligible.items()}
        commit_reviews(s,s.analysis,votes)
    elif eligible:
        prep.confirm(s,s.analysis,{r["sha"]:dict(label=r["proposal"],category=r["suggested"],state="confirmed")
                                   for g in eligible.values() for r in g})
    stats.update(reps=len(opened),batches=int(bool(eligible)),bulk_only=len(included)-len(opened))
    for r in pending:
        sha = r["sha"]
        if sha not in included:
            label,category = visit(sha)
            s.change([sha],dict(label=label,category=category,state="confirmed"),"Synthetische Prüfung",True)
    stats.update(seconds=round(time.perf_counter()-start,3),views=len(opened),
                 final_errors=sum(r["label"]!=truth[r["sha"]][4] or r["category"]!=truth[r["sha"]][2]
                                  for r in s.rows()))
    return stats


if __name__=="__main__":
    with tempfile.TemporaryDirectory() as tmp:
        store,truth = setup(Path(tmp).resolve(),corpus())
        try:
            print(json.dumps(simulate(store,truth),ensure_ascii=False))
        finally:
            store.db.close()
