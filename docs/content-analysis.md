# Offline-Inhaltsanalyse · 2.4.6a

Die Modi messen zusätzliche Erkennung auf einem ausdrücklich angegebenen Entwicklungsbestand. Sie sind von der produktiven Verarbeitung getrennt. Es gibt keinen IMAP-Zugriff und keinen automatischen Regelexport.

[Regeln und Gewichtungen](content-rules.md) · [Grenzen und Datenschutz](content-safety.md) · [Synthetische Tests](content-tests.md) · [ALL-INKL](all-inkl-246.md)

## Bedienung

```text
php83 sources/benchmark.php --analyze-content --development [Optionen] CONFIG_DIR A,C SPAM NEW_OUTPUT [LEGITIMATE|-] [extra.list]
php83 sources/benchmark.php --compare-content --development --variants LISTE [Optionen] CONFIG_DIR A,C SPAM NEW_OUTPUT [LEGITIMATE|-] [extra.list]
```

Optionen jeweils einmal nach `--development` und vor den Positionsargumenten angeben. Kommaseparierte Werte enthalten keine Leerzeichen. Das neue Ausgabeverzeichnis darf noch nicht existieren. Nur absolute, kanonische, private Unix-Pfade außerhalb von Versionsverwaltung und Webroot verwenden.

| Option | Bedeutung |
|---|---|
| `--labels FILE.labels` | SHA-256 der vollständigen EML, Leerzeichen und spam oder legitimate je Zeile. Widersprüche oder fremde Hashes stoppen den Lauf. |
| `--strategy nine` | Geladene Regeln der Engine. Alternativen all, word, context, observe sowie domains oder aliases mit passendem `--brand-dir DIR`. Es gelten die [Voraussetzungen des Markenvergleichs](phase-2.4.4c.md). |
| `--blacklist FILE.list` | Festgeschriebene normalisierte JSON-Liste aus 2.4.5, beispielsweise conservative-blacklist.list. Alternativ einen einfachen Dateinamen wie extra.list im letzten Positionsargument aus CONFIG_DIR laden. Nie beides gleichzeitig. |
| `--rules FILE.json` | Zusätzliche private Versuchsregeln. Ohne Option gelten nur die synthetischen Demonstrationsregeln. |
| `--private` | Zwei zusätzliche, vertrauliche Tabellen mit Regel-IDs. Keine Klartexte. |
| `--models A,B` | Reihenfolge gegenüber Freigaben, unabhängig von den gleichnamigen Postfachprofilen. Standard beide. |
| `--thresholds 3,5,8,10` | Eine bis acht positive Zahlen 1–99. Nur scored erzeugt Schwellenvarianten. |

SPAM sowie optional LEGITIMATE dürfen je ein flaches EML-Verzeichnis, eine ZIP-Datei oder ein reines ZIP-Verzeichnis sein. Kein rekursives Suchen. Exakte Dubletten zählen auch über beide Bestände nur einmal. Identische Daten mit unterschiedlichen Zuordnungen erfordern ein manuelles Label. Die Klassifikation ändert keine Entscheidung. Die Eingabereihenfolge bestimmt die lokalen Fallnummern. Sie sind über unterschiedlich sortierte Bestände hinweg keine stabilen Schlüssel.

## Vergleich

`--analyze-content` vergleicht ausschließlich baseline mit observe. `--compare-content` verlangt die Auswahl der gewünschten Varianten. Die Baseline ist bei jedem Lauf automatisch dabei. Der Begriff observe kann unabhängig davon auch die Markenstrategie bezeichnen.

| Variante | Auswirkung |
|---|---|
| baseline | Einmalig mit der bestehenden Engine bzw. BrandStage je Nachricht und Postfach ermittelte Entscheidung einschließlich der explizit gewählten festen Zusatzliste |
| observe | Alle Befunde und Punkte, unveränderte Aktion und Begründung |
| subject, body, links, structure, attachments | Nur die angegebene Gruppe, mindestens drei Punkte und zwei unterschiedliche gewichtete Familien |
| combined | Alle Gruppen mit derselben festen Dreipunktegrenze und Familienbedingung |
| scored | Alle Gruppen mit einer eigenen Variante pro gewählter Schwelle und Modell. Dieselbe Familienbedingung gilt auch bei niedrigen Schwellen. |
| review | Ausschließlich technischer Fehler bei bisheriger Inbox führt zu Review, unter Beachtung des gewählten Schutzmodells |

Der neue Modus verwendet die identische, einmal ermittelte Ausgangsentscheidung als Kontrolle. Vorhandenes Spam und Review bleiben erhalten. Modell A darf eine bisherige Inbox einschließlich Freigabe überstimmen. Modell B schützt eine tatsächlich entscheidende lokale oder zentrale Whitelist. Bereits wirksame Sperrlisten und Markenentscheidungen haben in beiden Modellen Vorrang. Ein gefälschtes From oder ein kompromittiertes Konto kann eine Freigabe ausnutzen. Die Reihenfolge für den späteren Betrieb bleibt offen.

Die vorhandenen Schnittstellen SubjectMatcher und ContentMatcher erwarten einzelne Strings. Ein strukturiertes Experiment muss auch Link-, Anhangs- und Fehlerkontext behalten. Deshalb bildet der Benchmark die Gruppen separat und übergibt das Ergebnis über SpamScorer und AdditionalChecks. AuthenticationRule und OwnDomainRule verlangen vertrauenswürdige Evidenz und werden nicht mit ungeprüften Headern gespeist. Der produktive filterView und die alte Betreffanzeige sind für eine getrennte, begrenzte Untersuchung von MIME-Teilen ungeeignet. Sie bleiben unverändert.

## Berichte lesen

1. Nur ein Verzeichnis mit COMPLETE verwenden. In run-manifest.json Versionen, Strategie, Profile, Parseroptionen, Fingerabdrücke für Listen, Klassifikationen, PSL, Katalog und Regeln sowie Schwellen prüfen. Die Listenprüfsumme umfasst die sortierte zentrale Liste einschließlich Ergänzungen und die lokale Liste. Der Profilhash bindet die übrigen Einstellungen.
2. In comparison.md und content-summary.csv je Postfach die Spam-Erkennung, Fehlalarme und Review-Quote prüfen. Nenner sind alle als Spam klassifizierten, alle legitimen bzw. alle eindeutigen Nachrichten. Fehlender Nenner ergibt NA. Review zählt nie als erkannter Spam. Fehlerzahlen beschreiben dieselbe verfügbare Analyse auch in der Baseline.
3. In incremental-detection.csv insbesondere für C `new_spam`, den manuellen Teil `manual_new_spam` und `new_false_positive` betrachten. Bestehende Spam-Entscheidungen werden nach dem ersten entscheidenden Grund getrennt. blacklist umfasst lokale und zentrale Absendersperren, brand die Markenstufe einschließlich Wiederholungsversuch, de den Spam-Standard nach alleiniger de-Endungsfreigabe, other übrige Standardentscheidungen. Ein fehlerhaftes From führt normalerweise zu Review. Es gibt keine zusätzliche erfundene Absenderstufe.
4. diagnostics.csv verbindet lokale Fallnummer, Klasse und Basis mit Sprachen, unbestätigten Authentifizierungshinweisen sowie Rohpunkten und Status. `dataset` ist vorläufig, `manual` explizit klassifiziert. Teilbefunde bei Fehlern sind diagnostisch. analysis-errors.csv, false-positives.csv und review-reasons.csv auf Einzelfälle prüfen. brand-locations.csv trennt Marken nach Bereich.
5. subject-, body-, link-, structure- und attachment-summary zählen Rohbefunde einmal pro Regel und Nachricht. rule-summary und group-summary gliedern sie zusätzlich nach Variante und Postfach. score-distribution weist technische Ausfälle als NA aus. threshold-comparison zeigt technisch erfolgreiche Schwellenüberschreitungen vor der Familienbedingung, tatsächlich wirksame Wechsel und deren Klassifikation. feature-overlap zählt gemeinsame Nachrichten je Gruppenpaar. Summen von Regeln, Kampagnen oder Paaren sind keine eindeutigen Fallzahlen.
6. decision-transitions enthält jede Nachricht je ungeordnetem Variantenpaar in Ausgabereihenfolge. transition-matrix umfasst je Postfach und Klasse alle neun Zellen einschließlich Nullen. pair-summary zählt Aktionsgewinne und -verluste, neue bzw. vermiedene Fehlalarme, neue und aufgelöste Reviews sowie reine Grundwechsel und vollständig unveränderte Fälle. Die Kategorien können sich überschneiden.
7. campaign-summary gruppiert getrennt nach normalisiertem Textanfang, Betreff, sortierter Menge registrierbarer Linkziele, HTML-Tagfolge und identischer Regelkombination. Lokale IDs, Anzahl unterschiedlicher strikter Absender und beide Klassen zeigen Wiederholungen. Ähnlichkeit bleibt diagnostisch. `--private` ergänzt private-evidence.csv mit Fallnummer und Regel je Treffer sowie private-candidates.csv mit wiederholten Regelkombinationen einschließlich legitimer Fälle. Diese Dateien sind keine ausführbare Konfiguration.

Bei Vergleichen nur einen Einflussfaktor gleichzeitig ändern. Eine andere Markenstrategie oder Zusatzliste verlangt einen eigenen Lauf mit eigener Baseline. Modell und Postfach stets getrennt lesen.
