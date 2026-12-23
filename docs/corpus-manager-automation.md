# Automatische Aufbereitung · 2.4.6f

## Erste Arbeitsrunde

1. **Sichern** und den Sicherungsordner festhalten. Nur freigegebene EML oder ZIP importieren. Bei **+ Dateien** oder **+ Ordner** Postfach und Ursprungsordner erfassen. Die Auswahl **Automatisch analysieren** wird lokal gespeichert. Keine Filterausgaben als Importklasse übernehmen. Importhinweise bleiben vorläufig.
2. **Aufbereitung** öffnen. Bei deaktivierter Importanalyse startet die Auswertung hier. Abbruch während des Imports verwirft dessen Transaktion. Nach abgeschlossenem Import bleiben die Nachrichten erhalten. **Analysieren / fortsetzen** ergänzt fehlende Merkmale in Blöcken zu 32 und berechnet die Vorschläge neu. Beim Schließen der Anwendung verfallen die Vorschläge.
3. **Bestände aufteilen**, bevor Referenzen herangezogen werden. Im Eingang gibt es nur neutrale Gruppierung und Themenhinweise. Keine produktiven Filter laden. Erst in Entwicklung werden bestätigte Beispiele verglichen.
4. Eine Zeile oben auswählen. Unten links stehen Mitglieder nach Datum, rechts die Begründung und passive Vorschau. Die Spalten lassen sich mit der horizontalen Leiste erreichen. Auf die vollständige Adresse, abweichende Linkziele, Kontodaten und Anhangsnamen achten. Mehrere frühe, mittlere und späte Exemplare öffnen. Auch auf Unterschiede zwischen zusammengehörigen Gruppen achten.
5. Sind noch keine Belege vorhanden, unter **Unklar** mehrere typische Entwicklungsfälle derselben Vorlage über **Einzeln prüfen** mit Klasse und Kategorie bestätigen. Bei Unsicherheit „Unklar“ wählen. Vorläufige Klassen allein zählen nicht. Neue Einzelentscheidungen lösen eine Neuberechnung aus.
6. Über **Stichprobe** weitere Fälle prüfen. **Alle anzeigen** hebt die Auswahl auf. **Plausible auswählen** markiert alle passenden Gruppen des Bestands. Alternativ in der Warteschlange „Plausible Gruppen“ einzelne Zeilen mit Strg oder Umschalt markieren. **Gruppen bestätigen …** zeigt Umfang und Verteilung. Erst nach Zustimmung werden die vorgeschlagenen Klassen und Kategorien geschrieben.
7. **Rückgängig** nimmt die letzte fachliche Änderung der Sitzung zurück. Bis zu 30 Schritte bleiben verfügbar, bis Import oder Einfrieren die Liste leert. Unter **Export → Prüfungen** ist der dauerhafte Änderungsverlauf abrufbar. Die Herkunft „Sammelbestätigung“ belegt keine Einzelprüfung.
8. Konflikte, Abweichungen und technische Ausfälle separat bearbeiten. Einzelne fehlerhafte Nachrichten können unter Nachrichten → Bearbeiten ausgeschlossen werden. Ein nicht lesbares Original bleibt vom Benchmark ausgeschlossen. Vor Export die Übersicht und Überschneidungen prüfen.

## Trennung und Ziele

Der Assistent zeigt vor dem Schreiben die Anzahl je Ziel. Er bearbeitet nur den Eingang. Gleiche SHA-256 sind bereits eine einzige Nachricht. Verbunden werden die erste Thread-Referenz, Kampagnenmuster, gleichartiger längerer Text und normalisierte Betreffmuster derselben Domain, auch über Zwischenglieder. Bestehende Zuweisungen haben Vorrang. Unvereinbare Gruppen bleiben im Eingang. Nach Abbruch des Zuordnungsdialogs sind sie separat einsehbar. Die Trennung bleibt für die Lernberechtigung auch nach Rückgängig verbindlich. Daher den Plan vor der Übernahme prüfen.

- **Nur Entwicklung** oder **Nur Validierung** weist alle kompatiblen Eingänge zu. Bei gesperrter Validierung steht nur Entwicklung zur Verfügung.
- **Gruppenerhaltend** nähert den angegebenen Entwicklungsanteil über ganze Komponenten an. **Ausgewogen** berücksichtigt zusätzlich Postfach und vorhandene oder neutral geschätzte Hauptkategorie. Die Reihenfolge folgt Gruppengröße und SHA-256. Der Algorithmus berücksichtigt bestehende Belegungen, optimiert lokal und garantiert keine exakten Quoten.
- **Stichtag** legt ältere Nachrichten in die Entwicklung, ab dem eingegebenen Datum in die Validierung. Maßgeblich ist der Kalendertag der Nachricht. Ungültige und grenzüberschreitende Gruppen bleiben offen.

Die Zielwerte im Dashboard gelten für bestätigte legitime Fälle, anfangs je 1.000. Die Aufteilung arbeitet vor der fachlichen Bestätigung und kann diese Zielwerte daher nur vorbereiten. Unter Nachrichten → Überschneidungen verbleibende Gemeinsamkeiten prüfen. Eine geänderte Referenzkette, abweichende Schreibweisen oder andere Domains können Verbindungen verdecken. Wiederverwendete Standardsätze können unabhängige Fälle verbinden. Bereits zerrissene Gruppen werden nicht automatisch umgehängt. Solche Entwicklungsbeispiele bleiben beim erkannten Konflikt vom Lernen ausgeschlossen.

**Validierung** in der Warteschlange öffnet eine eigene Sichtung ohne vorgestellte Klasse und Kategorie. Je Nachricht die Quelle kontrollieren, Klasse und Kategorie selbst wählen und fachlichen Grund eintragen. Keine Roundup-Ergebnisse oder vorausgewerteten Ordnernamen als Entscheidungsgrund nutzen. Die Anwendung ruft Roundup nicht auf. Originalinhalte oder selbst vergebene Dateinamen können Hinweise enthalten. Vorab eine fachlich neutrale Quelle wählen. Nur bestätigte Fälle getrennt exportieren. Vor dem Einfrieren sichern. Reservierte externe Bestände weiterhin außerhalb des Arbeitsordners lassen.

## Was die Vorschläge bedeuten

Die Kategorie folgt gewichteten Begriffen im Betreff und den ersten 8.192 Textzeichen. Mehrdeutige Spitzenwerte führen zur Prüfung. Ohne eindeutigen Typ erscheint Sonstiges. Bei passenden Referenzen zählt die bestätigte Kategorie. „Rechnung“ oder eine bekannte Adresse allein kann keine legitime Sammelbestätigung auslösen.

Die Vorlagenansicht vergleicht Adresse, Anzeigename, normalisierten Betreff und Text, MIME-Typen und Tiefen, Anhangsnamen und Linkhosts. Sie trennt Bestand, Postfach, Ordner, Teilgruppen und Prüfzustand. Ziffernfolgen, Beträge, Datums- und viele alphanumerische Vorgangsnummern werden vereinheitlicht. Ein Fingerabdruck der Vorlage ist kein Dublettennachweis. **Filter → Gruppierung** erlaubt breitere Vergleiche nach Adresse, Domain, Betreff, Unterhaltung, Text, MIME/Anhängen oder Linkdomains. Diese Ansichten erlauben nur die Einzelprüfung. In der Vorlagenansicht nach Gruppenkennung, Klasse, Postfach, Kategorie, Status und Datum eingrenzen. Für die Sammelbestätigung zusätzliche Filter aufheben.

| Stufe | Folgerung |
|---|---|
| Hoch | Mindestens drei übereinstimmende manuelle Entwicklungsbelege ohne erkannte Abweichung. Mindestens zwei passende offene Mitglieder ergeben eine plausible Gruppe. |
| Mittel | Ein oder zwei passende Belege. Einzeln prüfen. |
| Niedrig | Keine tragfähige Referenz, technische Lücke oder Warnsignal. Auch deutliche Spam- oder Phishingbegriffe bleiben Hinweise. |
| Widersprüchlich | Abweichende Belege, Klassen oder Importkonflikt. Fachlich klären. |

Kein Wert ist eine Wahrscheinlichkeit. Auch eine perfekte Kopie einer Vorlage kann gefälscht sein. Normalisierte Ziffern können relevante Änderungen verbergen. Anhangsinhalte werden nicht verglichen. Die Liste der Warnsignale ist unvollständig.

**Aufteilen** trennt die unten markierten Mitglieder gemeinsam ab. **Aus Gruppe nehmen** trennt ein Mitglied. **Zurückstellen** und **Fortsetzen** ändern die Warteschlange für oben ausgewählte Gruppen. **Vorschlag ändern** setzt bis zur Neuanalyse eine abweichende Vorgabe für die Einzelprüfung. Diese Gruppe ist in dieser Ansicht für Sammelbestätigung gesperrt. Gruppenteilungen und Regeländerungen sind keine rückgängig machbaren fachlichen Entscheidungen.

## Stichproben und Regeln

Die Stichprobe bezieht sich auf die aktuell sichtbaren Fälle außerhalb der Validierung. Einen Startwert für wiederholbare Auswahl bei gleichem Bestand eingeben oder leer lassen. Anzahl insgesamt oder je Gruppe, Kategorie bzw. Postfach wählen. „Ausreißer“ beschränkt die Auswahl auf Warnungen und Widersprüche. Fehlerfreie Stichproben beweisen keine Fehlerfreiheit.

**Fehler melden** bei einem markierten Beispiel sperrt dieselbe Vorlage auch über Teilgruppen hinweg. Die Neuauswertung stuft das Vertrauen herab. Bestätigte Fälle bleiben erhalten und müssen unter „Bestätigt“ gezielt kontrolliert und gegebenenfalls korrigiert werden. Vor Export erledigen. Unter **Vorschlagsregeln** die Einzelbelege, Unterstützung der häufigsten Entscheidung, Abweichungen, Berechnungszeit in UTC und Status vergleichen. Aktivieren, deaktivieren oder löschen betrifft nur lokale Vorlagen. **Neu berechnen** respektiert Sperren. **Zurücksetzen** entfernt alle aktuellen Regeln. **Gelöschte neu ableiten** gibt gelöschte Muster wieder frei. Die bestätigten Nachrichten bleiben als Quelle erhalten. Keine Übernahme in Produktionsfilter.
