# Corpus Manager · Bedienungsanleitung

**Version 2.4.6g** · [Sicher aktualisieren](corpus-manager-update.md) · [Aufbereitung Schritt für Schritt](corpus-manager-automation.md)

Für umfangreiche Importe **Aufbereitung** öffnen und erst Bestände trennen. D und V setzen die Bindung dauerhaft für die Lernberechtigung. Neue Validierungsfälle ausschließlich unter **Aufbereitung → Validierung → Einzeln prüfen** bestätigen. Die folgenden Klassentasten dienen der herkömmlichen Sichtung außerhalb der offenen Validierung.

## Arbeitsbereich

[Windows-Start](../tools/corpus-manager/README.md) und [Sicherheitsgrenzen](corpus-manager-safety.md) vor dem ersten Import lesen. Im ZIP liegt die Startanleitung direkt neben Start.cmd. Nur freigegebene Bestände verwenden. Die zurückgestellten 1.169 Validierungsnachrichten bleiben unangetastet.

Wählen Sie einen leeren, privaten Ordner auf einem lokalen Laufwerk. Das Programm merkt sich keine zuletzt geöffneten Ordner in einer Cloud. Öffnen Sie bei jedem Start denselben Ordner. Dort enthält **corpus.sqlite3** die unveränderten EML-Daten, Vorschauen, Importe, Einstellungen, Notizen, Zuordnungen, Änderungen und Exportmanifeste. Unter **exports** und **backups** entstehen getrennte neue Unterordner. Es gibt keinen Papierkorb und keine Löschfunktion für Originale.

Die Übersicht zählt Importvorkommen und eindeutige Nachrichten getrennt. Die Spalten Entw. und Valid. zählen bestätigte legitime Fälle ohne Konflikt und ohne Verarbeitungssperre. Unter **Einstellungen** lassen sich die elf Orientierungswerte je Bestand ändern (anfangs zusammen 1.000) und A bis D privat Adressen zuordnen. Eine Kennung bestimmt kein Filterprofil. Jede Nachricht hat eine Hauptkategorie. Zusätzliche Kategorien zählen bei Sonstiges, leere Kategorien erscheinen separat. Tags beeinflussen die Zielwerte nicht. Rechts stehen nur Entwicklungsdaten. Ein eingetragener Zeitraum hat Vorrang vor dem Monat des Nachrichtendatums.

## Import aus Thunderbird oder aus Archiven

1. Die gewünschten Nachrichten in Thunderbird als einzelne EML-Dateien in einen geschützten Ordner speichern. Keine Konvertierung in HTML, PDF oder Text verwenden. Bei ZIP die EML-Dateien direkt archivieren.
2. **+ Dateien** öffnet die Mehrfachauswahl für EML und ZIP. **+ Ordner** nimmt nur direkte EML-Dateien des gewählten Ordners. Unterordner und dort liegende Archive werden nicht durchsucht. ZIP-Einträge dürfen in Unterordnern stehen.
3. Optional Postfach, ursprünglichen Ordner und einen vorläufigen Hinweis wählen. Bei gemischter Herkunft getrennte Importe durchführen. **Lokal importieren** startet die Verarbeitung im Hintergrund.
4. **Abbrechen** verwirft den laufenden Import beim nächsten Prüfpunkt. Falls ein Archiv abgelehnt wird, den gesamten Auftrag nach Korrektur neu starten. Die Quelldateien bleiben unverändert. Beschädigte Einzelmails können mit gesperrtem Benchmarkstatus erhalten bleiben.

Eine zweite identische Datei erhöht nur die Zahl der Quellen. Die Ansicht zeigt die Quelle und den Importzeitpunkt in UTC unter dem Nachrichtentext. Widerspricht ein expliziter Importhinweis der gespeicherten Klasse, steht die Nachricht unter **Konflikte**. Erneut prüfen und die gewünschte Klasse ausdrücklich bestätigen. Solange der Konflikt besteht, fehlt der Fall im Benchmark.

## Sichtung

## Gruppen zuerst bearbeiten

**Aufbereitung** öffnen und neu importierte Eingänge vorab dem richtigen Bestand zuweisen. Für Entwicklung unter **Gruppen gemeinsam prüfen** mit **Nächste Gruppe prüfen** beginnen. Anschließend Auffälligkeiten und Einzelfälle sichten. Die Expertenansicht enthält die bisherigen Warteschlangen, auch die unabhängige Validierung. Die [Anleitung zum Assistenten](corpus-manager-automation.md) erklärt Freigabe, Rücknahme und Statistik.

## Nachrichten

**Nachrichten** öffnet drei Bereiche. Links Dreiecke für Teilbestände, Klassen, Prüfstatus, Kategorien, Postfächer, Gruppen und Importe aufklappen. In der Mitte über die Spaltenköpfe sortieren und unten quer scrollen. Die Suche prüft Betreff, Absender, Domain, Kategorie, Tags, Zeitraum, Ordner und Gruppentext. Mit Enter starten. **Alle** löscht Suche und Filter. Rechts steht für die erste ausgewählte Nachricht eine passive Vorschau. Die weiteren Kopfzeilen, Links, Anhangsnamen und ungeprüften Authentifizierungshinweise stehen im selben Scrollbereich. Die Auswahl von Text und Strg+C ermöglichen bewusstes Kopieren. Niemals unbekannte Ziele aufrufen.

| Taste in der Tabelle | Wirkung |
|---|---|
| D / V | Entwicklung oder Validierung setzen |
| L / S / P | legitim, Spam oder Phishing manuell bestätigen |
| U | unklar, erneut prüfen |
| N / B | nächste oder vorherige Nachricht |

**Bearbeiten** oder Doppelklick öffnet das Formular. Eine Klasse allein ändert den Bestand nicht. Für die spätere Neubewertung den Prüfstatus auf Erneut prüfen setzen. Ausgeschlossen behält die Zuordnung, sperrt aber den Export. Bei einer Einzelmail, die bereits bestätigt ist, eine Änderung der Klasse und den gewünschten Prüfstatus gemeinsam kontrollieren. Für eine neue Kategorie das unterste Feld nutzen. Tags durch Komma trennen.

Mit Strg oder Umschalt mehrere Zeilen für Metadaten auswählen. Klassen und Bestätigungen für mehrere Nachrichten nur noch über die Gruppenprüfung vergeben. Nur tatsächlich zu ändernde Felder ausfüllen. Vor Sammeländerungen Anzahl und Werte prüfen. **Rückgängig** stellt bis zu 30 Bearbeitungsschritte der Sitzung wieder her. Ein Import oder das Einfrieren leert den Stapel. Gesperrte Korrekturen können nur mit erneutem dokumentiertem Eingriff geändert werden. Der Schalter rechts unten steuert das Weiterblättern nach der Klassifizierung.

## Unabhängigkeit

Unter **Überschneidungen** stehen Fälle mit gleicher Gruppensignatur über beide Bestände. Die Zahl bezeichnet Nachrichten, keine Paare. Die Gruppe Kampagne vergleicht Absenderdomain und Betreff ohne Antwortpräfix und mit vereinheitlichten Zahlen. Ausgabe nutzt Adresse und Betreff, Unterhaltung die erste Referenz, ersatzweise In-Reply-To oder Message-ID. Text vergleicht normalisierte Vorschautexte mit mehr als 30 Zeichen. Diese einfachen Verfahren können Ähnlichkeiten übersehen oder zu viel gruppieren. Nur ein identischer SHA-256 über die Originalbytes dedupliziert. Die Klasse jedes Falls bleibt eine menschliche Entscheidung.

Vor **Validierung sperren** Zuordnungen, Konflikte und Gruppen prüfen und sichern. Danach sind Inhalte und Metadaten der Validierung in der Sichtung verdeckt. Für Änderungen einschließlich neuer Zuordnungen einen Korrekturgrund eingeben und bestätigen. Den Validierungsexport ausschließlich für die getrennte Abschlussprüfung verwenden. Die Sperre ist eine Bedienhilfe. Wer auf die SQLite-Datei oder private Exporte zugreifen kann, kann die Daten lesen.

## Export und manuelle Übertragung

- **Export → Benchmark** schreibt je Auftrag genau einen Bestand. Beide Klassen gemeinsam oder eine Klasse separat wählen. Für die CLI beide Klassen gemeinsam bevorzugen. Nur gültige, konfliktfreie, bestätigte Klassen gelangen hinein. Phishing wird zu spam. Für ungeprüfte Herkunftshinweise keine automatische Bewertung erzwingen.
- **EML** schreibt Originalbytes unter SHA-256-Namen. **ZIP** erstellt nummerierte, unkomprimierte Archive. Bei zu vielen Archiven die Anzahl je ZIP oder die Größe erhöhen. Einzelne Aufträge über den PHP-Gesamtgrenzen werden abgelehnt.
- **Statistik** erstellt eine aggregierte CSV und Markdown. **Inventar** enthält private Hashes, aktuelle Klassen, Status und Zuordnungen. **Prüfungen** enthält die private Änderungshistorie samt Vorher-/Nachher-Werten und Gründen. Die letzten beiden Berichte können persönliche Angaben enthalten.
- Das Ergebnis liegt unter exports in einem neuen Ordner mit export-summary.md und development oder validation. Darin liegen die vorhandenen Klassenordner spam und legitimate, manual.labels und manifest.json. Keine Dateien aus verschiedenen Aufträgen mischen. Die Labels gehören genau zu den gemeinsam exportierten Originalen.

Für ALL-INKL nach gesonderter Freigabe den vollständigen ausgewählten Bestand manuell mit einem vertrauenswürdigen Übertragungsprogramm binär in einen neuen privaten Ordner außerhalb von Webroot und Checkout übertragen. Keinen automatischen Transfer einrichten. Unix-Verzeichnisse auf 0700 und Dateien auf 0600 setzen, keine Links. Hashes mit dem Manifest abgleichen, auch für die EML-Einträge in ZIPs. Absolute kanonische Pfade verwenden. Beispiel für eine spätere Entwicklungsprüfung mit beiden Klassen, bestehender privater Konfiguration und noch nicht vorhandenem Ergebnisordner:

```sh
php83 sources/benchmark.php --check
php83 sources/benchmark.php --inventory "$DEV/spam" "$NEW_INVENTORY" "$DEV/legitimate"
php83 sources/benchmark.php --labels "$DEV/manual.labels" "$CONFIG" A,B "$DEV/spam" "$NEW_REPORT" "$DEV/legitimate"
```

DEV zeigt auf den übertragenen development-Ordner. CONFIG, NEW_INVENTORY und NEW_REPORT vorher privat setzen. Die Aliasliste passend zur Konfiguration wählen. Das letzte Argument bei reinem Spam weglassen. Die CLI verlangt zwingend einen ersten SPAM-Pfad. Einen rein legitimen Export erst zusammen mit einem passenden Spam-Bestand neu als **Beide** ausgeben. COMPLETE kontrollieren. Keine Validierungsdaten an die Entwicklungsaufrufe in [2.4.5](all-inkl-245.md) oder [2.4.6](all-inkl-246.md) übergeben.

## Sichern und wiederherstellen

**Sichern** erstellt eine geprüfte Datenbankkopie inklusive EML und Exportmanifesten. Ältere Kopien bleiben bestehen. Bewahren Sie eine weitere Kopie geschützt auf einem getrennten lokalen Datenträger auf. Exportdateien selbst sind nicht Teil der Sicherung. Zum Wiederherstellen das Programm neu starten, **Sicherung wiederherstellen** wählen, den konkreten Sicherungsordner und einen neuen leeren Zielordner angeben. Anschließend die Zahlen kontrollieren. Bei einer beschädigten Datenbank keine Reparaturen am Original versuchen.
