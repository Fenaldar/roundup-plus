# Experimentelle Regeln und Punkte

Alle Regeln dienen der Entwicklung. Die Gewichte 1, 2 und 3 bezeichnen schwache, mittlere und starke Hinweise. 0 bedeutet Diagnose. Das Ergebnis ist keine kalibrierte Wahrscheinlichkeit. Die endgültige Auswahl und Kalibrierung stehen aus.

## Katalog

[ContentRules.php](../sources/benchmark/ContentRules.php) enthält die vollständigen Suchausdrücke. Text-IDs tragen jeweils den Präfix `subject-` oder `body-` und prüfen Wortgrenzen im normalisierten Bereich. Ein Treffer je Regel genügt. Die folgenden IDs beschreiben die Hypothese und den Grund für die jeweilige Gewichtung.

| ID-Ende | Familie | Punkte | Beobachtung und Begründung |
|---|---|---:|---|
| urgent | pressure | 1 | Zeitdruck wie urgent oder sofort kommt auch in normaler Arbeit vor. |
| locked | account | 2 | Eine behauptete Kontosperre erzeugt Handlungsdruck. |
| security | account | 2 | Eine angebliche Prüfung kann eine Anmeldung vorbereiten. |
| pay | payment | 2 | Eine direkte Aufforderung wie pay now fordert eine Transaktion. |
| refund | payment | 1 | Erstattungen werden auch legitim angekündigt. |
| transfer | payment | 3 | Sofortüberweisung, Gutscheine oder Überweisungsanweisung verlangen Vermögensverfügung. |
| winner | reward | 2 | Eine Gewinnbehauptung verspricht einen unmittelbaren Vorteil. |
| invest | reward | 2 | Angeblich garantierte Rendite kann zu einer Anlage verleiten. |
| parcel | delivery | 1 | Eine fehlgeschlagene Zustellung ist häufig legitim. |
| sale | sales | 1 | Befristete Angebote sind typisch für Werbung und Newsletter. |
| password | credentials | 3 | Direkte Aufforderung zur Eingabe oder Bestätigung eines Passworts. |
| personal | credentials | 3 | Aufforderung zur Identitäts- oder Datenbestätigung kann sensible Daten betreffen. |

Die folgenden IDs werden aus strukturierten Beobachtungen gebildet. Außer bei ausdrücklich gemeinsamer Familie ist die ID selbst die Familie.

| IDs | Punkte in Reihenfolge | Grund |
|---|---|---|
| mismatch-link, brand-conflict, brand-subdomain, brand-path, lookalike | 3, 3, 2, 1, 2 | Gemeinsame Familie deception. Ein sichtbarer anderer Host ist ein direkter Widerspruch. Markenbestandteile oder Ähnlichkeit sind unsicherer. |
| userinfo, encoded-host, deep, port, ip | 3, 1, 1, 1, 2 | Gemeinsame Familie routing. Userinfo kann den Host vortäuschen. Kodierung, mindestens drei Subdomainstufen, Port außerhalb 80/443 oder IP können legitime technische Ursachen haben. |
| form, hidden, divergent | 2, 1, 1 | Direkte Eingabemöglichkeit, ausgeblendeter Bereich bzw. geringe Überlappung zwischen erster und letzter Alternative. Letztere gilt bei weniger als einem Viertel gemeinsamer unterschiedlicher Leerzeichen-Tokens bezogen auf die größere Menge der ersten 4.096 Zeichen. |
| double, odd-name, mismatch | 2, 1, 1 | Gemeinsame Familie filename. Zweite Endung, ungewöhnlicher Name oder Widerspruch zwischen Endung und bekanntem MIME-Typ erschweren die Einordnung. |
| executable, encrypted-archive | 3, 1 | Ausführbare Endung oder deklarierter ausführbarer Typ bzw. Verschlüsselungsbit des ersten erkennbaren ZIP-Kopfes. Beides bleibt ein Metadatenhinweis. |
| caps, long, punctuation, subject-obfuscated, body-obfuscated, subject-manipulated-brand, body-manipulated-brand, different-brands | 0 | Mindestens 80 Prozent Großbuchstaben bei mindestens zwölf Buchstaben, mehr als 160 Zeichen, Satzzeichen- oder Zeichenserien, Unicode-Auffälligkeiten und Markenunterschiede können stilistisch bedingt sein. |
| external, unresolved, relative, other-scheme, idn, shortener, ambiguous-label | 0 | Externe Dienstleister, fehlende PSL-Zuordnung, relative bzw. andere Schemata, internationale Domains, ausgewählte Kurzlinks und mehrdeutige Anzeigen erfordern Kontext. |
| image-only, link-file, attachment, pdf, image-file, archive | 0 | Ein Bild bei weniger als 40 sichtbaren Textbytes, Link plus Datei oder ein Dateityp sind für sich normal. |

Pro Familie zählt ausschließlich das Maximum, auch über Betreff, Klartext, HTML, mehrere Links und Anhänge hinweg. Jede entscheidende Variante braucht mindestens zwei positiv gewichtete Familien und ihre Punkteschwelle. Die Familien sind eine fachliche Näherung für unterschiedliche Hinweise. Sie garantieren keine statistische Unabhängigkeit. Innerhalb einer Gruppe sind mehrere Familien möglich. Beispielhaft ergeben drei Wiederholungen von pay now zusammen zwei Punkte. Zusätzliches enter your password ergibt fünf. Ohne Auswertbarkeit gibt es keine neue Spam-Aktion. Die Schwellen 3, 5, 8 und 10 sind experimentell.

## Private Zusatzregeln

Die UTF-8-Datei mit Endung .json enthält ein Array von 1–64 Objekten. Beschreibung und Begründung bleiben lokal. Folgendes Beispiel prüft nur einen synthetischen Testausdruck.

```json
[
  {
    "id": "P001",
    "description": "Synthetische Kontrollphrase im Haupttext",
    "reason": "Nur die Verbindung mit einer Datenanforderung untersuchen",
    "area": "body",
    "family": "credentials",
    "points": 0,
    "op": "phrase",
    "value": "synthetic control",
    "all": [],
    "any": ["body-personal", "body-password"],
    "not": ["body-sale"]
  }
]
```

- Pflichtfelder sind id (P und drei Ziffern, eindeutig), description, reason, area (subject oder body), family aus der ersten Tabelle, points als Ganzzahl 0–3, op und value. Textfelder umfassen höchstens 192 Bytes und keine Steuerzeichen.
- exact vergleicht den ganzen analysierten Ausschnitt. word und phrase verwenden beidseitige Wortgrenzen. Literale durchlaufen dieselbe Normalisierung wie der untersuchte Text. regex arbeitet auf normalisiertem Text. Zulässig sind Buchstaben, Ziffern, Leerzeichen, Unterstrich, Bindestrich, Punkt als einzelnes beliebiges Zeichen, höchstens vier Fragezeichen für optionale Zeichen und fünf Alternativstriche. Keine Gruppen, Rückverweise, Rekursion oder unbeschränkten Wiederholungen. Leermatches und ungültige Ausdrücke führen zum Abbruch.
- all, any und not sind optionale Arrays mit jeweils bis zu zwölf bereits definierten IDs desselben Bereichs. Der eigene Ausdruck muss immer passen. Alle all-Bedingungen müssen vorliegen. Bei nichtleerem any muss mindestens eine dieser Bedingungen gelten. Kein not-Treffer darf vorliegen. Vorwärtsverweise, doppelte JSON-Schlüssel und unbekannte Felder sind Fehler.
- Zunächst mit null Punkten und observe messen. Identische fachliche Hinweise derselben Familie zuordnen. Private Regeln ändern den Kataloghash. Keine unkontrollierte Kombination mehrerer gleichzeitig veränderter Regeln. Rohe URLs, personenbezogene Werte und vertrauliche Begriffe gehören nicht in Beschreibungen oder IDs.

Die Kombinationen in private-candidates.csv sind reine Prüfhypothesen. Vor einer Übernahme als private Regel die legitimen Gegenbeispiele und die Abhängigkeit der beteiligten Merkmale untersuchen.
