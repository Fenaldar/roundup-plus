# Blacklist-Analyse für den Entwicklungsbestand

Dieser Offline-Modus ist ein Experiment. Jede Sperre benötigt eine fachliche Einzelfallentscheidung. Auch null beobachtete Fehlalarme belegen keine Unbedenklichkeit. [Sicherheit und PSL](blacklist-safety.md) · [Ablauf auf ALL-INKL](all-inkl-245.md)

## Aufruf

```text
php83 sources/benchmark.php --analyze-blacklist --development
  [--labels FILE.labels] [--protected FILE.list] [--thresholds 2,3,5,10]
  [--strategy nine] [--brand-dir DIRECTORY] [--private]
  [--variants baseline,existing-extra,address-only,exact-only,tree-only,conservative,extended,selected]
  [--selected FILE.list] CONFIG_DIR A,C SPAM NEW_OUTPUT [LEGITIMATE|-] [extra.list]
```

Optionen nach `--development` jeweils höchstens einmal vor den Positionsargumenten angeben. Ohne `--variants` wird nur die geladene Baseline gemessen. Sie ist immer Referenz. Die Zusatzliste im Konfigurationsverzeichnis wird bei Angabe auf Überschneidungen geprüft. Nur `existing-extra` fügt sie im Speicher zur Baseline hinzu. Jede weitere Variante wird getrennt zur Baseline addiert. Keine Kaskade. Alle Postfächer eines Laufs erhalten dieselben Ergänzungen. Eine deaktivierte zentrale Sperrstufe bleibt deaktiviert.

Als SPAM und optional LEGITIMATE jeweils ein explizites Verzeichnis mit flachen EML-Dateien oder ZIPs oder eine einzelne ZIP angeben. Kein rekursives Durchsuchen und kein Mischen der Formate im selben Ordner. Bytegleiche Nachrichten zählen nur einmal über beide Bestände. Die optionale Labels-Datei enthält pro Zeile SHA-256 der vollständigen EML, Leerzeichen und `spam` oder `legitimate`. Unbekannte Hashes, widersprüchliche Labels oder widersprüchliche Bestände ohne Auflösung führen zum Abbruch. `dataset` steht für die vorläufige Zuordnung aus der Quelle, `manual` für ein explizites Label. Beide haben dieselbe Wirkung für die Messung. Legitime Fälle beider Kategorien schützen vor Vorschlägen.

Ein Lauf verwendet genau eine Markenstrategie. `nine` nutzt die unveränderte Engine mit den tatsächlich konfigurierten Marken. Für `all`, `word`, `context` und `observe` gelten wie beim [Markenvergleich](phase-2.4.4c.md) die neun aktivierten Basismarken. `domains` und `aliases` verlangen dazu passende Änderungen in `--brand-dir`. Parser, Listen, Endungsregeln, Markenstrategie und Standardaktion sind innerhalb jedes direkten Vergleichs konstant. Bei Strategieänderungen können sich Kandidaten ändern. Nur Varianten mit identischen Fingerabdrücken direkt über Strategieserien vergleichen.

## Vom From zur Prüfpriorität

1. Nur der strikte SenderParser liefert die normalisierte Identität. Lokalteile behalten ihre Schreibweise. Diagnosefelder und eingeschränkte Marken-Rettungsversuche erzeugen keine Identität. Ungültige Fälle bleiben in den Entscheidungsquoten. Aus einer Adresse entstehen Adressstatistik, bei bekannter Grenze der exakte Host und jeder Teilbaum bis zur registrierbaren Domain. Die Zeilen enthalten auch ausgeschlossene Beobachtungen.
2. Spam-Häufigkeiten, verschiedene Adressen, Hosts, Subdomains, Archive, UTC-Tage und Kampagnen zählen jeweils eindeutige Beobachtungen im betroffenen Spam-Anteil. Ein Verzeichnis loser EML gilt als eine Quelle. Bei Dubletten zählt die erste Quelle in sortierter Lesereihenfolge für die Bewertung. Alle Vorkommen pro Quelle stehen in `distribution.csv`. Das Date-Feld muss einmalig und im Format Tag, englischer Monatsname, Jahr, hh:mm:ss und numerische Zone vorliegen, optional mit Wochentag. Sonst gilt NA. Absender können das Datum manipulieren.
3. Ein lokaler SHA-256 über die entfaltete, ASCII-kleingeschriebene Betreffstruktur gruppiert ähnliche Sendungen über Adressen und Domains hinweg. URLs, lange alphanumerische Token ab 12 Zeichen, Zahlen und Trennzeichen werden vereinfacht. Fehlende Betreffe fallen zusammen. Nur laufinterne IDs verlassen den Speicher. MIME-Kodierungen, Übersetzungen und wechselnde Texte können Gruppen trennen. Verschiedene Kampagnen können zusammenfallen. Tage und Archive liefern Zusatzhinweise, keinen Unabhängigkeitsnachweis. Ein einzelnes Muster bleibt auch nach zehn Sendungen unzureichend.
4. Eine neue Erkennung ist der Wechsel von inbox oder review zu spam. Für die isolierte Kandidatenwirkung genügt bei gültigem From und aktiver zentraler Stufe die bekannte Reihenfolge vor Marken und Freigaben. Die vollständigen Varianten durchlaufen nochmals die Engine. Jeder legitime Fall im Umfang zählt konservativ als potenzieller Fehlalarm. Die tatsächlich neuen Fehlalarme werden separat gemessen.
5. Die erste passende Kategorie gewinnt. Konflikt mit einer Freigabe, Marke oder legitimen Nachricht hat Vorrang vor Schutzstatus, dann folgt deaktivierte Zentralstufe. Ohne Spam oder mit nur einer Adresse für exact beziehungsweise nur einem Host für tree gilt unzureichend. Ohne Zusatzwirkung gilt abgedeckt. Unter zwei Spam-Nachrichten, unter zwei Mustern oder mit weniger als zwei zusätzlich betroffenen Adressen für exact bzw. Hosts für tree gilt ebenfalls unzureichend.
6. Verbleibende Fälle haben geringe Priorität. Mindestens drei Spam-Nachrichten und Wiederholung in mindestens zwei Quellen oder an mindestens zwei Tagen ergeben mittel. Hoch erfordert außerdem mindestens fünf Spam-Nachrichten, davon zwei manuell bestätigte, drei Muster und den Typ address oder exact. Keine versteckten Punkte oder weiteren Gewichtungen. Eine hohe Priorität bedeutet dringenden Prüfbedarf.
7. `candidate` vereinigt die zulässigen Fälle mindestens eines ausgewählten Postfachs. Die drei Typvarianten beschränken diesen Vorrat. `extended` wählt zuerst Adressen, dann Hosts, dann Bäume, innerhalb eines Typs tiefere vor flacheren und bei Gleichstand lexikografisch. Einträge ohne weiteren Gewinn entfallen. `conservative` verlangt zusätzlich mindestens drei Fälle und Wiederholung wie bei mittel und schließt Bäume aus. `selected` übernimmt nur eine nichtleere, explizit angegebene Teilmenge des aktuellen Vorrats. Eine bestehende Zusatzliste ist ein separater Vergleich und kein Teil der Baseline.
8. `threshold-comparison.csv` zeigt pro Postfach und Minimum die Zahl erreichter Umfänge, die Teilmenge mit mehreren Adressen und Archiven, die geeigneten Fälle sowie deren vereinigte zusätzliche Nachrichten. Bis zu 16 positive Schwellen von 1 bis 9999 sind möglich. Die Schwellen ändern weder die Prioritätsregeln noch die Listen.

## Auswertung

| Dateien | Lesart |
|---|---|
| observations, distribution, campaign-summary | Über Nachrichten-ID verknüpfen. Listenflags sind auch bei früherem Abbruch strukturelle Treffer. action und reason zeigen die wirkliche Entscheidung. |
| address-, domain-, tree-candidates | Eine Zeile pro Umfang und Postfach. spam und legitimate enthalten die jeweiligen manuellen Teilmengen. Der Umfang reicht von einer Adresse über alle Lokalteile eines Hosts bis zu allen Nachfahren. |
| whitelist-conflicts, protected-domains, blacklist-overlap, candidate-overlap | IDs für betroffene Regeln, Quelle und strukturelle Deckung bzw. gemeinsame Nachrichten. Auch Überschneidungen mit deaktivierten Listen prüfen. |
| blacklist-summary, comparison.md, incremental-detection | Erkennungsquote je Spam-Nenner und Fehlalarmquote je legitimem Nenner, NA bei leerer Basis. Zuerst entscheidende Sperrliste, Markenphishing, Spam-Standard nach alleiniger de-Freigabestufe oder sonstige Basiserkennung. In C besonders new_spam und new_false_positive prüfen. |
| decision-transitions, transition-matrix, variant-overlap, false-positives | Je Variantenpaar alle Nachrichten und je Bestand alle neun Aktionspaare einschließlich Nullzellen. Gleiche Aktion mit anderem Grund ist kein Zugewinn. Gemeinsame neue Treffer je Paar niemals addieren. |
| run-manifest.json, COMPLETE | Versionen, Bestände, Klassifikationsbasis, Prüfsummen und Abschluss. Nur abgeschlossene Läufe verwenden. |

Standardberichte enthalten keine konkreten Senderregeln. Nur `--private` ergänzt `private-review.csv` mit der Zuordnung beobachteter Umfänge inklusive Ausschlüssen sowie `candidate-blacklist.list` und die ausdrücklich ausgewählten neuen Varianten als JSON-Arrays. Nur eligible=1 gehört zum Vorrat. Eine leere Liste ist ein zulässiges Ergebnis. Sämtliche Dateien bleiben vertraulich.
