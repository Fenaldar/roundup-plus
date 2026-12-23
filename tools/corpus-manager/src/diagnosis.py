"""Read-only comparison of both projections of one cached analysis."""
import csv
import io
from collections import Counter

from findings import CATALOG, TYPES, BY_LABEL, SEC, INFO, ERROR, GROUP, CAT, blocks
from inputs import require
from preparation import evaluate, metrics

# g had a flat warning list. These are retrospective families, not g priorities.
OLD = {
    "Return-Path weicht ab": ("RETURN", SEC, "Rücklauf nach Domain und Dienst getrennt"),
    "Mehrdeutige Kategorie": ("CATEGORY", CAT, "Gewichtete Kategorie statt Gleichstand"),
    "Auffälliger Anhang": ("FILE_ACTIVE", SEC, "Dateisignatur und Typ separat geprüft"),
    "Unübliche Anhangsmetadaten": ("FILE_META", INFO, "CID, Typ und Signatur getrennt"),
    "Zahlung oder Konto prüfen": ("PAYMENT", SEC, "Kontext und Zahlungsfelder getrennt"),
    "Bekannte Adresse mit verändertem Muster": ("PATTERN", GROUP, "Vorlagen und Zielhosts getrennt"),
    "Andere Linkziele oder MIME-Struktur": ("STRUCTURE", INFO, "MIME, Dokumente und Linkhosts getrennt"),
    "Abweichende Textvorlage": ("TEMPLATE", GROUP, "Feste Vorlagenanker statt Gesamtkern"),
}
RELATED = {
    "RETURN":{"RETURN_SUB","RETURN_LOCAL","RETURN_SERVICE","RETURN_SIMILAR","RETURN_UNKNOWN"},
    "FILE_META":{"PDF_GENERIC","FILE_UNKNOWN","INLINE","LOGO","SPACER","FILE_ACTIVE","FILE_TYPE"},
    "PAYMENT":{"PAYMENT","BANK","PAYEE","PRESSURE","ACCOUNT_ID"},
    "PATTERN":{"TEMPLATE","SUBJECT","LINK_NEW","LINK_SUB","NO_REF","DOCUMENT","MIME"},
    "STRUCTURE":{"LINK_NEW","LINK_SUB","LINK_EXTERNAL","MIME","DOCUMENT","URL_PATH"},
}


def old_findings(row):
    result = {}
    for warning in row["warnings"]:
        if warning in OLD:
            code,kind,_ = OLD[warning]
        else:
            code = BY_LABEL[warning]
            kind = CATALOG[code][0]
        result[code] = kind
    if row["contradiction"]:
        result["CONFLICT"] = GROUP
    return result


def pending(rows):
    return {r["sha"]:r for r in rows if r.get("queue") not in (None,8)
            and r["dataset"]=="development" and not r["reserved"]}


def summary(rows,findings):
    m = metrics(rows)
    n = len(findings)
    result = {"Offen":n,"Auffällige Nachrichten":m["Auffälligkeiten"],
              "Mit mindestens einer Meldung":sum(map(bool,findings.values())),
              "Meldungen":sum(map(len,findings.values())),
              "Prüfgruppen":m["Prüfgruppen"],"Stichproben":m["repräsentativ"],
              "Einzeln geplant ohne Stichproben":m["Einzelprüfungen"]-m["repräsentativ"],
              "Durch Warnung oder Konflikt gesperrt":sum(bool(r["warnings"] or r["contradiction"]) for r in pending(rows).values()),
              "Sichtungen gesamt":m["Einzelprüfungen"],
              "Reduktion (%)":round(100*m["geplant gespart"]/n,2) if n else 0,
              "Eindeutige Kategorie":sum(r["neutral"] not in ("","Sonstiges") for r in pending(rows).values())}
    for kind in TYPES:
        result[kind+" · Nachrichten"] = sum(kind in f.values() for f in findings.values())
        result[kind+" · Meldungen"] = sum(list(f.values()).count(kind) for f in findings.values())
    return result


def compare(store,progress=lambda _:None):
    current = store.analysis
    require(current and store.version()==store.revision,"Bitte erneut analysieren")
    old,_ = evaluate(store,progress,legacy=True)
    before,after = pending(old),pending(current)
    require(before.keys()==after.keys() and current is store.analysis and store.version()==store.revision)
    g = {sha:old_findings(r) for sha,r in before.items()}
    h = {sha:{c:CATALOG[c][0] for c in r["codes"]} for sha,r in after.items()}
    left,right = summary(old,g),summary(current,h)
    changes,combos,counts,blocked,single,views = (Counter() for _ in range(6))
    # Count distinct messages independently of split/merged warning pairs.
    totals = Counter()
    explanations = {code:why for code,_,why in OLD.values()}
    for sha,r in after.items():
        codes = set(h[sha])
        counts.update(codes)
        if len(codes)>1:
            combos[" + ".join(sorted(codes))] += 1
        if before[sha]["neutral"]!=r["neutral"]:
            changes["Kategorie geändert"] += 1
        for c in codes:
            if not r["joint"] or sha in r["sample_ids"]:
                views[c] += 1
            if blocks(c):
                blocked[c] += 1
                if len(r["warnings"])==1:
                    single[c] += 1
        matched = set()
        events = set()
        for c in g[sha]:
            overlap = codes & RELATED.get(c,{c})
            matched.update(overlap)
            why = explanations.get(c,"Kontext oder Referenz neu bewertet")
            if not overlap:
                events.add("Entfallene Warnungen")
                changes[f"Entfallen · {c} · {why}"] += 1
            for new in overlap:
                if not blocks(new):
                    events.add("Geänderte Priorität")
                    changes[f"Herabgestuft · {c} → {new} · {why}"] += 1
                elif c!=new:
                    changes[f"Neu zugeordnet · {c} → {new}"] += 1
        for c in codes-matched:
            if blocks(c):
                events.add("Neue Warnungen")
            changes[("Neue Warnung" if blocks(c) else "Neuer Hinweis")+" · "+c] += 1
        totals.update(events)
    result = [("Vergleich",k,left[k],v) for k,v in right.items()]
    for event in ("Neue Warnungen","Entfallene Warnungen","Geänderte Priorität","Kategorie geändert"):
        result.append(("Nachrichten",event,"",changes[event] if event=="Kategorie geändert" else totals[event]))
    changes.pop("Kategorie geändert",None)
    for code,n in counts.most_common():
        kind,label = CATALOG[code]
        result.append(("Ursache",f"{code} · {kind} · {label}","",n))
        result.append(("Sichtungen mit Ursache",code,"",views[code]))
        if blocked[code]:
            result.extend([("Sperre",code,"",blocked[code]),("Einzige Sperre",code,"",single[code])])
    for name,counter in (("Änderung",changes),("Kombination",combos)):
        result.extend((name,key,"",n) for key,n in counter.most_common())
    return result


def render(result,fmt):
    rows = [("Offene Entwicklung","Kennzahl / Ursache","2.4.6g*","2.4.6h"),*result]
    if fmt=="csv":
        out = io.StringIO(newline="")
        csv.writer(out,delimiter=";").writerows(rows)
        return out.getvalue()
    lines = ["# Lokale Diagnose · offene Entwicklung","",
             "g* hatte keine Prioritäten. Die Typen sind rückblickende Näherungen. "
             "Sichtungen je Ursache überlappen sich. Keine Zeitmessung.",""]
    lines += [" | ".join(map(str,row)) for row in rows]
    lines.insert(5,"--- | --- | ---: | ---:")
    return "\n".join(lines)+"\n"

