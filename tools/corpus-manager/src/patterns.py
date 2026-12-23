"""Passive, bounded fingerprints. No DNS, HTML rendering or attachment access."""
import re
import json
from hashlib import sha256
from urllib.parse import urlsplit
from email.utils import parseaddr

WORDS = {
    "Rechnung": "rechnung|invoice|rechnungsnummer|zugferd|rechnungsbetrag",
    "Gutschrift": "gutschrift|credit note",
    "Mahnung": "mahnung|zahlungserinnerung",
    "Zahlungsaufforderung": "zahlungsaufforderung",
    "Zahlungsdienstleister": "zahlungsbeleg|zahlungsbestätigung|payment receipt",
    "Zahlungsbestätigung": "zahlung erhalten|zahlung eingegangen",
    "Angebot": "angebot|quotation",
    "Bestellung": "bestellung|bestellbestätigung|order confirmation|bestellnummer",
    "Lieferung": "lieferung|versandbestätigung|trackingnummer|sendungsverfolgung|shipment",
    "Kundenanfrage": "kundenanfrage|anfrage|support request",
    "Geschäftspartner": "geschäftspartner|kooperation",
    "Lieferant": "lieferant|lieferanteninformation",
    "Bank": "kontoauszug|depotabrechnung|bankmitteilung",
    "Versicherung": "versicherung|police|schadensmeldung",
    "Behörde": "behörde|finanzamt|bescheid",
    "Steuerberatung": "steuerberatung|steuerberater|steuererklärung",
    "Personal": "personal|lohnabrechnung|bewerbung",
    "Newsletter": "newsletter|abonnement|abmeldelink|unsubscribe|abbestellen",
    "Erwünschte Werbung": "angeforderte produktinformationen",
    "Kursanmeldung": "kursanmeldung|kursbestätigung",
    "Terminbestätigung": "terminbestätigung|termin vereinbart",
    "Private Korrespondenz": "familientreffen|geburtstagsfeier",
    "Weitergeleitete Nachricht": "wg:|fwd:|weitergeleitete nachricht",
    "Antwort": "aw:|re:",
    "Phishing": "passwort bestätigen|konto entsperren|verify password",
    "Unerwünschte Werbung": "sofort reich|garantierter gewinn",
}
TERMS = {k: re.compile(r"(?<!\w)(?:"+v+r")(?!\w)") for k,v in WORDS.items()}


def fingerprint(*parts):
    return sha256(json.dumps(parts,ensure_ascii=False).encode()).hexdigest()


def normalize(text):
    text = " ".join(text.casefold().split())
    text = re.sub(r"\b(?=[a-z0-9-]{6,40}\b)(?=[a-z0-9-]*\d)[a-z0-9-]+\b", "#", text)
    return re.sub(r"\d+(?:[.,/-]\d+)*", "#", text)


def features(msg, header, body, links, files, kinds, domain, complete):
    subject = header("Subject")
    head, text = subject.casefold(), body[:8192].casefold()
    scores = {}
    for cat,term in TERMS.items():
        score = 3*bool(term.search(head))+min(2,len(term.findall(text)))
        if score:
            scores[cat] = score
    top = max(scores.values(),default=0)
    cats = [k for k,v in scores.items() if v==top]
    category = cats[0] if len(cats)==1 else "Sonstiges"
    risk = []
    hosts = set()
    for url in links[:100]:
        try:
            u = urlsplit(url)
            if u.scheme in ("mailto","tel") or url.startswith("#"):
                continue
            if u.scheme not in ("http","https") or not u.hostname or u.username or "\\" in url:
                raise ValueError()
            hosts.add(u.hostname.casefold())
        except ValueError:
            risk.append("Ungewöhnlicher Link")
    if len(links)>100 or len(body)>=65536 or not complete:
        risk.append("Unvollständige Auswertung")
    for field in ("Reply-To","Return-Path"):
        value = header(field)
        if value and parseaddr(value)[1].rpartition("@")[2].lower()!=domain:
            risk.append(field+" weicht ab")
    if len(cats)>1:
        risk.append("Mehrdeutige Kategorie")
    if len(subject)>250 or "�" in subject or "�" in body or len(kinds)>40:
        risk.append("Ungewöhnlicher Aufbau oder Zeichensatz")
    if any(len(msg.get_all(h,[]))>1 for h in ("Subject","Date","Message-ID","Reply-To")):
        risk.append("Mehrfache Kopfzeilen")
    if re.search(r"\b(?:passwort|password|tan|pin|login|kennwort|sperrung|entsperren)\b", head+" "+body.casefold()):
        risk.append("Zugangsdaten oder Sperre")
    if re.search(r"\b[A-Z]{2}\d{2}(?:[ ]?[A-Z0-9]){11,30}\b",body,re.I):
        risk.append("Bankverbindung einzeln prüfen")
    if any(re.search(r"\.(exe|js|cmd|bat|scr|zip|html?|docm|xlsm|lnk|iso|vbs|ps1)\b",f,re.I) for f in files):
        risk.append("Auffälliger Anhang")
    topic = re.sub(r"^(?:(?:re|aw|fwd|wg):\s*)+", "", normalize(subject))
    template = normalize(body)
    return dict(topic=topic[:250], body=fingerprint(template), enough=len(template)>=30,
                structure=fingerprint(kinds,[normalize(f) for f in files]),
                links=fingerprint(sorted(hosts)), category=category, risk=list(dict.fromkeys(risk)),
                keyword="phishing" if "Phishing" in scores else "spam" if "Unerwünschte Werbung" in scores else "")
