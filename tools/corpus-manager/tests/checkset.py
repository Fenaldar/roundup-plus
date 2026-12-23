"""Separate evaluation only. Distinct templates, dates and senders."""
from practice import setup, simulate
from pathlib import Path
import tempfile
import json


def records():
    for j,(subject,cat,body,count) in enumerate([
        ("Zahlungsbestätigung","Zahlungsdienstleister","Der fällige Betrag wurde verbucht. Vielen Dank für Ihre Zahlung.",17),
        ("Mahnung","Mahnung","Die offene Position ist inzwischen überfällig. Bitte prüfen Sie die Frist.",9),
        ("Kursanmeldung","Kursanmeldung","Wir reservieren Ihnen einen Platz in unserem Workshop für Keramik.",12),
        ("Terminbestätigung","Terminbestätigung","Bitte bringen Sie den abgestempelten Laufzettel zur Besprechung mit.",7),
        ("Rechnung","Rechnung","Nach Abschluss der Reparatur berechnen wir die folgenden Leistungen.",21)]):
        for i in range(count+1):
            issue = i==count
            extra = "Reply-To: fremd@fiktiv.test\r\n" if issue else ""
            sender = "service@kupferhut.test" if j in (0,1,4) else "seminar@quellwerk.test"
            text = (f"From: Team <{sender}>\r\n{extra}Subject: {subject} Nr. {900+i}\r\n"
                    f"Date: {i+1} Feb 2024 14:15:00 +0100\r\nMessage-ID: <getrennt-{i}-{j}@labor.test>\r\n"
                    f"Content-Type: text/plain; charset=utf-8\r\n\r\n{body}\r\n"
                    f"Zuordnung im System unter Vorgang {7000+i}. Ansprechpartner für Rückfragen ist Team {i%4}.")
            yield text.encode(),False,subject,cat,"reply" if issue else ""


if __name__=="__main__":
    with tempfile.TemporaryDirectory() as tmp:
        s,t = setup(Path(tmp).resolve(),records())
        try:
            print(json.dumps(simulate(s,t),ensure_ascii=False))
        finally:
            s.db.close()
