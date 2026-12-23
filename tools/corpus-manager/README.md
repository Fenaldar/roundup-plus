# Roundup Plus · Corpus Manager

Lokales Werkzeug für Windows 11 x64. Es bereitet private Benchmarks vor und gehört nicht zur produktiven PHP-Installation.

## 2.4.6h · Aufbereitung

**Diagnose g / h** vergleicht den Prüfplan für die offene Entwicklung und exportiert ausschließlich aggregierte Zahlen.

Vor dem Öffnen vorhandener Daten die [Aktualisierungsanleitung](../../docs/corpus-manager-update.md) lesen. Für große Importe [Aufbereitung](../../docs/corpus-manager-automation.md) verwenden. Im ZIP liegen beide Anleitungen unter docs.

Unter **Aufbereitung → Nächste Gruppe prüfen** die vorgeschlagenen Beispiele einzeln beurteilen und anschließend bewusst gesammelt bestätigen. Der Assistent gilt nur für Entwicklung. Die [Anleitung](../../docs/corpus-manager-automation.md) beschreibt den Prüfplan.

## Start in drei Schritten

1. ZIP in einen eigenen Programmordner entpacken. Eine vollständige CPython-3.13-Installation für Windows mit Tcl/Tk, SQLite und Python-Launcher ist erforderlich. Im Python-Installer die Installation für den eigenen Benutzer und Tcl/Tk wählen. Ein Administratorzugriff ist für das Programm nicht erforderlich. Getestet mit 3.13.2. Keine Pakete über pip installieren.
2. **Start.cmd** doppelklicken. Alternativ im entpackten Ordner in PowerShell `py -3.13 -B src/app.py` ausführen. Fehlt der Launcher, den vollständigen Pfad zur python.exe verwenden, etwa `& "$env:LOCALAPPDATA\Programs\Python\Python313\python.exe" -B src/app.py`. Bei fehlendem Tk die Python-Installation ergänzen.
3. **Arbeitsordner wählen** und einen leeren, privaten Ordner außerhalb von Git, Netzlaufwerken und Synchronisierung wählen. Bei späteren Starts denselben Ordner öffnen. Die Datenbank enthält auch die EML-Originale. Sie ist unverschlüsselt.

**+ Dateien** nimmt eine oder mehrere EML- und ZIP-Dateien entgegen. Unter **Nachrichten** zuerst den Bestand mit D oder V setzen, Entwicklung mit L, S oder P bestätigen und Validierung unter Aufbereitung getrennt sichten. Der Import bestätigt keine Klasse. **Sichern** legt eine vollständige lokale Kopie an.

Das Paket lässt sich mit vorhandener Python-Laufzeit verschieben. Es enthält keine EXE und keine eingebettete Laufzeit. Den Programmordner und den privaten Datenordner getrennt halten.

Im Repository stehen [Handbuch](../../docs/corpus-manager.md), [Sicherheitsgrenzen](../../docs/corpus-manager-safety.md), [Tests](../../docs/corpus-manager-tests.md) und [Phasenbericht](../../docs/phase-2.4.6h.md). Im entpackten Paket dieselben Dateien im Unterordner docs öffnen.

## Komponenten und Lizenzen

- src/public_suffix_list.dat von publicsuffix.org, Version 2026-12-22, unveränderte Textliste unter MPL 2.0. Lizenzhinweis und Bezug im Dateikopf. Die Anwendung fragt keine Domains ab.
- Eigener Quellcode unter Apache-2.0 wie das Repository, siehe LICENSE.
- CPython und Standardbibliothek unter PSF-Lizenz, darunter email, html.parser, hashlib, zipfile, multiprocessing, tkinter und sqlite3. Die getestete Windows-Installation nutzt Tcl/Tk 8.6 (Tcl/Tk-Lizenz, BSD-artig) und SQLite 3.45.3 (Public Domain). Diese Komponenten werden nicht mitgeliefert.
- Nur zur Aufnahme der synthetischen Fenster wurde lokal Pillow 11.1.0 (HPND) mit Windows PrintWindow verwendet. Kein Import in Anwendung oder Tests.
- Die separate Linux-CI nutzt PHP 8.3 mit intl, mbstring und zip. Die bestehende CI prüft zusätzlich mit PHP 8.3.37. PHP ist keine Windows-Voraussetzung.
