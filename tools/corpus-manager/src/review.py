"""Group review is a development-only decision over one immutable analysis revision."""
from collections import Counter, defaultdict

from domains import company, registered
from inputs import require
from patterns import fingerprint

DEFAULT = (1,1,2,3,4,5)
LIMITS = (1,2,5,15,50,100)
READY, JOINT, ALERT, SINGLE, DONE = (
    "Bereit zur Bestätigung","Gruppen gemeinsam prüfen","Auffälligkeiten prüfen",
    "Einzelne Nachrichten prüfen","Bereits abgeschlossen")


def select(group, counts=DEFAULT, seed="246g"):
    require(len(counts)==6 and all(type(x)==int and a<=x<=n for x,a,n in zip(counts,DEFAULT,LIMITS)))
    n = len(group)
    size = next((x for x,b in zip(counts,LIMITS) if n<=b),counts[-1]+(n-1)//100)
    ordered = sorted(group,key=lambda r:(r["date"],r["sha"]))
    def key(r):
        return r["address"],r["topic"],r["structure"],r["hosts"],r["date"][:7]
    freq = Counter(key(r) for r in group)
    chosen = {}
    def add(r):
        if len(chosen)<size:
            chosen[r["sha"]] = r
    add(ordered[0])
    add(ordered[-1])
    add(max(ordered,key=lambda r:freq[key(r)]))
    # One deterministic permutation. Prefer unseen variants before filling randomly.
    pool = sorted(group,key=lambda r:fingerprint(seed,r["sha"]))
    for i in range(5):
        seen = {key(r)[i] for r in chosen.values()}
        for r in pool:
            v = key(r)[i]
            if v not in seen:
                add(r)
                seen.add(v)
    for r in pool:
        add(r)
    return tuple(chosen)


def split_templates(buckets):
    # Compare only to immutable anchors, never to the last member. Bound
    # comparisons for untrusted high-cardinality buckets.
    for (family,signature),group in buckets.items():
        anchors = []
        clusters = defaultdict(list)
        for r in group:
            words = set(r["words"])
            for index,anchor in enumerate(anchors):
                if len(words & anchor)>=.72*len(words | anchor):
                    break
            else:
                index = len(anchors)
                if index<64:
                    anchors.append(words)
                else:
                    index = r["sha"]
            clusters[index].append(r)
        for index,members in clusters.items():
            if len(clusters)>1:
                for r in members:
                    r["codes"].add("TEMPLATE")
            yield family,signature,index,members


def assess(rows, companies, counts, legacy=False):
    buckets = defaultdict(list)
    families = defaultdict(Counter)
    labels = defaultdict(set)
    contextual = defaultdict(set)
    variants = defaultdict(lambda:defaultdict(Counter))
    identities = defaultdict(Counter)
    subjects = defaultdict(Counter)
    for r in rows:
        if r.get("gid") and r["dataset"]=="development" and not r["reserved"]:
            identities[r["name"].casefold(),r["review_topic"]][r["domain"]] += 1
            subjects[r["address"],r["neutral"],r["section"]][r["review_topic"]] += 1
    rare_names = {(k,v) for k,c in identities.items() if max(c.values())>=3 for v,n in c.items() if n==1}
    rare_topics = {(k,v) for k,c in subjects.items() if max(c.values())>=3 for v,n in c.items() if n==1}
    for r in rows:
        if "gid" not in r:
            continue
        r.update(area=DONE if r["queue"]==8 else SINGLE, status="Einzelprüfung erforderlich",
                 sample_ids=(), similarity="–", joint=False)
        if r["queue"]==8:
            r["status"] = "Bestätigt"
        if r["dataset"]!="development" or r["reserved"]:
            continue
        if ((r["name"].casefold(),r["review_topic"]),r["domain"]) in rare_names:
            r["warnings"].append("Anzeigename mit abweichender Domain")
        if ((r["address"],r["neutral"],r["section"]),r["review_topic"]) in rare_topics:
            r["warnings"].append("Seltenes Betreffmuster")
        if not registered(r["domain"]):
            r["warnings"].append("Domain unzureichend")
        owner = r["domain"] if company(r["domain"],companies) else r["address"]
        family = (owner,r["box"],r["folder"],r["section"],r["review_topic"],r["neutral"])
        signature = (r["layout"],r["hosts"])
        if not legacy:
            signature = (r["docs"],r["alternative"],r["transport"],r["bounce"],"PORTAL" in r["codes"],
                         r["fields"].get("PAYEE"),r["fields"].get("PAYMENT"))
            if not r["warnings"] and not r["technical"]:
                for k in ("layout","route","docs"):
                    variants[family][k][r[k]] += 1
        if not r["warnings"] and not r["technical"]:
            families[family][signature] += 1
        if r["queue"]==8 and r["origin"] in ("Manuell","Einzelprüfung") and not r["conflict"]:
            if not r["warnings"] and r["active"] and not r["technical"]:
                contextual[r["address"],family,signature].add(r["date"][:10])
            labels[family].add((r["label"],r["category"] or r["neutral"]))
        if r["queue"]!=8:
            buckets[family,signature].append(r)

    dominant = {}
    for family,counts_by_signature in families.items():
        first,frequency = counts_by_signature.most_common(1)[0]
        dominant[family] = first if frequency*2>sum(counts_by_signature.values()) else None
    modes = {(f,k):c.most_common(1)[0][0] for f,items in variants.items() for k,c in items.items()}
    partitions = (((f,s,0,g) for (f,s),g in buckets.items()) if legacy else split_templates(buckets))
    for family,signature,index,group in partitions:
        clean = []
        for r in group:
            warnings = r["warnings"]
            support = len(contextual[r["address"],family,signature]) if r["active"] else 0
            r["support"] = support
            if support and not r["refs"]:
                r["reason"] += f" · {support} ähnliche Referenztage als Orientierung, keine Klassenregel"
            if not legacy:
                for field,code in (("layout","MIME"),("route","URL_PATH"),("docs","DOCUMENT")):
                    values = variants[family][field]
                    if len(values)>1 and r[field]!=modes[family,field]:
                        r["codes"].add(code)
            if legacy and dominant.get(family,signature)!=signature:
                warnings.append("Andere Linkziele oder MIME-Struktur")
            if len(labels[family])>1:
                r.update(contradiction=True,queue=4)
            if r["hold"]:
                r.update(status="Zurückgestellt",queue=7)
            elif r["contradiction"]:
                r.update(area=ALERT,status="Widersprüchlich")
            elif warnings or r["technical"]:
                r.update(area=ALERT,status="Auffällige Abweichungen",queue=6 if r["technical"] else 5)
            elif r["neutral"]!="Sonstiges" and len(r["words"])>=4 and r["review_topic"]:
                clean.append(r)
                continue
            else:
                r.update(status="Referenzprüfung erforderlich",queue=3)
            r.update(gid=r["sha"],reason=" · ".join(dict.fromkeys(warnings+[r["reason"]])) if legacy else r["reason"])
        if not clean:
            continue
        # A fixed common vocabulary bound, no transitive merging or pairwise scan.
        freq = Counter(w for r in clean for w in r["words"])
        core = {w for w,n in freq.items() if n*2>=len(clean)}
        matches = []
        for r in clean:
            tokens = set(r["words"])
            if not legacy or len(tokens & core) >= .72*len(tokens | core):
                matches.append(r)
            else:
                r["warnings"].append("Abweichende Textvorlage")
                r.update(gid=r["sha"],status="Auffällige Abweichungen",queue=5,area=ALERT,
                         reason="Abweichende Textvorlage · "+r["reason"])
        if not matches:
            continue
        decisions = {(r["proposal"],r["suggested"]) for r in matches if r["proposal"]!="uncertain"}
        if len(decisions)>1 or len({r["label"] for r in matches if r["label"]!="unclassified"})>1:
            for r in matches:
                r.update(contradiction=True,status="Widersprüchlich",queue=4,area=ALERT,gid=r["sha"])
            continue
        if len(matches)==1:
            r = matches[0]
            r.update(gid=r["sha"],queue=2 if r["confidence"]=="Mittel" else 1 if r["confidence"]=="Hoch" else 3)
            continue
        strict = all(r["queue"]==1 for r in matches) and len({r["rule"] for r in matches})==1
        gid = fingerprint("review",family,signature) if legacy else fingerprint("review-h",family,signature,index)
        ids = select(matches,counts)
        # Every employee in a mixed group must be seen at least once.
        selected = set(ids)
        senders = {r["address"] for r in matches if r["sha"] in selected}
        extra = {}
        for r in matches:
            if r["address"] not in senders:
                extra.setdefault(r["address"],r["sha"])
        ids += tuple(extra.values())
        medium = all(r["confidence"]=="Mittel" for r in matches)
        multi = len({r["address"] for r in matches})>1
        for r in matches:
            r.update(gid=gid,joint=True,sample_ids=ids,area=READY if strict else JOINT,
                     similarity="Hoch · "+("Unternehmen" if multi else "Adresse"),
                     status="Gruppenprüfung erforderlich",
                     queue=0 if strict else 2 if medium else 3)


def commit_reviews(store, rows, reviews):
    from preparation import grouped
    groups = grouped(rows)
    changes, seen = {}, set()
    require(reviews and rows is store.analysis)
    for gid,votes in reviews.items():
        group = groups[gid]
        require(group and all(r["joint"] and r["dataset"]=="development" and not r["reserved"]
                              and not r["warnings"] and not r["contradiction"] for r in group))
        require(set(votes)==set(group[0]["sample_ids"]), "Stichprobe unvollständig")
        require(len(set(votes.values()))==1, "Widerspruch – Gruppe aufteilen")
        label,cat = next(iter(votes.values()))
        require(label in ("legitimate","spam","phishing") and cat.strip())
        require(all(r["proposal"] in ("uncertain",label) for r in group),
                "Klassenkonflikt – einzeln nachprüfen")
        seen.update(votes)
        for r in group:
            changes[r["sha"]] = dict(label=label,category=cat,state="confirmed")
    store._apply(changes,"Gruppenprüfung",False,bulk=True,expected=rows,representatives=seen,
                 review_count=len(reviews))
