"""Windows only. Synthetic mixed corpus, including near misses and poisoned templates."""
import json
import random
import tempfile
import threading
import time
import zipfile
from pathlib import Path
from scale import memory, App, style, tk, export, Store, digest
from review import commit_reviews
from preparation import grouped, metrics, sample

TYPES = [
    ("Rechnung","Rechnung","Ihre Rechnung mit Rechnungsnummer {i} finden Sie im Anhang."),
    ("Newsletter","Newsletter","Neuigkeiten im Abonnement für Woche {i}. Abmeldelink unten."),
    ("Bestellung","Order Confirmation","Bestellnummer {i}. Vielen Dank für Ihre Bestellung."),
    ("Lieferung","Versandbestätigung","Die Trackingnummer lautet {i}. Paket ist unterwegs."),
    ("Bank","Kontoauszug","Ihr Kontoauszug für den Abrechnungszeitraum {i} ist verfügbar."),
    ("Gutschrift","Credit Note","Anbei unsere Gutschrift zur Kundennummer {i}."),
    ("Terminbestätigung","Terminbestätigung","Ihr Termin wurde vereinbart. Buchung {i} ist verbindlich."),
    ("Unerwünschte Werbung","Garantierter Gewinn","Sofort reich mit Angebot Nummer {i}. Jetzt bestellen!"),
]


def message(i,t,variant=0):
    cat,subject,body = TYPES[t%len(TYPES)]
    domain = f"firma{t//4}.test"
    sender = f"Team {t} <post{t%4}@{domain}>"
    if variant==1:
        sender = sender.replace(domain,"imitation.test")
    if variant==2:
        body = "Bitte Passwort bestätigen, sonst droht die Sperrung des Kontos."
    if variant==3:
        subject = "Rückfrage zum Vertrag"
    if variant==4:
        sender = f"Kontakt {i} <neu@kontakt{i}.test>"
    if variant==5:
        return f"defekt {i}".encode()
    link = domain if variant!=6 else "anderes-ziel.test"
    reply = "Reply-To: konto@extern.test\r\n" if variant==7 else ""
    payload = body.format(i=i)+f"\r\nhttps://{link}/info/{i}\r\nFreundliche Grüße"
    mime = "Content-Type: text/plain; charset=utf-8\r\n\r\n"+payload
    if cat=="Rechnung":
        mime = ("Content-Type: multipart/mixed; boundary=X\r\n\r\n--X\r\n"+mime+
                "\r\n--X\r\nContent-Type: application/pdf\r\nContent-Disposition: attachment; "
                f"filename=rechnung-{i}.pdf\r\n\r\nsynthetic\r\n--X--\r\n")
    return (f"From: {sender}\r\nTo: team@example.test\r\n{reply}Subject: {subject} {i}\r\n"
            f"Date: {1+i%28} Apr 2026 10:{i%60:02}:00 +0200\r\nMessage-ID: <{i}@example.test>\r\n"+mime).encode()


def trial(path,n,capture=None):
    rng = random.Random(246)
    files,truth = [],{}
    templates = 48 if n<5000 else 96
    for start in range(0,n,1800):
        files.append(path/f"{start}.zip")
        with zipfile.ZipFile(files[-1],"w",zipfile.ZIP_DEFLATED) as z:
            for i in range(start,min(n,start+1800)):
                seed = i<templates*3
                t = i%templates if seed else rng.randrange(templates)
                variant = 0 if seed or rng.random()>.105 else rng.randint(1,7)
                raw = message(i,t,variant)
                z.writestr(f"{i}.eml",raw)
                truth[digest(raw)] = (t,variant,seed,i)
    root = tk.Tk()
    if not capture:
        root.withdraw()
    style(root)
    s = Store(path/"data")
    app = App(root,s)
    root.update()
    stats = dict(n=n)
    clock = time.perf_counter

    def measure(name,fn):
        errors = []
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

    measure("import",lambda:s.ingest(files,box="A",folder="Eingang"))
    assert len(s.rows())==n
    s.change(list(truth),dict(dataset="development"))
    for sha,(t,variant,seed,i) in truth.items():
        if seed:
            label = "spam" if t%8==7 or (t%48==0 and i==t) else "legitimate"
            s.change([sha],dict(label=label,category=TYPES[t%8][0],state="confirmed"))
    measure("analysis",s.analyze)
    groups = {}
    measure("group",lambda:groups.update(grouped(s.analysis)))
    stats.update(metrics(s.analysis))
    for group in groups.values():
        if group[0]["joint"]:
            assert all(truth[r["sha"]][1] in (0,3) for r in group)
            assert len({truth[r["sha"]][0] for r in group})==1
    stats["db_bytes"] = (s.path/"corpus.sqlite3").stat().st_size
    start = clock()
    app.refresh()
    root.update()
    stats["refresh_s"] = clock()-start
    if capture:
        capture(root,app)
    eligible = [g for g in groups.values() if g[0]["queue"]==0]
    accepted = [r for g in eligible for r in g]
    for r in accepted:
        t,variant,seed,i = truth[r["sha"]]
        assert not variant and not seed and t%48 and r["suggested"]==TYPES[t%8][0]
        assert r["proposal"]==("spam" if t%8==7 else "legitimate")
    stats.update(seeds=templates*3,unclear=sum(r["proposal"]=="uncertain" and r["queue"]!=8 for r in s.analysis),
                 sample=len(sample(accepted,"Je Gruppe",2,"246")),eligible=len(accepted))
    # Export an entire prefix of groups within the unchanged PHP limit.
    first,rest = [],[]
    for g in eligible:
        (first if len(first)+len(g)+templates*3<=2000 else rest).extend(g)
    def accept(batch):
        votes = {}
        for gid,g in grouped(batch).items():
            votes[gid] = {}
            for sha in g[0]["sample_ids"]:
                assert s.detail(sha)
                votes[gid][sha] = (g[0]["proposal"],g[0]["suggested"])
        commit_reviews(s,s.analysis,votes)
    measure("confirm",lambda:accept(first))
    measure("export",lambda:export(s,"development"))
    stats.update(exported=len(first)+templates*3,batches=1+bool(rest))
    if rest:
        s.analyze()
        accept(rest)
    print(json.dumps(stats,ensure_ascii=False),flush=True)
    root.destroy()
    s.db.close()


if __name__=="__main__":
    for size in (3763,10000):
        with tempfile.TemporaryDirectory() as temp:
            trial(Path(temp).resolve(),size)
