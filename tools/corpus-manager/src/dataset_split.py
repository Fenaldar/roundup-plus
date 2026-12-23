"""Keep connected conversations and campaign families together, even across imports."""
from collections import Counter, defaultdict
from datetime import date
from inputs import require

MODES = ("Gruppenerhaltend","Ausgewogen","Stichtag","Nur Entwicklung","Nur Validierung")


def components(rows):
    parent = {}
    seen = {}

    def root(x):
        while parent[x]!=x:
            parent[x] = parent[parent[x]]
            x = parent[x]
        return x

    for r in rows:
        sha = r["sha"]
        parent[sha] = sha
        for field in ("thread","campaign","similar","family"):
            value = r.get(field)
            if value:
                first = seen.setdefault((field,value),sha)
                parent[root(sha)] = root(first)
    groups = defaultdict(list)
    for r in rows:
        groups[root(r["sha"])].append(r)
    return list(groups.values())


def plan(rows, mode, ratio=50, cutoff=""):
    require(mode in MODES and 0<=ratio<=100, "Entwicklungsanteil 0 bis 100")
    if mode=="Stichtag":
        date.fromisoformat(cutoff)
    counts, dev = Counter(), Counter()
    changes, skipped = {}, []
    groups = components(sorted(rows,key=lambda r:r["sha"]))

    def strata(r):
        yield "gesamt"
        if mode=="Ausgewogen":
            yield ("Postfach",r["box"])
            yield ("Kategorie",r["category"] or r.get("neutral",""))

    def count(r,dataset):
        for k in strata(r):
            counts[k] += 1
            dev[k] += dataset=="development"

    for r in rows:
        if r["dataset"]!="inbox" and r["state"]!="excluded":
            count(r,r["dataset"])
    for group in sorted(groups,key=len,reverse=True):
        pending = [r for r in group if r["dataset"]=="inbox" and r["state"]!="excluded"]
        if not pending:
            continue
        fixed = {r["dataset"] for r in group}-{"inbox"}
        if any(r["used"] or (r["dataset"]=="inbox" and r["state"]=="confirmed") for r in group):
            fixed.add("development")
        if any(r["reserved"] for r in group):
            fixed.add("validation")
        if mode=="Nur Entwicklung":
            fixed.add("development")
        if mode=="Nur Validierung":
            fixed.add("validation")
        if mode=="Stichtag":
            for r in pending:
                try:
                    date.fromisoformat(r["date"][:10])
                except ValueError:
                    fixed.update(("development","validation"))
                else:
                    fixed.add("development" if r["date"][:10]<cutoff else "validation")
        if len(fixed)>1:
            skipped.extend(r["sha"] for r in pending)
            continue
        local = Counter(k for r in pending for k in strata(r))
        score = sum(n*((counts[k]+n)*ratio/100-dev[k]-n/2) for k,n in local.items())
        target = next(iter(fixed), "development" if score>=0 else "validation")
        for r in pending:
            changes[r["sha"]] = dict(dataset=target)
            count(r,target)
    return changes,skipped
