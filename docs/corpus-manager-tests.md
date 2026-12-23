# Synthetische Prüfung · 2.4.6e

Im Repository unter Windows 11 x64 mit CPython 3.13 und Tcl/Tk:

```powershell
py -3.13 -B -m unittest discover -s tools/corpus-manager/tests -v
py -3.13 -B tools/corpus-manager/tests/scale.py
```

Im entpackten Werkzeug den Präfix tools/corpus-manager/ entfernen. Der Größenversuch benötigt eine interaktive Windows-Sitzung. Alle Eingaben entstehen im temporären Verzeichnis des Betriebssystems außerhalb des Checkouts.

Lokal bestanden 10 Tests. Abgedeckt sind Mehrfachimport aus Ordner, EML und ZIP, unveränderte Bytes, Deduplizierung, Konflikt, MIME, IDN, mehrfache From-Felder, passives HTML mit blockiertem Socket, Anhänge, fehlerhafte Eingaben, Tiefe, Hardlinks, Traversierung, Größen und Kompressionsverhältnis, Sammeländerungen, Rückgängig, Tastaturfokus, Gruppierung, Sperre und Korrektur, Exportausschlüsse, CSV, Sicherung und Wiederherstellung, Hashfehler und Abbruch. Der Test für Fensterfokus läuft unter Windows und bei vorhandenem DISPLAY. Kein automatischer Test jedes Windows-Dialogs oder aller NTFS-Reparse-Typen.

Die zusätzliche CI führt die Tests auf Windows und Ubuntu aus. Auf Linux aktiviert PHP_E2E=1 in test_export zwei vollständige Aufrufe von sources/benchmark.php mit --labels, temporärem Profil, beiden Klassen und neuen Ergebnisordnern, einmal EML und einmal ZIP. Erfolg setzt Exitcode 0 und COMPLETE voraus. Die ursprüngliche Offline-CI läuft unverändert einschließlich PHP-Regression, Loopback-Tests und Paketvergleich.

## Größenversuch unter Windows 11 Build 26200

CPython 3.13.2 x64, Tk 8.6, SQLite 3.45.3. Einzelmessung mit zwei Eingangs-ZIPs, 3.763 kurzen generierten Textnachrichten, fünf Absendern und wiederkehrenden Vorlagen. 1.900 Entwicklungsfälle, 1.863 gesperrte Validierungsfälle. Die gleichen Vorlagen erzeugen absichtlich viele Überschneidungen. Diese Zahlen sind keine Aussage zur Filterqualität.

| Messung | Ergebnis |
|---|---:|
| Import einschließlich Analyse | 8,469 s |
| Größte beobachtete Summe der Arbeitssätze beim Import | 77,05 MiB |
| SQLite nach Klassifizierung und Sperre | 9.052.160 Byte |
| Oberfläche neu aufbauen | 267 ms |
| Filter Entwicklung mit 1.900 Treffern | 108 ms |
| Suche Rechnung mit 380 Treffern | 71 ms |
| Beide getrennten ZIP-Exporte | 0,246 s |
| Größte beobachtete Summe der Arbeitssätze beim Export | 58,47 MiB |
| Größter Abstand der GUI-Prüfpunkte bei Import / Export | 27,6 / 21,0 ms |
| Erneut eingelesene Originale | 3.763 von 3.763 in neun ZIPs |

Zeitmessung mit perf_counter. Der Hauptthread ruft während der Hintergrundarbeit ungefähr alle 20 ms Tk update und GetProcessMemoryInfo für Hauptprozess und aktive Python-Kinder auf. Arbeitssätze können gemeinsam genutzten Speicher mehrfach erfassen oder kurze Spitzen verfehlen. Die Abstände sind keine Messung der tatsächlichen Eingabelatenz. Suche und Filter enthalten die Tabellenaktualisierung. Exportdauer ohne spätere Verifikation. Der Test vergleicht Anzahl, Menge der neu berechneten SHA-256 und eindeutige Labels. Große reale Anhänge, private Bestände, Leistung auf ALL-INKL und Netzwerkübertragung wurden nicht getestet.

## Ergänzung 2.4.6f

Der Aufruf zur Testsuche oben umfasst nun 19 Tests. Unter Windows laufen 18 einschließlich beider Tk-Tests. Unter Linux mit PHP_E2E=1 laufen bei fehlendem DISPLAY die 17 Tests ohne grafische Sitzung. test_bulk_php übergibt zusätzlich eine tatsächlich gesammelt bestätigte Gruppe und eine einzelne Spam-Nachricht als ZIP sowie EML an den unveränderten PHP-Benchmark.

test_preparation.py prüft Vorschläge, acht Nachrichtentypen, gefälschte Absender, geänderte Links, unbekannte Kontakte, auffällige Zahlungsnachrichten, Abweichungen, Konflikte, Stichproben, Anpassungen der Vorlagen, Rücknahme, Regelsteuerung, Wiederaufnahme, Versionswechsel mit simuliertem Fehler, Sicherung und Wiederherstellung, gesperrte Validierung und reproduzierbare Zuteilung. Die alte Größenprüfung bestätigt Validierung jetzt einzeln. Im erneuten Lauf wurden sämtliche 3.763 Nachrichten aus neun ZIPs geprüft.

Der zusätzliche Windows-Versuch ist mit py -3.13 -B tools/corpus-manager/tests/trial.py startbar. Die [Ergebnisse und Aussagegrenzen](phase-2.4.6f.md) sind getrennt von den Messwerten der Vorgängerversion zu lesen.
