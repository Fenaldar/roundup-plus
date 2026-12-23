"""Derived suggestions are ephemeral. Only explicit decisions change the corpus."""
import json
import random
import uuid
from collections import Counter, defaultdict
from datetime import datetime

from dataset_split import components
from inputs import require
from patterns import fingerprint
from preview import Analyzer
from store import now
from review import assess, DEFAULT, ALERT

QUEUE = ("Plausible Gruppen","Hoch","Mittel","Unklar","Widersprüchlich","Abweichung",
         "Technisch unzureichend","Zurückgestellt","Bestätigt","Validierung")
SAMPLE = ("Zufällig","Je Gruppe","Je Kategorie","Je Postfach","Ausreißer")


def load_rows(s, progress, legacy=False):
    db = s.db
    missing = [] if legacy else db.execute("""SELECT sha FROM preparation JOIN mail USING(sha)
        WHERE (features IS NULL OR NOT json_valid(features) OR CASE WHEN json_valid(features) THEN json_extract(features, '$.schema') IS NOT 'h' END) AND NOT reserved AND valid AND dataset!='validation' AND state!='excluded'""").fetchall()
    # Commit checkpoints independently. No classifications are written here.
    with Analyzer() as parser:
        for i in range(0,len(missing),32):
            with db:
                for j,(sha,) in enumerate(missing[i:i+32],i+1):
                    progress(f"Merkmale {j}/{len(missing)}")
                    raw = db.execute("SELECT raw FROM originals WHERE sha=?",(sha,)).fetchone()[0]
                    f = parser.inspect(raw,True).get("features")
                    if not f:
                        db.execute("UPDATE preparation SET features=NULL WHERE sha=?",(sha,))
                    if f:
                        db.execute("UPDATE preparation SET features=? WHERE sha=?",(json.dumps(f),sha))
    rows = []
    frozen = s.get("frozen")
    for i,item in enumerate(db.execute("""SELECT sha,valid,date,name,address,domain,subject,thread,campaign,
            similar,label,state,dataset,category,box,folder,origin,conflict,features,used,reserved,section,hold
            FROM mail JOIN preparation USING(sha) ORDER BY sha"""),1):
        progress(f"Analyse {i}")
        r = dict(item)
        data = r.pop("features")
        if r["dataset"]=="validation" and frozen:
            # Only opaque conversation keys are needed for overlap protection.
            r = {k:r[k] for k in ("sha","thread","campaign","similar","dataset","used","reserved","state")}
            r.update(box="",category="",locked=True)
        f = json.loads(data) if data and not r["reserved"] and r.get("valid") and r["state"]!="excluded" else {}
        h = f
        f = h.get("legacy",{})
        if not legacy:
            r.update(codes=set(h.get("codes",[])),fields=h.get("fields",{}),docs=h.get("docs",""),
                     transport=h.get("transport",""),alternative=h.get("alternative",False),destinations=h.get("destinations",[]),route=h.get("route",""),bounce=h.get("bounce",""))
            f = f | {k:h[k] for k in ("category","review_topic","words") if k in h}
        r.update(review_topic=f.get("review_topic",""),layout=f.get("layout",""),words=f.get("words",[]))
        r["neutral"] = f.get("category","")
        r["topic"] = f.get("topic","")
        r["family"] = fingerprint(r["domain"],r["topic"]) if r["topic"] and r["domain"] else ""
        r["structure"] = f.get("structure","")
        r["hosts"] = f.get("links","")
        r["rule"] = fingerprint(r.get("address"),r.get("name"),r["topic"],f.get("structure"),
                                f.get("links"),f.get("body"))
        risk = list(f.get("risk",[])) if legacy else []
        try:
            datetime.fromisoformat(r.get("date",""))
            readable = bool(f.get("enough") and r["topic"] and r["domain"] and r["valid"]
                            and r["address"].count("@")==1 and r["address"].split("@")[0])
        except ValueError:
            readable = False
        r.update(technical=not readable, warnings=risk, keyword=f.get("keyword",""))
        rows.append(r)
    for group in components(rows):
        if any(r["reserved"] for r in group) and any(r["used"] for r in group):
            for r in group:
                r["warnings"].append("Überschneidung mit Validierung")
    return rows


def analyze(s,progress):
    s.invalidate()
    version = s.version()[1]
    rows,rules = evaluate(s,progress)
    require(version==s.version()[1],"Bestand geändert. Erneut analysieren.")
    s.analysis,s.rules,s.revision = rows,rules,s.version()
    return " · ".join(f"{n} {k}" for k,n in metrics(rows).items())


def evaluate(s,progress,legacy=False):
    from findings import contextualize, finalize
    rows = load_rows(s,progress,legacy)
    controls = s.get("controls",{})
    if not legacy:
        for r in rows:
            if r["warnings"]:
                r["codes"].add("OVERLAP")
        contextualize(rows,controls)
    evidence = defaultdict(Counter)
    addresses, names, domains = set(),set(),set()
    known, days = set(),set()
    for r in rows:
        if (r["dataset"]=="development" and r["state"]=="confirmed" and not r["reserved"]
                and r["origin"] in ("Manuell","Einzelprüfung") and not r["conflict"]
                and r["label"] in ("legitimate","spam","phishing") and not r["technical"]
                and not r["warnings"]):
            decision = (r["label"],r["category"] or r["neutral"])
            day = (r["rule"],decision,r["date"][:10])
            evidence[r["rule"]][decision] += int(day not in days)
            days.add(day)
            known.add((r["address"],r["review_topic"],r["neutral"],r["layout"],r["hosts"]))
            addresses.add(r["address"])
            names.add(r["name"].casefold())
            domains.add(r["domain"])
    totals = {k:(sum(c.values()),max(c.values())) for k,c in evidence.items()}
    rules = {}
    stamp = now()
    for i,r in enumerate(rows,1):
        progress(f"Vorschläge {i}/{len(rows)}")
        if r["state"]=="excluded" or r.get("locked"):
            continue
        dev = r["dataset"]=="development"
        key = r["rule"]
        control = controls.get(key,"Aktiv")
        observations = evidence.get(key,{}) if dev else {}
        n,support = totals[key] if observations else (0,0)
        if n and control!="Gelöscht":
            rules[key] = (r["address"],r["topic"],n,support,n-support,stamp,control)
        active = control=="Aktiv"
        warnings = r["warnings"]
        category = r["neutral"]
        label = r["keyword"] or "uncertain"
        why = "Keine passende Einzelprüfung"
        level = "Niedrig"
        if not dev:
            why = "Erst Bestände trennen"
            label = "uncertain"
        elif not active:
            why = "Regel inaktiv"
            if control=="Nachprüfen":
                warnings.append("Stichprobenfehler")
        elif len(observations)==1:
            label,category = next(iter(observations))
            if r["keyword"] and r["keyword"]!=label:
                warnings.append("Risikohinweis widerspricht Referenz")
            level = "Hoch" if n>=3 else "Mittel"
            why = f"{n} Referenztage · Adresse, Name, Betreff, Text, MIME, Anhänge und Linkdomains gleichartig"
        elif not observations:
            if legacy and r["address"] in addresses and (
                    r["address"],r["review_topic"],r["neutral"],r["layout"],r["hosts"]) not in known:
                warnings.append("Bekannte Adresse mit verändertem Muster")
            elif r["name"].casefold() in names and r["domain"] not in domains:
                warnings.append("Bekannter Name mit anderer Domain")
        if r["category"] and r["category"]!=category:
            warnings.append("Vorhandene Kategorie weicht ab")
        if r["state"]=="review":
            warnings.append("Erneute Prüfung")
        conflict = (r["conflict"] or len(observations)>1 or
                    (label!="uncertain" and r["label"] not in ("unclassified",label)))
        if conflict:
            level,label,why = "Widersprüchlich","uncertain","Konflikt bei Klasse, Import oder Kategorie"
        elif warnings or r["technical"]:
            level,label = "Niedrig",(r["keyword"] if dev else "") or "uncertain"
        if r["technical"]:
            warnings.append("Datum, Absender, Text oder MIME unzureichend")
        if not legacy and why=="Keine passende Einzelprüfung":
            why = "Ohne Klassenregel"
        if r["reserved"]:
            label,category,why,level = "uncertain","","Unabhängige Sichtung","Niedrig"
            conflict = False
            warnings.clear()
        elif category:
            why += " · "+("Referenzkategorie" if active and len(observations)==1 else
                         "Text/Betreff" if category!="Sonstiges" else "kein eindeutiger Typ")
        queue = (8 if r["state"]=="confirmed" else 9 if r["reserved"] else 7 if r["hold"]
                 else 4 if conflict else 6 if r["technical"] else 5 if warnings
                 else 1 if level=="Hoch" else 2 if level=="Mittel" else 3)
        if r["state"]=="confirmed":
            label,category = r["label"],r["category"]
        gid = fingerprint(key if not r["technical"] else r["sha"], r["dataset"],r["box"],r["folder"],
                          r["section"],queue,label,category,r["state"])
        if r["state"]=="confirmed" and control=="Nachprüfen" and dev:
            why = ("Stichprobenfehler · " if legacy else "")+"Bestätigung erneut prüfen · "+why
        r.update(active=active,gid=gid,proposal=label,suggested=category,reason=" · ".join(warnings+[why]) if legacy else why,
                 confidence=level,refs=n,queue=queue,contradiction=bool(conflict))
    progress("Gruppen bilden")
    assess(rows,s.get("companies",[]),s.get("sampling",DEFAULT),legacy)
    if not legacy:
        finalize(rows)
    return rows,rules


def grouped(rows):
    groups = defaultdict(list)
    for r in rows:
        if "gid" in r:
            groups[r["gid"]].append(r)
    return groups


def metrics(rows):
    groups = grouped(rows)
    pending = [r for g in groups.values() for r in g if r["queue"]!=8]
    dev = [r for r in pending if r["dataset"]=="development"]
    joint = [g for g in groups.values() if g[0]["joint"]]
    reps = sum(len(g[0]["sample_ids"]) for g in joint)
    singles = sum(not r["joint"] for r in dev)
    done = Counter(r["origin"] for r in rows if r.get("queue")==8 and r["dataset"]=="development")
    return {"analysiert":sum(len(g) for g in groups.values() if not g[0]["reserved"]),
            "Klassenvorschläge":sum(r["proposal"]!="uncertain" for r in pending),
            "Kategorievorschläge":sum(bool(r["suggested"]) for r in pending),
            "Gruppen":sum(len(g)>1 for g in groups.values()),
            "plausible Gruppen":sum(g[0]["queue"]==0 for g in groups.values()),
            "offene Konflikte":sum(r["contradiction"] for r in pending),
            "offen (Entwicklung)":len(dev),"Prüfgruppen":len(joint),"repräsentativ":reps,
            "Auffälligkeiten":sum(r["area"]==ALERT for r in dev),
            "Einzelprüfungen":singles+reps,"geplant gespart":len(dev)-singles-reps,
            "einzeln bestätigt":done["Manuell"]+done["Einzelprüfung"]+done["Repräsentativ geprüft"],
            "nur gesammelt":done["Gruppenprüfung · übernommen"],
            "repräsentativ bestätigt":done["Repräsentativ geprüft"],
            "frühere Sammelbestätigungen":done["Sammelbestätigung"]}


def sample(rows,mode,size,seed):
    require(mode in SAMPLE and 1<=size<=10000)
    rng = random.Random(seed or None)
    buckets = defaultdict(list)
    for r in sorted(rows,key=lambda x:x["sha"]):
        if "gid" not in r or r["reserved"] or (mode=="Ausreißer" and not (r["warnings"] or r["contradiction"])):
            continue
        field = {SAMPLE[1]:"gid",SAMPLE[2]:"suggested",SAMPLE[3]:"box"}.get(mode)
        buckets[r[field] if field else ""].append(r)
    return [r for g in buckets.values() for r in rng.sample(g,min(size,len(g)))]


def confirm(s,rows,changes):
    allowed = {r["sha"]:r for r in rows if r.get("queue")==0}
    require(changes and changes.keys()<=allowed.keys(),"Nur plausible Entwicklungsgruppen")
    selected = {allowed[x]["gid"] for x in changes}
    require(all(x in changes for x,r in allowed.items() if r["gid"] in selected),
            "Nur vollständige Gruppen bestätigen")
    for sha,p in changes.items():
        r = allowed[sha]
        require(p==dict(label=r["proposal"],category=r["suggested"],state="confirmed"),
                "Vorschlag geändert. Bitte einzeln prüfen.")
    s._apply(changes,"Sammelbestätigung",False,bulk=True,expected=rows)


def control(s,ids,action):
    require(action in ("Aktiv","Inaktiv","Gelöscht","Nachprüfen","Zurücksetzen"))
    controls = s.get("controls",{})
    if action=="Aktiv" and not ids:
        controls = {k:v for k,v in controls.items() if v!="Gelöscht"}
    if action=="Zurücksetzen":
        controls = dict.fromkeys(set(controls)|set(s.rules),"Gelöscht")
    else:
        controls.update(dict.fromkeys(ids,action))
    with s.db:
        s.db.execute("INSERT OR REPLACE INTO settings VALUES('controls',?)",(json.dumps(controls),))
        s.audit("*","Vorschlagsregeln · "+action,{},dict(ids=list(ids)))
    s.invalidate()


def partition(s,ids,action):
    column,value = {"Teilen":("section",uuid.uuid4().hex),"Zurückstellen":("hold",1),
                    "Fortsetzen":("hold",0)}[action]
    with s.db:
        for sha in ids:
            s.db.execute(f"UPDATE preparation SET {column}=? WHERE sha=? AND reserved=0",(value,sha))
            s.audit(sha,action,{}, {column:value})
    s.invalidate()
