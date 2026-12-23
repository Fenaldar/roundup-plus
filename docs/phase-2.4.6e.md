# Phase 2.4.6e · Lokale Korpusverwaltung

Ausgangspunkt war 6ef01c3cc5cd13ff32e3b1a333f92a40584074eb auf feature/phase-2, [PR #2](https://github.com/Fenaldar/roundup-plus/pull/2). Die Änderungen betreffen den separaten Werkzeugbereich, Dokumentation, Git-Ausschlüsse und einen eigenen Testworkflow. Weder sources noch die Ant-Paketierung oder die Veröffentlichung von v3.0.0 werden geändert.

## Ergebnis

[Corpus Manager](../tools/corpus-manager/README.md) für Windows 11 x64 mit deutschsprachiger Einrichtung, Dashboard, Import, Sichtung, Klassifizierung, getrennten Datensätzen, Sperre, privater Sicherung und PHP-Export. Die lokale Prüfung hat Python 3.13.2 mit Tcl/Tk und SQLite bestätigt. Damit kommen Oberfläche, Datenhaltung und Nachrichtenverarbeitung ohne pip-Installation aus. Originale liegen als BLOBs getrennt von Metadaten in derselben Datenbank. Das vereinfacht konsistente Sicherungen und vermeidet Dateinamen aus Mailinhalten.

- app.py und dialogs.py enthalten Oberfläche und Hintergrundaufträge.
- inputs.py liefert ausgewählte Originalbytes. Hier kann später ein MBOX-Leser mit klar definierter Bytebehandlung ergänzt werden.
- preview.py liefert ausschließlich passive Sichtungsdaten. store.py verwaltet SHA-256, Herkunft, Historie, Sperre und Sicherung.
- exporter.py prüft die Originale und schreibt EML, ZIP, Labels, Manifest und Berichte. Schnittstelle gemäß sources/benchmark.php, benchmark/Labels.php, benchmark/Samples.php und den privaten ALL-INKL-Anleitungen.
- [Bedienung und Übertragung](corpus-manager.md), [Schutzgrenzen](corpus-manager-safety.md), [Messungen und Regression](corpus-manager-tests.md).

## Grenzen und Folgeentscheidungen

Verschiebbares Quellpaket mit lokalem Python-Startweg. Keine separat geprüfte Standalone-EXE. Keine Drag-and-drop-Erweiterung mit fremdem Tk-Modul, kein MBOX oder IMAP. Ordnerimport beschränkt sich bewusst auf die ausgewählte Ebene. Heuristische Signaturen ersetzen keine manuelle Prüfung. Es gibt keine Malware-Erkennung. Eine spätere EXE benötigt eigene Prüfung von Laufzeit, Lizenzbeigaben und Verteilung. Weitere Entscheidungen sind die fachliche Prüfung der Gruppierung und der Zeitpunkt des Einfrierens.

Ausschließlich synthetische Nachrichten verwendet. Weder die 594 vorhandenen Entwicklungsnachrichten noch die 1.169 separaten Validierungsnachrichten wurden eingelesen. Die gewünschten zusätzlichen legitimen Bestände sind Sammelziele. Erst nach ausdrücklicher Freigabe mit privaten Daten beginnen. Die ausstehenden privaten ALL-INKL-Benchmarks sind weiterhin offen. Kein Merge oder Release.
