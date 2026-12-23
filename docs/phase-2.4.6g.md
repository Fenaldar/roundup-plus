# Roundup Plus · Phase 2.4.6g

[PR #2](https://github.com/Fenaldar/roundup-plus/pull/2) · [Ausgangsstand](https://github.com/Fenaldar/roundup-plus/commit/e98f06834bb38442e3cc36c28014a207da0e1d6a) · [Aktualisierung](corpus-manager-update.md) · [Assistent](corpus-manager-automation.md)

## Ergebnis und Aussagekraft

Auf dem synthetischen Entwicklungsbestand entfielen 105 von 147 individuellen Sichtungen (71,43 %). Mit reiner Adressgruppierung waren 43 Sichtungen geplant, mit einer ausdrücklich zugeordneten Firmendomain 42. Das Entwicklungsziel wurde hier erreicht. Der getrennte Prüfbestand blieb mit 69,01 % knapp darunter. Das sind keine Prognosen für den privaten Bestand. Keine privaten Daten, externen Validierungsnachrichten oder produktiven Filter wurden für die Entwicklung geöffnet oder verändert.

## Warum der bisherige Zähler auf 147 blieb

In 2.4.6f verlangte die Warteschlange 0 mehrere offene Fälle mit hoher fachlicher Sicherheit. Diese erforderte mindestens drei bestätigte Einzelbelege zur selben Regel. Schon Anzeigename, Adresse, normalisierter Text, Dateinamen, MIME-Tiefe oder Linkhosts konnten den Fingerabdruck ändern. Nummern wurden bereits teilweise vereinheitlicht. Andere Schreibweisen, geänderte Grußformeln und abweichende Strukturen trennten dennoch Vorlagen. Bekannte Adressen mit verändertem Muster erhielten eine Warnung. Auch Status, Postfach, Ordner und Kategorie trennten Gruppen. Unvollständige technische Daten blockierten die Freigabe. Die bloße Gruppenzahl umfasste auch Fälle ohne fachlichen Vorschlag. Die Formel zählte jede offene Nachricht außerhalb der Warteschlange 0 als Einzelprüfung. Ohne plausible Gruppe folgten zwingend 147. Die individuellen Gründe für die 24 privaten Gruppen sind ohne Einsicht unbekannt.

## Verfahren

Die strenge Klassenregel bleibt separat. Ein oder zwei passende Referenztage liefern mittlere Evidenz, ab drei Tagen ist bei übereinstimmender Entscheidung hohes Vertrauen möglich. Ein Tag je Regel und Entscheidung zählt einmal. Auch Tage können korreliert sein. Ähnliche Adressvorlagen liefern lediglich Orientierung. Die neuen Herkunftswerte für Stichprobe und Übernahme sind vom Klassenlernen ausgeschlossen.

Für die Sichtung bilden exakte Adresse oder ausdrücklich zugelassene Unternehmensdomain, Postfach, Ordner, Teilung, vereinheitlichter Betreff und Nachrichtentyp eine Familie. Die häufigste unauffällige Struktur einschließlich Linkhosts benötigt eine absolute Mehrheit. Fälle mit abweichenden Metadaten oder Warnungen werden getrennt. Bis zu 96 unterschiedliche Wörter eines Textes bilden die Vergleichsmenge. Ein Wort gehört zum gemeinsamen Kern, wenn es in mindestens der Hälfte vorkommt. Jedes Mitglied muss mindestens 72 % Jaccard-Ähnlichkeit zu diesem festen Kern erreichen. Keine Verkettung über ähnliche Nachbarn. Hash-Tabellen, beschränkte Wortlisten und Sortierung ersetzen paarweise Vollvergleiche. Speicherbedarf wächst mit dem Bestand. Die Auswahl ist experimentell und kann gezielte Fälschungen übersehen.

Das Verfahren ist bewusst zurückhaltend bei unbekanntem Typ, Konflikten, abweichenden MIME-Merkmalen und gemeinsamen Versandplattformen. Ein Beleg mit plausibler RE-Nummer kann eine Rechnung nahelegen. Eine Rechnung begründet keine legitime Klasse. **Nächste Gruppe prüfen** verlangt eigene Entscheidungen und vor dem Schreiben eine ausdrückliche Bestätigung. Siehe [Sicherheitsgrenzen](corpus-manager-safety.md).

## Direkter Vergleich

Gleicher deterministischer Generator unter beiden Quellständen. 50 einzelne Entwicklungsreferenzen und 147 vorläufig als legitim importierte Fälle. Die neun vorgegebenen Konstellationen enthalten 46 neue und sechs bestätigte Nachrichten. Hinzu kommen 44 ältere Angebote, vier weitere Serien mit 27, 24, 22 und 18 Fällen sowie zehn absichtliche Abweichungen. Die größeren Serien begünstigen Einsparungen. Namen, Vorgangsnummern, Beträge, Orte, Daten, Uhrzeiten, Geschäftstexte, Adressen, MIME-Aufbau und Anhänge variieren. Die Texte innerhalb einer Serie bleiben vorlagengebunden. Die privaten 24 Gruppen und zehn Klassenvorschläge wurden nicht als Ergebnis vorgegeben.

| Kennzahl | 2.4.6f | 2.4.6g |
|---|---:|---:|
| Erkannte Gruppen mit mindestens zwei Mitgliedern | 6 | 11 |
| Klassenvorschläge / falsche | 0 / 0 | 0 / 0 |
| Kategorievorschläge / falsche | 147 / 65 | 147 / 0 |
| Gemeinsam prüfbare Gruppen | 0 | 11 |
| Repräsentative Sichtungen | 0 | 31 |
| Warnungen oder Konflikte, jeweils separat geprüft | 14 | 10 |
| Sonstige Einzelsichtungen | 133 | 1 |
| Individuelle Sichtungen geplant / ausgeführt | 147 / 147 | 42 / 42 |
| Sammelaktionen / nur übernommene Fälle | 0 / 0 | 1 / 105 |
| Gemischte Geschäftstypen in Prüfgruppen / aufgenommene Risikofälle | 0 / 0 | 0 / 0 |
| Nicht markierte der zehn absichtlichen Abweichungen | 6 | 0 |
| Falsche Endentscheidungen im Skript | 0 | 0 |
| Skriptlaufzeit der Bearbeitung in Sekunden | 0,987 | 0,112 |

Klassenvorschläge fehlen in beiden Läufen wegen der wechselnden Vorlagen und des Verzichts auf automatische Ableitung aus Importklasse oder Geschäftstyp. Über die Genauigkeit automatischer Klassen lässt sich daraus keine Aussage treffen. Warnfälle umfassten Reply-To, Linkwechsel, Zahlungsänderung, Anhangstyp, Login, Bankänderung, MIME, imitierte Identität, Passwort und Kontosperrung. Ohne Warnung blieb in g ein einzelner Leasingfall.

**Messmethode.** tests/practice.py zählt tatsächliche detail-Aufrufe nach Analyse und schreibt die synthetischen Sollentscheidungen. Die 31 Stichproben und 105 Übernahmen wurden in einer Transaktion gespeichert, elf Fälle separat. Die Laufzeit umfasst Vorschauzugriffe und Entscheidungen im Skript ohne menschliche Lesezeit. Zusätzlich bediente tests/desktop_trial.py die Tk-Oberfläche für alle elf Gruppen mit 31 Einzelentscheidungen und simulierten Dialogantworten in 3,098 s ohne die separaten Einzelfälle. Wiederholte Sichtungen, manuelle Korrekturen und freiwillige Zusatzprüfungen erhöhen den realen Aufwand. Die Anwendung berechnet die Prognose aus offenen Entwicklungsfällen abzüglich der abdeckbaren Restmenge. Bei Abschluss zählt sie die aktuellen Übernahmen anhand der Herkunft.

## Getrennte Schlussprüfung

tests/checkset.py verwendet eigene Texte, andere Domains und Zeiträume, fünf Geschäftsvorgänge ohne Referenzen und fünf fremde Antwortadressen. Der Bestand wurde nicht für die Regelanpassung verwendet. Bei beiden Versionen fünf erkannte Gruppen, 71 korrekte Kategorien, keine Klassenempfehlung, fünf Warnfälle, keine übersehene präparierte Abweichung. In f waren 71 individuelle Sichtungen nötig (0,514 s). In g fünf Prüfgruppen, 17 repräsentative und fünf separate Sichtungen, eine Sammelaktion, 49 Übernahmen (0,071 s). Keine Fehlzuordnung im Skript. Die kleineren Gruppen und fünf zusätzlichen Prüfungen begrenzen die Einsparung. Die Fallzahl und Auswahl der Risiken erlauben keine allgemeine Sicherheitsgarantie.

## Windows-Größenversuche

| Nachrichten | Offen | Prüfgruppen | Stichprobe | Auffällig | Sichtungen inkl. Einzelfälle | Eingespart | Import / Analyse | Max. gemessener Hauptprozess |
|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 3.763 | 3.619 | 47 | 235 | 380 | 672 | 81,43 % | 37,62 / 16,05 s | 81,84 MiB |
| 10.000 | 9.712 | 94 | 488 | 1.053 | 1.681 | 82,69 % | 87,68 / 43,28 s | 133,98 MiB |

tests/trial.py prüfte die berechtigten Gruppen gegen die Sollwerte, bestätigte in zwei Durchgängen und exportierte wegen der PHP-Grenze einen Teilbestand. Die Einsparung ist der Prüfplan für alle offenen Fälle. Der separate Lauf tests/scale.py verifizierte alle 3.763 Originale in neun Archiven bytegenau. Windows mit CPython 3.13.2 meldete 26 bestandene Tests und einen Linux-spezifischen PHP-Test. [Testanleitung](corpus-manager-tests.md).

## Daten und Übergabe

Eine synthetische Datenbank aus dem tatsächlichen f-Quellstand wurde gesichert, in einem leeren Testordner wiederhergestellt und mit g neu analysiert. Identische Inhalte in mail, originals, sources, history, settings und manifests einschließlich Testnotiz und Tag. Schema 2 bleibt unverändert. Nur der Merkmalscache benötigt eine Neuberechnung. Die bisherige Migration von Schema 1 mit Sicherung, Abbruch und Wiederherstellung bleibt getestet. Das Exportmanifest führt die Entscheidungsherkunft je SHA-256. PHP-Logik und manual.labels bleiben unverändert.

Windows-Paket **Roundup-Plus-Corpus-Manager-2.4.6g.zip** mit separater SHA-256-Datei. Programm parallel installieren, zuerst auf einer wiederhergestellten Kopie prüfen. Keine automatische Aktualisierung, kein Merge und kein Release. Die genauen GitHub-Läufe und die Paketprüfsumme stehen im separaten Übergabebericht.
