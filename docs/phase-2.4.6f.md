# Roundup Plus · Phase 2.4.6f

Ausgangspunkt [619ac4a](https://github.com/Fenaldar/roundup-plus/commit/619ac4aa1e8a9b66af4695f1046f4822cdf65cc5) auf feature/phase-2. [Pull Request 2](https://github.com/Fenaldar/roundup-plus/pull/2) · [CI-Läufe](https://github.com/Fenaldar/roundup-plus/actions). Der separate Auslieferungsbericht nennt den geprüften Endcommit und den SHA-256 des Windows-Archivs.

## Ergebnis

Die neue [Aufbereitung](corpus-manager-automation.md) trennt neutrale Merkmale im Eingang, Entwicklungsreferenzen und unabhängige Validierung. Die Anwendung bietet eine priorisierte Warteschlange, passive Gruppenansichten, überprüfbare Begründungen, Stichproben, Vorlagenverwaltung und explizite Sammelentscheidungen mit Historie. Kein automatischer Export von Vorschlägen. Die produktive PHP-Anwendung, Paketierung und v3.0.0 bleiben unverändert.

[Windows-Aktualisierung](corpus-manager-update.md) · [Bedienung](corpus-manager.md) · [Schutzgrenzen](corpus-manager-safety.md) · [Testaufrufe](corpus-manager-tests.md)

Die Migration von Schema 1 erzeugt vor dem Umbau eine konsistente und hashgeprüfte SQLite-Sicherung. Ein injizierter Fehler nach der Schemaänderung ließ Version 1 bestehen. Nach erfolgreicher Migration stimmten Nachrichtenzeile, Originalbytes und Importherkunft mit dem wiederhergestellten Altbestand überein. Das Verfahren schützt die vorhandenen Tabellen und ergänzt eine separate Merkmaltabelle. Wiederherstellung nur in einen leeren Zielordner. Die alte Anwendung kann Schema 2 nicht lesen.

## Windows-Messung

Python 3.13.2, Tk, lokale SQLite-Datenbank. Zweiter Durchgang von tests/trial.py. Eingaben aus temporären ZIPs mit Startwert 246. Acht Typen inklusive Werbung, kurze Texte, synthetische PDF-Metadaten und Links, 48 bzw. 96 wiederkehrende Vorlagen, drei initiale Belege je Vorlage. Je 48 Vorlagen erhält eine widersprüchliche Belege. Nach den initialen Belegen werden mit 10,5 % Ziehungswahrscheinlichkeit Absender-, Inhalts-, Betreff-, Link-, Reply-To-Abweichungen, neue Kontakte oder defekte Nachrichten erzeugt. Alle Kandidaten der Sammelbestätigung wurden gegen die erzeugte Sollklasse und Kategorie geprüft. Keine eingestreute Abweichung kam in die Sammelauswahl.

| Kennzahl | 3.763 | 10.000 |
|---|---:|---:|
| Import mit Vorschau | 35,96 s | 81,41 s |
| Separate Analyse inkl. Merkmalsextraktion und Gruppenbildung | 10,70 s | 30,82 s |
| Gruppen aus fertigen Schlüsseln erneut indizieren | 1,21 ms | 3,38 ms |
| Größte beobachtete Summe der Arbeitssätze | 81,11 MiB | 113,70 MiB |
| SQLite nach Analyse in Byte | 11.038.720 | 29.437.952 |
| Längster Tk-Prüfabstand Import / Analyse | 367 / 29 ms | 42 / 92 ms |
| Aktualisierung Hauptansicht | 0,30 s | 0,67 s |
| Mehrfachgruppen / davon plausibel | 160 / 47 | 408 / 94 |
| Klassenvorschläge / Kategorievorschläge | 3.257 / 3.555 | 8.733 / 9.568 |
| Offen mit Klasse Unklar / Konflikte darin | 362 / 72 | 979 / 207 |
| Offene Einzelprüfungen einschließlich Warnungen | 437 | 1.193 |
| Kandidaten für Sammelbestätigung | 3.182 | 8.519 |
| Anfängliche Einzelbelege / weitere Stichproben | 144 / 94 | 288 / 188 |
| Einzelprüfungen insgesamt laut Modell | 675 | 1.669 |
| Eingesparte Einzelprüfungen | 3.088 (82,06 %) | 8.331 (83,31 %) |
| Sammelvorgänge im Versuch | 2 | 2 |
| Erster Teil-Export, Nachrichten / Zeit | 1.951 / 0,143 s | 1.996 / 0,205 s |

Die beiden Sammelvorgänge trennen die Messung eines zulässigen Teil-Exports von der Restgruppe. Ohne Zwischenexport wäre ein Vorgang möglich. Die PHP-Grenze von 2.000 je Klasse bleibt bestehen. Der Versuch exportiert nicht sämtliche 10.000 Nachrichten. Der getrennte Bestandsversuch tests/scale.py hat 3.763 Originale in neun Archiven nach Export byteweise über SHA-256 abgeglichen. Der erste Lauf von trial.py ergab identische Anzahlen. Die Tk-Abstände beruhen auf Prüfungen etwa alle 20 ms, einschließlich Abfrage des Arbeitssatzes. Kurze Spitzen sind möglich. Die synchronen Tabellenaktualisierungen können merklich warten.

## Was die Einsparung bedeutet

Ausgangspunkt ist eine vollständige Einzelsichtung in 2.4.6e. Das Modell zählt je initialem Beleg, offenem Einzelfall und zwei zusätzlich gezogenen Beispielen je plausibler Gruppe eine Sichtung. Die Skripte simulieren die Bestätigungen. Es fand keine Zeitstudie mit Nutzern statt. Die Vorgängerversion unterstützte bereits manuelle Mehrfachauswahl. Ein Vorteil in gleicher Höhe gegenüber dieser Nutzung ist nicht belegt. Der Versuch testet eine vorlagenreiche Entwicklung in einem Postfach. Die unabhängige Validierung erfordert weiterhin Einzelsichtung. Individuelle Texte, große Anlagen, fehlende Belege und viele Postfächer können die Einsparung erheblich reduzieren.

## Freigabegrenzen

Alle Tests nutzen synthetische Nachrichten. Keine private Installation, Originalsammlung oder reservierte Datenbank wurde geöffnet. Keine Anmeldung an einem Mailserver, keine produktiven Änderungen und keine automatische Aktualisierung. Die manuelle Freigabe des parallelen Windows-Tests und die Wahl von Quote, Stichtag und Stichprobenumfang für eigene Daten bleiben offen. Vor Freigabe insbesondere Althistorie, mögliche gruppenübergreifende Verbindungen und die getrennte Validierungsquelle prüfen. Der Schutz gilt innerhalb einer Datenbank. Die Heuristik authentifiziert keine Absender.
