# Windows 11 · Wechsel von 2.4.6f auf 2.4.6g

Erst nach Prüfung des Berichts und ausdrücklicher Freigabe umsteigen. Es gibt keinen automatischen Installer.

1. In 2.4.6f **Sichern** ausführen. Pfad notieren, Anwendung schließen und zusätzlich den vollständigen Arbeitsordner mit backups und exports auf einen geschützten lokalen Datenträger kopieren. Für Kopie, Sicherung und Journal ausreichend freien Platz einplanen.
2. Im Downloadordner in PowerShell **Get-FileHash .\Roundup-Plus-Corpus-Manager-2.4.6g.zip -Algorithm SHA256** ausführen. Alle 64 Stellen mit der separaten Prüfsumme abgleichen. Bei Abweichung abbrechen.
3. Das ZIP in den neuen Ordner **D:\Roundup-Plus\Corpus-Manager-2.4.6g** entpacken. Start.cmd und src liegen nebeneinander. Python 3.13 mit Tcl/Tk, SQLite und Launcher bleibt Voraussetzung. Keine Dateien in der früheren Installation ersetzen.
4. Über Start.cmd → **Sicherung wiederherstellen** den Sicherungsordner mit corpus.sqlite3 wählen. Einen neuen leeren lokalen Zielordner außerhalb von Git und Cloud-Synchronisation wählen, etwa D:\Roundup-Plus\Corpus-Test-246g. Die Wiederherstellung verifiziert die Original-Hashes und kopiert die Datenbank. Frühere Exporte und Sicherungen bleiben separat erhalten.
5. Nur die Kopie öffnen. 2.4.6f und g verwenden Schema 2. Keine Strukturmigration. Die Analyse ersetzt veraltete Merkmale blockweise, Abbruch und Fortsetzung sind möglich. Bei älterem Schema 1 erfolgt vor der transaktionalen Migration auf 2 eine geprüfte SQLite-Sicherung. Keine parallelen Schreibzugriffe.
6. Zählstände, 50 Bestätigungen, 147 offene Fälle, Kategorien, Postfächer, Quellen, Tags und Notizen vergleichen. Bei Abweichung schließen und die Sicherung in einen weiteren leeren Ordner zurückspielen. Alte und neue Datenbanken niemals zusammenkopieren. Die frühere Installation und der ursprüngliche Arbeitsordner bleiben für die Rückkehr verfügbar. Spätere Änderungen der Kopie fehlen im alten Stand.
7. Erst nach Freigabe die geprüfte Arbeitskopie als künftigen Arbeitsordner verwenden. Reservierte externe Validierung weiterhin außerhalb lassen. [Gruppenprüfung starten](corpus-manager-automation.md).
