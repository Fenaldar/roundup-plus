# Automatische Aufbereitung · 2.4.6h

## Auffälligkeiten analysieren

In **Aufbereitung** die Analyse beenden lassen. **Diagnose g / h** vergleicht alle offenen Entwicklungsnachrichten, unabhängig vom aktuellen Filter. Der Vergleich schreibt keine Entscheidungen und zählt vorgemerkte Sichtungen noch zum Plan. g kannte nur eine Warnliste. Die g-Typen sind nachträglich zugeordnet. Die beiden Spalten enthalten dieselben Nachrichten, Referenzentscheidungen, Teilungen und Stichprobenstufen.

1. Zuerst **Auffällige Nachrichten**, **Sichtungen gesamt** und die Sicherheitsfälle vergleichen. Auch unauffällige Nachrichten können Informationen oder fehlende Referenzen melden. Eine Nachricht zählt je Code und je Typ nur einmal. Die Anzahl der Meldungen kann die Nachrichtenzahl übersteigen.
2. Unter **Ursache** die Codes und Häufigkeiten lesen. **Sperre** verhindert die Gruppenprüfung, **Einzige Sperre** zählt Nachrichten mit genau diesem einen sperrenden Code. Eine fehlende passende Gruppe kann trotzdem eine Einzelprüfung erfordern. **Sichtungen mit Ursache** umfasst auch ausgewählte Gruppenvertreter. Die Zahlen überlappen sich und messen keine kausale Zeitersparnis.
3. Im Auswahlfeld einen Code wählen und **Nachrichten filtern** drücken. Die passive Vorschau zeigt die einzelnen Gründe. Vor einer Gruppenprüfung mit **Alle anzeigen** zur vollständigen Ansicht zurückkehren. Die Zeilen für Änderungen und Kombinationen stehen am Ende der Diagnose.
4. Über **Markdown** oder **CSV** unter einem neuen Dateinamen lokal außerhalb von Git speichern. CSV verwendet UTF-8 und Semikolon. Beide Berichte enthalten feste Begriffe und Zähler. Kleine Fallzahlen können dennoch Rückschlüsse erlauben. Die übrigen Exporte und die Prüfhistorie sind vertraulich.

[Ursachencodes, Grenzen und Messwerte](phase-2.4.6h.md)

## Erste Arbeitsrunde

1. **Sichern** und den Sicherungsordner festhalten. Nur freigegebene EML oder ZIP importieren. Bei **+ Dateien** oder **+ Ordner** Postfach und Ursprungsordner erfassen. Die Auswahl **Automatisch analysieren** wird lokal gespeichert. Keine Filterausgaben als Importklasse übernehmen. Importhinweise bleiben vorläufig.
2. **Aufbereitung** öffnen. Bei deaktivierter Importanalyse startet die Auswertung hier. Abbruch während des Imports verwirft dessen Transaktion. Nach abgeschlossenem Import bleiben die Nachrichten erhalten. **Analysieren / fortsetzen** ergänzt fehlende Merkmale in Blöcken zu 32 und berechnet die Vorschläge neu. Beim Schließen der Anwendung verfallen die Vorschläge.
3. **Bestände aufteilen**, bevor Referenzen herangezogen werden. Im Eingang gibt es nur neutrale Gruppierung und Themenhinweise. Keine produktiven Filter laden. Erst in Entwicklung werden bestätigte Beispiele verglichen.
4. Eine Zeile oben auswählen. Unten links stehen Mitglieder nach Datum, rechts die Begründung und passive Vorschau. Die Spalten lassen sich mit der horizontalen Leiste erreichen. Auf die vollständige Adresse, abweichende Linkziele, Kontodaten und Anhangsnamen achten. Mehrere frühe, mittlere und späte Exemplare öffnen. Auch auf Unterschiede zwischen zusammengehörigen Gruppen achten.
5. **Gruppen gemeinsam prüfen** wählen. Über **Nächste Gruppe prüfen** die älteste, neueste und weitere ausgewählte Nachrichten nacheinander lesen. Auch ohne Referenz ist das möglich. Im Beispiel stammen 15 Rechnungsbelege von zwei Mitarbeitern.

![Synthetische Arbeitsliste](gruppen-246g.png)

6. Die Kategorie bei Bedarf pro Beispiel korrigieren. Jeweils Legitim, Spam, Phishing oder Unklar wählen, dann **Nächste / Abschließen**. Ein Widerspruch oder Unklar sperrt die Vorlagen zur Nachprüfung. **Aus Gruppe entfernen** trennt den aktuellen Fall. **Abweichung melden** sperrt die betroffenen Muster. **Zurückstellen** verschiebt die Gruppe bis zum Fortsetzen. Bei Fehlern vor der Bestätigung neu analysieren und gegebenenfalls einzeln korrigieren.

![Prüfung einer synthetischen Rechnung](assistent-246g.png)

7. In der Zusammenfassung die einheitliche Klasse, Kategorie und den Entwicklungsbestand kontrollieren. Ja merkt die Gruppe vor, Nein führt zur Auswahl zum Aufteilen, Abbrechen stellt zurück. **Weiter** startet automatisch die nächste sichtbare Gruppe. Vormerkungen sind flüchtig. Bei veränderter Gruppenzusammensetzung oder Stichprobe erneut sichten. Vor dem Schließen bestätigen.
8. **Geprüfte bestätigen** fasst die vorgemerkten Gruppen zusammen. Für eine Teilmenge zuerst **Bereit zur Bestätigung** wählen, dann die gewünschten Gruppen mit Strg markieren. Die gemeinsame Klasse ergibt sich aus den Einzelentscheidungen. Unterschiedliche Klassen sind in der Verteilung separat sichtbar. Jede Gruppe behält ihre Kategorie und jedes Mitglied sein Postfach. Erst das abschließende Ja schreibt die Entscheidungen.

9. **Rückgängig** nimmt die letzte fachliche Änderung der Sitzung zurück. Bis zu 30 Schritte bleiben verfügbar, bis Import oder Einfrieren die Liste leert. Unter **Export → Prüfungen** ist der dauerhafte Änderungsverlauf abrufbar. Die Herkunft „Sammelbestätigung“ belegt keine Einzelprüfung.
10. Konflikte, Abweichungen und technische Ausfälle separat bearbeiten. Einzelne fehlerhafte Nachrichten können unter Nachrichten → Bearbeiten ausgeschlossen werden. Ein nicht lesbares Original bleibt vom Benchmark ausgeschlossen. Vor Export die Übersicht und Überschneidungen prüfen.

## Trennung und Ziele

Der Assistent zeigt vor dem Schreiben die Anzahl je Ziel. Er bearbeitet nur den Eingang. Gleiche SHA-256 sind bereits eine einzige Nachricht. Verbunden werden die erste Thread-Referenz, Kampagnenmuster, gleichartiger längerer Text und normalisierte Betreffmuster derselben Domain, auch über Zwischenglieder. Bestehende Zuweisungen haben Vorrang. Unvereinbare Gruppen bleiben im Eingang. Nach Abbruch des Zuordnungsdialogs sind sie separat einsehbar. Die Trennung bleibt für die Lernberechtigung auch nach Rückgängig verbindlich. Daher den Plan vor der Übernahme prüfen.

- **Nur Entwicklung** oder **Nur Validierung** weist alle kompatiblen Eingänge zu. Bei gesperrter Validierung steht nur Entwicklung zur Verfügung.
- **Gruppenerhaltend** nähert den angegebenen Entwicklungsanteil über ganze Komponenten an. **Ausgewogen** berücksichtigt zusätzlich Postfach und vorhandene oder neutral geschätzte Hauptkategorie. Die Reihenfolge folgt Gruppengröße und SHA-256. Der Algorithmus berücksichtigt bestehende Belegungen, optimiert lokal und garantiert keine exakten Quoten.
- **Stichtag** legt ältere Nachrichten in die Entwicklung, ab dem eingegebenen Datum in die Validierung. Maßgeblich ist der Kalendertag der Nachricht. Ungültige und grenzüberschreitende Gruppen bleiben offen.

Die Zielwerte im Dashboard gelten für bestätigte legitime Fälle, anfangs je 1.000. Die Aufteilung arbeitet vor der fachlichen Bestätigung und kann diese Zielwerte daher nur vorbereiten. Unter Nachrichten → Überschneidungen verbleibende Gemeinsamkeiten prüfen. Eine geänderte Referenzkette, abweichende Schreibweisen oder andere Domains können Verbindungen verdecken. Wiederverwendete Standardsätze können unabhängige Fälle verbinden. Bereits zerrissene Gruppen werden nicht automatisch umgehängt. Solche Entwicklungsbeispiele bleiben beim erkannten Konflikt vom Lernen ausgeschlossen.

**Expertenansicht → Validierung** in der Warteschlange öffnet eine eigene Sichtung ohne vorgestellte Klasse und Kategorie. Je Nachricht die Quelle kontrollieren, Klasse und Kategorie selbst wählen und fachlichen Grund eintragen. Keine Roundup-Ergebnisse oder vorausgewerteten Ordnernamen als Entscheidungsgrund nutzen. Die Anwendung ruft Roundup nicht auf. Originalinhalte oder selbst vergebene Dateinamen können Hinweise enthalten. Vorab eine fachlich neutrale Quelle wählen. Nur bestätigte Fälle getrennt exportieren. Vor dem Einfrieren sichern. Reservierte externe Bestände weiterhin außerhalb des Arbeitsordners lassen.

## Was die Vorschläge bedeuten

Die Kategorie gewichtet Betreff, Position, Dateinamen und die ersten 8.192 Textzeichen. Mehrdeutige Spitzenwerte führen zur Prüfung. Ohne eindeutigen Typ erscheint Sonstiges. Bei passenden Referenzen zählt die bestätigte Kategorie. „Rechnung“ oder eine bekannte Adresse allein kann keine legitime Sammelbestätigung auslösen.

Die Vorlagenansicht vergleicht Adresse, Anzeigename, normalisierten Betreff und Text, MIME-Typen und Tiefen, Anhangsnamen und Linkhosts. Sie trennt Bestand, Postfach, Ordner, Teilgruppen und Prüfzustand. Ziffernfolgen, Beträge, Datums- und viele alphanumerische Vorgangsnummern werden vereinheitlicht. Ein Fingerabdruck der Vorlage ist kein Dublettennachweis. **Filter → Gruppierung** erlaubt breitere Vergleiche nach Adresse, Domain, Betreff, Unterhaltung, Text, MIME/Anhängen oder Linkdomains. Diese Ansichten erlauben nur die Einzelprüfung. In der Vorlagenansicht nach Gruppenkennung, Klasse, Postfach, Kategorie, Status und Datum eingrenzen. Für die Sammelbestätigung zusätzliche Filter aufheben.

| Stufe | Folgerung |
|---|---|
| Hoch | Mindestens drei übereinstimmende Referenztage ohne erkannte Abweichung. Mindestens zwei passende offene Mitglieder ergeben eine plausible Gruppe. |
| Mittel | Ein oder zwei passende Referenztage unterstützen die Prüfung. |
| Niedrig | Keine tragfähige Referenz, technische Lücke oder Warnsignal. Auch deutliche Spam- oder Phishingbegriffe bleiben Hinweise. |
| Widersprüchlich | Abweichende Belege, Klassen oder Importkonflikt. Fachlich klären. |

Kein Wert ist eine Wahrscheinlichkeit. Auch eine perfekte Kopie einer Vorlage kann gefälscht sein. Normalisierte Ziffern können relevante Änderungen verbergen. Bei Anhängen werden Typen und ausgewählte Dateisignaturen geprüft. Eine Inhaltsprüfung findet nicht statt. Die Liste der Warnsignale ist unvollständig.

**Aufteilen** trennt die unten markierten Mitglieder gemeinsam ab. **Aus Gruppe nehmen** trennt ein Mitglied. **Zurückstellen** und **Fortsetzen** ändern die Warteschlange für oben ausgewählte Gruppen. **Vorschlag ändern** setzt bis zur Neuanalyse eine abweichende Vorgabe für die Einzelprüfung. Diese Gruppe ist in dieser Ansicht für Sammelbestätigung gesperrt. Gruppenteilungen und Regeländerungen sind keine rückgängig machbaren fachlichen Entscheidungen.

## Stichproben und Regeln

Die Stichprobe bezieht sich auf die aktuell sichtbaren Fälle außerhalb der Validierung. Einen Startwert für wiederholbare Auswahl bei gleichem Bestand eingeben oder leer lassen. Anzahl insgesamt oder je Gruppe, Kategorie bzw. Postfach wählen. „Ausreißer“ beschränkt die Auswahl auf Warnungen und Widersprüche. Fehlerfreie Stichproben beweisen keine Fehlerfreiheit.

**Fehler melden** bei einem markierten Beispiel sperrt dieselbe Vorlage auch über Teilgruppen hinweg. Die Neuauswertung stuft das Vertrauen herab. Bestätigte Fälle bleiben erhalten und müssen unter „Bestätigt“ gezielt kontrolliert und gegebenenfalls korrigiert werden. Vor Export erledigen. Unter **Vorschlagsregeln** die Einzelbelege, Unterstützung der häufigsten Entscheidung, Abweichungen, Berechnungszeit in UTC und Status vergleichen. Aktivieren, deaktivieren oder löschen betrifft nur lokale Vorlagen. **Neu berechnen** respektiert Sperren. **Zurücksetzen** entfernt alle aktuellen Regeln. **Gelöschte neu ableiten** gibt gelöschte Muster wieder frei. Die bestätigten Nachrichten bleiben als Quelle erhalten. Keine Übernahme in Produktionsfilter.

## Prüfplan und Aufwand

**Prüfplan …** speichert sechs durch Komma getrennte Werte. Für 1, 2, 3–5, 6–15, 16–50 und 51–100 Mitglieder gelten mindestens 1, 1, 2, 3, 4 und 5 Sichtungen. Bis zur Obergrenze jeder Stufe erhöhen. Oberhalb von 100 kommt pro angefangenen weiteren 100 ein Beispiel hinzu. Die Auswahl beginnt beim ältesten Fall, danach folgen der neueste, ein häufiges Muster und weitere Varianten nach Adresse, Betreff, Aufbau, Linksignatur und Monat mit reproduzierbarer SHA-basierter Reihenfolge. In Unternehmensgruppen mindestens eine Sichtung je Adresse. Verschiedene Linkziele und MIME-Strukturen trennt häufig bereits die Vorprüfung. Die Werte sind Bedienvorschläge ohne statistische Fehlergarantie.

Nur bei sicher zugeordneten Firmendomains den exakten ASCII-Domainnamen ohne @ eintragen, mehrere mit Komma trennen. Standardmäßig bleibt jede Adresse separat. Die lokale Public Suffix List berücksichtigt private Endungen, Wildcards und Ausnahmen. Auch bei gemeinsamer registrierbarer Domain bleiben unterschiedliche Subdomains getrennt. Bekannte Plattformen sind gesperrt. Die Liste der Plattformen kann nie vollständig sein. Keine Versanddienste oder öffentlichen Maildienste freigeben. Eine Freigabe ist kein Identitätsnachweis und ändert keine Klassenregel.

Die Arbeitsliste zeigt alle Bestände. Die fünf Arbeitsbereiche beziehen sich auf Entwicklung. Unter Expertenansicht sind die früheren Filter einschließlich „Plausible Gruppen“ verfügbar. Die Werte in „Belege“ zählen passende Tage zur Orientierung. Für eine fachliche Empfehlung gelten strengere Kriterien. Merkmale, Referenzstand und Warnungen in der Einzelvorschau kontrollieren.

Geplante Sichtungen = Stichproben plus alle übrigen offenen Einzelfälle einschließlich ausgelagerter Auffälligkeiten und zurückgestellter Fälle, abzüglich schon vorgemerkter Sichtungen. Die abdeckbare Restmenge ist eine Prognose. „Nur gesammelt“ zählt aktuell durch die neue Gruppenprüfung übernommene Fälle. Erst bei Abschluss wird die Einsparung nach diesem Verfahren ausgewiesen. Zusätzliche freiwillige Lesevorgänge oder Wiederholungen werden nicht erfasst. Die Aktionszahl zählt historische Bestätigungen auch nach Rücknahme. Bei mehreren Arbeitsrunden die Prüfhistorie exportieren und den jeweiligen Ausgangsbestand abgrenzen.
