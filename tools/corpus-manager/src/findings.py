"""Local findings. Only catalog entries may appear in aggregate exports."""
import re
import unicodedata
from collections import defaultdict, Counter
from functools import lru_cache
from email.utils import parseaddr
from urllib.parse import urlsplit, unquote
from difflib import SequenceMatcher

from domains import registered
from patterns import TERMS, variable, fingerprint

SEC, ERROR, GROUP, CAT, INFO, REF = TYPES = (
    "Sicherheit", "Analysefehler", "Gruppenabweichung", "Kategorie", "Technik / Information", "Referenz")
CATALOG = {}


def define(kind, **labels):
    CATALOG.update({code:(kind, label) for code,label in labels.items()})


define(SEC, LINK_INVALID="Ungewöhnlicher Link", LINK_MASK="Sichtbares Ziel weicht ab",
       LINK_SIMILAR="Täuschend ähnliche Linkdomain", LINK_NEW="Neue externe Linkdomain",
       LINK_REDIRECT="Eingebettetes externes Ziel", RETURN_SIMILAR="Täuschend ähnliche Rücklaufdomain",
       RETURN_UNKNOWN="Unbekannte externe Rücklaufdomain", REPLY="Abweichende Antwortadresse",
       SENDER="Bekannter Name mit anderer Domain", FILE_ACTIVE="Aktiver Inhalt oder Archiv",
       FILE_TYPE="Widersprüchlicher Dateityp", BANK="Bankverbindung einzeln prüfen",
       PAYEE="Geänderter Zahlungsempfänger", PAYMENT="Neue oder geänderte Zahlungsanweisung",
       PRESSURE="Ungewöhnlicher Druck oder Sperrdrohung", ACCESS="Zugangsdaten oder Sperre",
       CLASS="Risikohinweis widerspricht Referenz", HEADER_DUP="Mehrfache Kopfzeilen")
define(ERROR, PARSE="Datum, Absender, Text oder MIME unzureichend", LIMIT="Unvollständige Auswertung",
       FORMAT="Ungewöhnlicher Aufbau oder Zeichensatz", HEADER="Fehlerhafte Kopfzeile",
       DOMAIN="Domain unzureichend", MIME_ERROR="Mehrdeutige MIME-Struktur", OVERLAP="Überschneidung mit Validierung")
define(GROUP, FILE_UNKNOWN="Unbekannter Anhang", RETURN_SERVICE="Externer Versanddienst, separat prüfen",
       LINK_EXTERNAL="Externer Link ohne Referenz", LINK_SERVICE="Externer Tracking- oder Versandhost",
       LINK_SUB="Neue Link-Subdomain", DOCUMENT="Andere Dokumentkombination",
       TEMPLATE="Weitere Textvorlage", SUBJECT="Seltenes Betreffmuster", ACCOUNT_ID="Kunden- oder Vertragsnummer prüfen",
       PORTAL="Kundenportal im Kontext prüfen", CONFLICT="Widersprüchliche Entscheidungen",
       AGAIN="Erneute Prüfung", SAMPLE="Stichprobenfehler", HOLD="Zurückgestellt")
define(CAT, CATEGORY="Kategorie unklar", CATEGORY_DIFF="Vorhandene Kategorie weicht ab")
define(REF, NO_REF="Keine aktive exakte Einzelreferenz")
define(INFO, RETURN_LOCAL="Anderer lokaler Rücklauf", RETURN_SUB="Rücklauf innerhalb der registrierbaren Domain",
       INLINE="Eingebettetes Bild", LOGO="Logo", SPACER="Abstandshalter", PDF_GENERIC="PDF-Kandidat mit generischem Typ",
       MIME="Andere MIME-Struktur", URL_PATH="Variabler Linkpfad", URL_TRACK="Trackingparameter",
       URL_TOKEN="URL-Token", URL_ID="Nummer im Link", NOTICE="Geschäftlicher Zusatz",
       AMOUNT="Betrag oder gewöhnlicher Zahlungshinweis", DEBIT="Lastschrift")
SEPARATE = {"LINK_SUB","TEMPLATE","DOCUMENT","PORTAL","LINK_SERVICE"}
BY_LABEL = {label:k for k,(_,label) in CATALOG.items()}
BY_LABEL.update({"Anzeigename mit abweichender Domain":"SENDER", "Reply-To weicht ab":"REPLY"})
SERVICES = {"amazonses.com","sendgrid.net","mailgun.org","mandrillapp.com","postmarkapp.com",
            "brevo.com","sparkpostmail.com","list-manage.com","mailchi.mp"}


def blocks(code):
    return CATALOG[code][0] not in (INFO,REF) and code not in SEPARATE


def host(value):
    try:
        value = value.rstrip(".").encode("idna").decode().lower()
        return value if registered(value) else ""
    except UnicodeError:
        return ""


@lru_cache(maxsize=8192)
def deceptive(a,b):
    if not a or not b or registered(a)==registered(b):
        return False
    def key(d):
        label = registered(d).split(".")[0]
        try:
            label = label.encode().decode("idna")
        except UnicodeError:
            pass
        return label.translate(str.maketrans("01аеорсхуі","olaeopcxyi")).replace("-","")
    x,y = key(a),key(b)
    return ("."+registered(a)+"." in "."+b+"." or x==y or
            min(len(x),len(y))>=5 and SequenceMatcher(None,x,y).ratio()>=.82)


def links_and_return(header, links, domain, codes):
    sender = parseaddr(header("From"))[1].casefold()
    path = header("Return-Path")
    target = parseaddr(path)[1].casefold()
    bounce = host(target.rpartition("@")[2])
    if path and target!=sender:
        if not bounce or "@" not in target:
            codes.add("RETURN_UNKNOWN")
        elif bounce==domain:
            codes.add("RETURN_LOCAL")
        elif registered(bounce)==registered(domain):
            codes.add("RETURN_SUB")
        elif deceptive(domain,bounce):
            codes.add("RETURN_SIMILAR")
        else:
            codes.add("RETURN_SERVICE" if registered(bounce) in SERVICES else "RETURN_UNKNOWN")
    hosts = set()
    routes = set()
    for url in links[:100]:
        try:
            u = urlsplit(url)
            if u.scheme in ("mailto","tel") or url.startswith("#"):
                continue
            h = host(u.hostname or "")
            if not h or u.scheme not in ("http","https") or u.username is not None or "\\" in url:
                raise ValueError()
            if u.port not in (None,443 if u.scheme=="https" else 80):
                codes.add("LINK_INVALID")
            hosts.add(h)
            if deceptive(domain,h):
                codes.add("LINK_SIMILAR")
            if re.search(r"\d+",u.path):
                codes.add("URL_ID")
            if re.search(r"(?i)(?:^|&)(?:utm_\w+|tracking|gclid|fbclid)=",u.query):
                codes.add("URL_TRACK")
            if re.search(r"(?i)token=|[a-z0-9_-]{20,}",u.query+u.path):
                codes.add("URL_TOKEN")
            for embedded in re.findall(r'(?i)https?://([^/?&#\s]+)',unquote(unquote(u.query+"#"+u.fragment))):
                if host(embedded)!=h:
                    codes.add("LINK_REDIRECT")
            routes.add((u.scheme,h,u.port or 0,fingerprint(u.path)))
        except ValueError:
            codes.add("LINK_INVALID")
    return sorted(hosts),fingerprint(sorted(routes)),bounce,fingerprint(sorted({r[:3] for r in routes}))


MAGIC = {"pdf":b"%PDF-", "png":b"\x89PNG\r\n\x1a\n", "jpg":b"\xff\xd8\xff", "gif":b"GIF8"}
MEDIA = {"pdf":"application/pdf","png":"image/png","jpg":"image/jpeg","gif":"image/gif","xml":"application/xml"}


def attachments(msg,cids,codes):
    documents = []
    for part in msg.walk():
        kind = part.get_content_type()
        name = (part.get_filename() or "").casefold()
        if (part.defects or any(len(part.get_all(k,[]))>1 or any(getattr(h,"defects",()) for h in part.get_all(k,[]))
                for k in ("Content-Type","Content-Disposition","Content-Transfer-Encoding","Content-ID"))
                or str(part.get("Content-Transfer-Encoding","")).lower() not in ("","7bit","8bit","binary","quoted-printable","base64")):
            codes.add("MIME_ERROR")
        if part.is_multipart():
            if name or part.is_attachment() or not kind.startswith("multipart/"):
                codes.add("MIME_ERROR")
            continue
        if not name and not part.is_attachment() and kind in ("text/plain","text/html"):
            continue
        data = (part.get_payload(decode=True) or b"")[:512]
        if part.defects:
            codes.add("MIME_ERROR")
        ext = name.rpartition(".")[2] if "." in name else ""
        ext = "jpg" if ext=="jpeg" else ext
        magic = next((k for k,s in MAGIC.items() if data.startswith(s)),"")
        if (re.search(r"\.(exe|com|msi|dll|js|jar|cmd|bat|scr|zip|7z|rar|gz|html?|svg|docm|xlsm|lnk|iso|vbs|ps1)\b",name)
                or re.search("zip|archive|rar|executable|msdownload|javascript|macroenabled|html|svg",kind)
                or data.startswith((b"MZ",b"PK",b"\x7fELF",b"#!",b"Rar!",b"7z\xbc\xaf",b"\x1f\x8b",b"\xd0\xcf"))
                or re.match(rb"(?i)\s*<(?:html|script|svg|!doctype html)",data)):
            codes.add("FILE_ACTIVE")
            continue
        generic = kind=="application/octet-stream"
        typ = ext or magic or next((k for k,v in MEDIA.items() if v==kind),"")
        if (magic and magic!=typ or not generic and typ in MEDIA and kind!=MEDIA[typ]
                and (typ,kind)!=("xml","text/xml") or ext and typ not in MEDIA and kind in MEDIA.values()):
            codes.add("FILE_TYPE")
        elif generic and magic=="pdf":
            codes.add("PDF_GENERIC")
        elif typ not in MEDIA or generic and not magic:
            codes.add("FILE_UNKNOWN")
        cid = str(part.get("Content-ID","")).strip("<>")
        if typ in ("jpg","png","gif") and not part.is_attachment() and (cid in cids or cid and part.get_content_disposition()=="inline"):
            codes.add("SPACER" if re.search("spacer|pixel|blank",name) else "LOGO" if "logo" in name else "INLINE")
        else:
            documents.append((typ,variable(re.sub(r"[a-f0-9-]{32,36}","uuid",name))))
    return fingerprint(sorted(documents))


NOTICE = re.compile(r"(?i)datenschutz|privacy notice|öffnungszeiten|geschäftszeiten|business hours|zugferd|xrechnung|\bubl\b|\bcii\b|e-rechnung|e-invoic")
URL = re.compile(r'https?://[^\s<>"]+',re.I)


def content_signals(text,codes):
    # Evaluate original clauses before dropping footers, identifiers or boilerplate.
    text = unicodedata.normalize("NFKC",text).casefold().replace("\u200b","")
    if re.search(r"\b(?:[a-z]{2}\d{2}(?:[ ]?[a-z0-9]){11,30})\b",text):
        codes.add("BANK")
    if re.search(r"lastschrift|direct debit",text):
        codes.add("DEBIT")
    if re.search(r"betrag|zahlbar|zahlungsziel|payment due|\b(?:eur|usd)\b|€",text):
        codes.add("AMOUNT")
    if re.search(r"kundenportal|customer portal",text):
        codes.add("PORTAL")
    if re.search(r"\b(?:passwort|password|tan|pin|login|kennwort|entsperren|zugangsdaten|credentials?|logindaten|anmeldedaten|one.time code)\b",text):
        codes.add("ACCESS")
    if re.search(r"sperrung|sperren|gesperrt|suspend|legal action|inkasso|letzte warnung|last warning",text):
        codes.add("PRESSURE")
    change = r"\b(?:neu(?:e[nmrs]?|artig\w*)?|geändert\w*|ander\w*|wechsel\w*|ändern\w*|änderung\w*|aktualis\w*|anpassen|ersetzt|umgestellt|ab sofort|künftig|new|different|chang\w*|updat\w*|replac\w*|revised|now use|switch\w*)\b"
    # Do not let punctuation or hard line breaks hide a payment instruction.
    if re.search(r"(?:überweis\w*|zahlen sie|pay|transfer|remit|wire)\b.{0,80}(?:folgend\w* (?:konto|bank)|following account|stattdessen|instead|bitcoin|krypto|crypto)", " ".join(text.split())):
        codes.add("PAYMENT")
    for line in re.split(r"[.!?;]", " ".join(text.split())):
        line = re.sub(r"\b(?:keine? änderung (?:der|unserer) bankverbindung|bankverbindung (?:hat sich nicht geändert|bleibt unverändert)|bank details have not changed)\b","",line)
        def near(a,b):
            return re.search(a+r".{0,55}"+b+"|"+b+r".{0,55}"+a,line)
        if near(change,r"(?:bank\w*|konto\w*|account|iban|swift|routing number)"):
            codes.add("BANK")
        if near(change,r"(?:(?:zahlungs)?empfänger\w*|begünstigt\w*|payee|beneficiary|recipient)"):
            codes.add("PAYEE")
        if near(change,r"(?:zahl\w*|überweis\w*|payment\w*|pay\b|transfer\w*|remit\w*|billing details)") or re.search(
                r"(?:überweisen|zahlen|transfer|send (?:money|funds)|wire|remit|pay)\b.{0,48}\b(?:an|auf|to|via|instead|statt)\b",line):
            codes.add("PAYMENT")
        if near(r"(?:zahl\w*|überweis\w*|pay\w*|transfer\w*|wire)",r"(?:sofort|dringend|heute noch|innerhalb von \d+ stunden|urgent\w*|immediate\w*|today|within \d+ hours)"):
            codes.add("PRESSURE")
        if near(change,r"(?:kunden|vertrags|customer |contract )(?:nummer|number|id)"):
            codes.add("ACCOUNT_ID")
    return {k:fingerprint(sorted(set(re.findall(p,text)))) for k,p in {
        "PAYEE":r"(?:zahlungsempfänger|kontoinhaber|payee|beneficiary|recipient)\s*[:=]\s*([^\n;]{1,100})",
        "PAYMENT":r"(?:zahlungsanweisung|payment instructions?|bankverbindung|bank details|account number|routing number)\s*[:=]\s*([^\n;]{1,120})",
        "ACCOUNT_ID":r"(?:kundennummer|vertragsnummer|customer number|contract number)\s*[:#]?\s*([\w-]*\d[\w-]*)"
    }.items() if re.search(p,text)}



def extract(msg,header,body,links,files,domain,legacy,cids,extra):
    codes = set(extra)
    for label in legacy["risk"]:
        if label in BY_LABEL:
            codes.add(BY_LABEL[label])
    if len(msg.get_all("Return-Path",[]))>1:
        codes.add("HEADER_DUP")
    hosts,route,bounce,transport = links_and_return(header,links,domain,codes)
    docs = attachments(msg,cids,codes)
    subject = header("Subject").casefold()
    fields = content_signals(subject+".\n"+body,codes)
    names = " ".join(f.split(" · ")[0].casefold().replace("_"," ") for f in files)
    scores = {}
    for cat,term in TERMS.items():
        first = term.search(subject)
        score = 5*bool(first)+3*bool(first and first.start()<3)+2*bool(term.search(names))
        score += min(3,len(term.findall(body[:8192].casefold())))
        if score:
            scores[cat] = score
    if legacy["category"]!="Sonstiges" and legacy["category"] not in scores:
        scores[legacy["category"]] = 3
    best = [k for k,v in scores.items() if v==max(scores.values())]
    category = best[0] if len(best)==1 else "Sonstiges"
    if category=="Sonstiges":
        codes.add("CATEGORY")
    # Keep wire identifiers and exact rule key in the g projection.
    topic = re.sub(r"\b(?:[\w-]+\.)+[a-z]{2,}\b","@domain",subject)
    topic = re.sub(r"@domain(?:[\s,;/]+@domain)+","@domain",topic)
    text = URL.sub(" ",body.casefold())
    if NOTICE.search(text):
        codes.add("NOTICE")
    text = re.split(r"(?im)^\s*(?:mit freundlichen grüßen|viele grüße|best regards|--\s*$)",text)[0]
    text = "\n".join(line for line in text.splitlines() if not NOTICE.search(line))
    words = sorted(set(re.findall(r"[^\W\d_]{3,}",variable(text))))[:128]
    legacy.pop("schema",None)
    return dict(schema="h", legacy=legacy, codes=sorted(codes), fields=fields, destinations=hosts,
                alternative=any(p.get_content_type()=="multipart/alternative" for p in msg.walk()),
                transport=transport, route=route, bounce=bounce, docs=docs, category=category, words=words,
                review_topic=variable(topic), scores=scores)


def contextualize(rows,controls):
    """Compare unnormalized values only with independent reference decisions."""
    references = defaultdict(lambda:defaultdict(set))
    counts = defaultdict(Counter)
    identities = defaultdict(set)
    for r in rows:
        if r["dataset"]!="development" or r["reserved"] or r["state"]=="excluded":
            continue
        key = r["address"],r["review_topic"],r["neutral"],r["section"]
        r["context"] = key
        if r["technical"] or any(map(blocks,r["codes"])):
            continue
        counts[key].update((k,v) for k,v in r["fields"].items())
        if (r["state"]=="confirmed" and r["origin"] in ("Manuell","Einzelprüfung") and
                r["label"]=="legitimate" and not r["conflict"] and controls.get(r["rule"],"Aktiv")=="Aktiv"):
            ref = references[r["address"]]
            ref["seen"].add(True)
            ref["hosts"].update(r["destinations"])
            if r["name"]:
                identities[r["name"].casefold()].add(r["domain"])
            for k,v in r["fields"].items():
                ref[k].add(v)
    stable = {key:{k for (k,_),n in c.items() if n>=2} for key,c in counts.items()}
    for r in rows:
        if "context" not in r:
            continue
        codes = r["codes"]
        key = r["context"]
        ref = references.get(r["address"],{})
        known = ref.get("hosts",set())
        names = identities.get(r["name"].casefold())
        if names and r["domain"] not in names:
            codes.add("SENDER")
        for h in r["destinations"]:
            if h in known:
                continue
            if len(known)>256:
                codes.add("LIMIT")
            elif any(deceptive(d,h) for d in known):
                codes.add("LINK_SIMILAR")
            elif registered(h)==registered(r["domain"]) or any(registered(d)==registered(h) for d in known):
                if ref and h!=r["domain"]:
                    codes.add("LINK_SUB")
            elif ref:
                codes.add("LINK_NEW")
            elif registered(h) in SERVICES:
                codes.add("LINK_SERVICE")
            else:
                codes.add("LINK_EXTERNAL")
        for k,v in r["fields"].items():
            baseline = ref.get(k,set())
            # Unrelated orders often carry distinct customer IDs. Require a
            # repeated baseline for implicit changes, never for explicit ones.
            common = counts[key]
            if ((k!="ACCOUNT_ID" and ref and v not in baseline)
                    or (common[k,v]==1 and k in stable.get(key,()))):
                codes.add(k)
        r["warnings"] = sorted(filter(blocks,codes))


def finalize(rows):
    for r in rows:
        if "gid" not in r or r["reserved"]:
            continue
        codes = r["codes"]
        codes.update(BY_LABEL.get(w,w) for w in r["warnings"])
        if r["contradiction"]:
            codes.add("CONFLICT")
        if r["hold"]:
            codes.add("HOLD")
        if not r["refs"] or not r["active"]:
            codes.add("NO_REF")
        r["codes"] = sorted(codes,key=lambda c:(TYPES.index(CATALOG[c][0]),c))
        r["warnings"] = [c for c in r["codes"] if blocks(c)]
        if r["warnings"] and r["queue"]!=8 and r["dataset"]=="development":
            from review import ALERT
            r.update(area=ALERT,joint=False,gid=r["sha"],sample_ids=())
            if any(CATALOG[c][0]==SEC for c in codes):
                r.update(status="Sicherheit · einzeln prüfen",queue=5,confidence="Niedrig",proposal="uncertain")
            elif "CATEGORY" in codes:
                r.update(status="Kategorie prüfen")
        labels = [f"{c} · {CATALOG[c][1]}" for c in r["codes"]]
        r["reason"] = " | ".join(labels+[r["reason"]])

