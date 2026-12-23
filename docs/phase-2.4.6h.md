# Phase 2.4.6h · Lokale Ursachendiagnose

Die Aufbereitung trennt Sicherheitswarnungen, Gruppeneignung, technische Informationen, Referenzstatus und Kategorie. Basis ist e654d35. PHP-Filter, Nachrichtenformat, Originale, Prüfhistorie, Entwicklung und reservierte Validierung bleiben getrennt und unverändert. Kein Postfachzugriff, kein Versand, kein Release.

## Befund am bisherigen Quellcode

- Die passive Vorschau aus e begrenzt Text, Links und MIME-Tiefe. Sie übergab an patterns.features nur Dateiname und Typ, Host-Fingerabdruck und die geordnete MIME-Struktur. CID-Kontext und Dateisignaturen fehlten im Vergleich.
- Die Aufbereitung aus f und g behandelte ungleiche Rücklaufdomains, nicht gelistete Dateitypen und gleich gewichtete Spitzenkategorien im selben risk-Feld. Ein anderer lokaler Teil allein löste bereits in g keine Warnung aus. preparation.analyze sperrte auch bekannte Adressen mit neuem Muster.
- review.assess bestimmte je Familie eine Mehrheitskombination aus Layout und Hosts. Bei Gleichstand wich jedes Muster ab. Ein gemeinsamer Wortkern mit 72-Prozent-Schwelle benachteiligte abweichende Vorlagen. Die Stichprobenplanung setzte alle Warnfälle einzeln an.
- preparation.analyze setzte die Warnungen vor den Begründungstext. review.assess stellte sie nochmals vor diese gesamte Zeichenkette. dict.fromkeys verglich eine einzelne Meldung mit dem zusammengesetzten Text und konnte sie dort nicht entfernen. Der Effekt betraf die Anzeige. Eine Nachricht bekam dadurch keine zusätzlichen Sichtungen. Zwei unterschiedliche Reply-To-Regeln konnten außerdem denselben Sachverhalt melden. h führt sie unter REPLY zusammen und rendert jeden Code einmal in findings.finalize.

## Auswertung

Die g-Merkmale bleiben für Vergleiche und bestehende Regelschlüssel erhalten. h liest Dateitypen, CIDs, sichtbare Linkziele und ausgewählte Dateianfänge passiv. Für eine Rücklaufadresse wird zuerst die konkrete Adresse, dann die IDNA-Domain und anschließend die registrierbare Domain laut lokaler PSL mit privaten Suffixen verglichen. Identische Adressen erzeugen keinen Hinweis. Dienstnamen und Ähnlichkeit sind Heuristiken. Auch gleiche Domains, Authentifizierungsheader und PDF-Signaturen belegen keine Echtheit.

Der vollständige verfügbare Vorschautext wird vor der Gruppennormalisierung auf Änderungen, Zahlungsdruck und Anmeldedaten untersucht. Ausgewählte beschriftete Felder werden als Hash mit manuellen legitimen Referenzen verglichen. Explizite Änderungen von Kundendaten lösen eine Prüfung aus. Für bloße Nummernwechsel zählt zusätzlich eine wiederholte Vergleichsnummer in der Serie. Betrag, Lastschrift und gewöhnliche Fristen sind keine Zahlungsumleitung. Ein Portalkontext bildet eine eigene Variante.

Betreffbegriffe erhalten fünf Punkte, am Anfang drei weitere, Dateinamen zwei und Texttreffer bis zu drei. Ergänzend gelten die Belegindizien aus g. Die gewichtete Spitze entscheidet. Bei Gleichstand oder fehlender Zuordnung ist keine Sammelbestätigung möglich. Auch ohne Referenz ist eine Gruppe nach Sichtung ihrer Stichprobe möglich. Gruppenentscheidungen erzeugen keine neuen Lernbelege.

Für den Vergleich werden variable Nummern, Datumsangaben, Domainlisten im Betreff und Dateinamenbestandteile vereinheitlicht. Aus dem Wortvergleich entfallen URLs, erkannte Grußformeln und ausgewählte Hinweiszeilen. Zielhosts, Schema, Port, Rücklaufdomain, Dokumente, MIME-Alternativen und Zahlungsfelder bleiben getrennt. Nachrichten werden in SHA-Reihenfolge mit festen Ankern verglichen, mindestens 72 % Schnittmenge zur Vereinigung der Wörter. Nach 64 Ankern bleiben weitere unpassende Fälle einzeln. Die transitive Trennung verwandter Nachrichten zwischen Entwicklung und Validierung bleibt davon unberührt.

## Bedienung und Zählweise

[Parallel installieren und wiederherstellen](corpus-manager-update.md) und [Diagnose g / h bedienen](corpus-manager-automation.md). Der Vergleich liest denselben offenen Entwicklungsstand über preparation.evaluate, ohne Schreibzugriff auf Entscheidungen oder Caches. g hatte keine Schweregrade. Für dessen Spalte ordnet diagnosis.old_findings die flachen Warnungen rückblickend Typen zu. Unter anderem zählt ein abweichender Rücklauf dort zur Sicherheit, die kombinierte Strukturwarnung zur Technik. Die Zuordnung alter Sammelgründe zu einzelnen neuen Gründen ist eine Annäherung. Der Vergleich benutzt den aktuellen Parser und keine zweite ausführbare Installation.

Die Meldungszahl zählt Paare aus Nachricht und Code. Der Prüfplan zählt Stichproben plus übrige Einzelprüfungen. Sicherheitsfälle und technische Fehler sind für Gruppen gesperrt. Informationen und fehlende Referenzen allein sperren keine Gruppe. Einige Gruppenabweichungen trennen Varianten. Die Spalte „Auffällige Nachrichten“ folgt dem Arbeitsbereich Auffälligkeiten. Zurückstellungen, einzelne Vorlagen und sehr kleine Gruppen können zusätzliche Sichtungen erfordern.

## Synthetische Messung unter Windows mit CPython 3.13.2

| Korpus | Offen | Auffällig g → h | Gruppen g → h | Stichprobe g → h | Sichtungen g → h | Reduktion g → h |
|---|---:|---:|---:|---:|---:|---:|
| practice.py, 197 | 147 | 10 → 9 | 11 → 11 | 31 → 31 | 42 → 42 | 71,43 → 71,43 % |
| test_findings.py, 197 | 147 | 147 → 0 | 0 → 5 | 0 → 20 | 147 → 20 | 0 → 86,39 % |
| checkset.py, unabhängige 71 | 71 | 5 → 5 | 5 → 5 | 17 → 17 | 22 → 22 | 69,01 → 69,01 % |
| trial.py, 3.763 | 3.619 | 380 → 409 | 47 → 57 | 235 → 250 | 672 → 659 | 81,43 → 81,79 % |
| trial.py, 10.000 | 9.712 | 1.053 → 1.106 | 94 → 127 | 488 → 535 | 1.681 → 1.641 | 82,69 → 83,10 % |

Die beiden 197er-Bestände enthalten jeweils 50 bestätigte Nachrichten. Der neue Serienversuch kombiniert fünf regelmäßig wiederkehrende Absender mit Bounce-Subdomains, variablen Bildnamen, PDF-Kandidaten, Tracking und Geschäftshinweisen. Er enthält ausschließlich gewöhnliche Serien. Die technischen Sperren entfallen dort vollständig, die Informationsmeldungen nehmen zu. Der Versuch ist keine Prognose für einen privaten Korpus. Beim bisherigen Versuch bleibt die zusätzliche HTML-Alternative separat und als MIME-Abweichung sichtbar. Das Testorakel verlangt dafür eine erkannte, isolierte Variante. Alle anderen präparierten Risiken bleiben gesperrt. Das Ausreißer-Orakel prüft nun auch den neuen Kontakt mit fremdem Linkhost.

Die großen Versuche markieren mehr Fälle, unter anderem neue Kontakte mit externen Links. Wiederkehrende alternative Betreffmuster können eigene Gruppen bilden. Im Holdout verfehlen kleine Serien mit fünf fremden Antwortadressen das Ziel von 70 %. Keine menschliche Arbeitszeit gemessen. Die Skripte für practice und checkset simulierten die Entscheidungen ohne Fehlzuordnungen. desktop_trial.py führte elf Gruppen mit 31 Sichtungen aus. scale.py verglich alle 3.763 Originale in neun Archiven bytegenau. Windows meldete 38 bestandene Tests, keinen Fehler und einen Linux-spezifischen PHP-Test ohne Ausführung.

Zum Wiederholen im Werkzeugordner Python 3.13 mit -B und -m unittest discover -s tests -v ausführen. Die genannten Skripte liegen unter tests. Für die großen Windows-Läufe wird das Tk-Fenster ohne Bildschirmaufnahme ausgeblendet. Die vorhandenen Workflows prüfen Windows, Linux und die separaten PHP-Tests.

## Grenzen

Reguläre Ausdrücke erkennen nur ausgewählte deutsche und englische Formulierungen und Verneinungen. Der Feldvergleich ersetzt keinen vollständigen semantischen Textvergleich. Drittanbieterlisten, IDN-Ähnlichkeit, Umleitungen und Dateisignaturen sind unvollständig. Keine Entschlüsselung, kein Archivzugriff, keine Analyse von Text in Bildern oder PDF-Seiten. Abweichende Inhalte trotz plausibler Dateisignatur sind möglich. Eine manipulierte Nachricht kann einer legitimen Vorlage ähneln. Auffällige Zahlungen unabhängig verifizieren. Bei ungeeigneter Stichprobe aufteilen und einzeln prüfen. Die lokale Datenbank und Sicherungen bleiben vertraulich.

## Ursachenkatalog

| Code | Typ | Bedeutung | Folge |
|---|---|---|---|
| LINK_INVALID | Sicherheit | Ungewöhnlicher Link | Einzeln |
| LINK_MASK | Sicherheit | Sichtbares Ziel weicht ab | Einzeln |
| LINK_SIMILAR | Sicherheit | Täuschend ähnliche Linkdomain | Einzeln |
| LINK_NEW | Sicherheit | Neue externe Linkdomain | Einzeln |
| LINK_REDIRECT | Sicherheit | Eingebettetes externes Ziel | Einzeln |
| RETURN_SIMILAR | Sicherheit | Täuschend ähnliche Rücklaufdomain | Einzeln |
| RETURN_UNKNOWN | Sicherheit | Unbekannte externe Rücklaufdomain | Einzeln |
| REPLY | Sicherheit | Abweichende Antwortadresse | Einzeln |
| SENDER | Sicherheit | Bekannter Name mit anderer Domain | Einzeln |
| FILE_ACTIVE | Sicherheit | Aktiver Inhalt oder Archiv | Einzeln |
| FILE_TYPE | Sicherheit | Widersprüchlicher Dateityp | Einzeln |
| BANK | Sicherheit | Bankverbindung einzeln prüfen | Einzeln |
| PAYEE | Sicherheit | Geänderter Zahlungsempfänger | Einzeln |
| PAYMENT | Sicherheit | Neue oder geänderte Zahlungsanweisung | Einzeln |
| PRESSURE | Sicherheit | Ungewöhnlicher Druck oder Sperrdrohung | Einzeln |
| ACCESS | Sicherheit | Zugangsdaten oder Sperre | Einzeln |
| CLASS | Sicherheit | Risikohinweis widerspricht Referenz | Einzeln |
| HEADER_DUP | Sicherheit | Mehrfache Kopfzeilen | Einzeln |
| PARSE | Analysefehler | Datum, Absender, Text oder MIME unzureichend | Einzeln |
| LIMIT | Analysefehler | Unvollständige Auswertung | Einzeln |
| FORMAT | Analysefehler | Ungewöhnlicher Aufbau oder Zeichensatz | Einzeln |
| HEADER | Analysefehler | Fehlerhafte Kopfzeile | Einzeln |
| DOMAIN | Analysefehler | Domain unzureichend | Einzeln |
| MIME_ERROR | Analysefehler | Mehrdeutige MIME-Struktur | Einzeln |
| OVERLAP | Analysefehler | Überschneidung mit Validierung | Einzeln |
| FILE_UNKNOWN | Gruppenabweichung | Unbekannter Anhang | Einzeln |
| RETURN_SERVICE | Gruppenabweichung | Externer Versanddienst, separat prüfen | Einzeln |
| LINK_EXTERNAL | Gruppenabweichung | Externer Link ohne Referenz | Einzeln |
| LINK_SERVICE | Gruppenabweichung | Externer Tracking- oder Versandhost | Separate Variante |
| LINK_SUB | Gruppenabweichung | Neue Link-Subdomain | Separate Variante |
| DOCUMENT | Gruppenabweichung | Andere Dokumentkombination | Separate Variante |
| TEMPLATE | Gruppenabweichung | Weitere Textvorlage | Separate Variante |
| SUBJECT | Gruppenabweichung | Seltenes Betreffmuster | Einzeln |
| ACCOUNT_ID | Gruppenabweichung | Kunden- oder Vertragsnummer prüfen | Einzeln |
| PORTAL | Gruppenabweichung | Kundenportal im Kontext prüfen | Separate Variante |
| CONFLICT | Gruppenabweichung | Widersprüchliche Entscheidungen | Einzeln |
| AGAIN | Gruppenabweichung | Erneute Prüfung | Einzeln |
| SAMPLE | Gruppenabweichung | Stichprobenfehler | Einzeln |
| HOLD | Gruppenabweichung | Zurückgestellt | Einzeln |
| CATEGORY | Kategorie | Kategorie unklar | Einzeln |
| CATEGORY_DIFF | Kategorie | Vorhandene Kategorie weicht ab | Einzeln |
| NO_REF | Referenz | Keine aktive exakte Einzelreferenz | Keine Sperre |
| RETURN_LOCAL | Technik / Information | Anderer lokaler Rücklauf | Keine Sperre |
| RETURN_SUB | Technik / Information | Rücklauf innerhalb der registrierbaren Domain | Keine Sperre |
| INLINE | Technik / Information | Eingebettetes Bild | Keine Sperre |
| LOGO | Technik / Information | Logo | Keine Sperre |
| SPACER | Technik / Information | Abstandshalter | Keine Sperre |
| PDF_GENERIC | Technik / Information | PDF-Kandidat mit generischem Typ | Keine Sperre |
| MIME | Technik / Information | Andere MIME-Struktur | Keine Sperre |
| URL_PATH | Technik / Information | Variabler Linkpfad | Keine Sperre |
| URL_TRACK | Technik / Information | Trackingparameter | Keine Sperre |
| URL_TOKEN | Technik / Information | URL-Token | Keine Sperre |
| URL_ID | Technik / Information | Nummer im Link | Keine Sperre |
| NOTICE | Technik / Information | Geschäftlicher Zusatz | Keine Sperre |
| AMOUNT | Technik / Information | Betrag oder gewöhnlicher Zahlungshinweis | Keine Sperre |
| DEBIT | Technik / Information | Lastschrift | Keine Sperre |
