# Phase 2.4.4c · Separater Offline-Markenvergleich

Der Modus `--compare-brands` liest lokale EML- oder ZIP-Bestände. Er verändert keine Nachricht, Liste oder aktive Konfiguration. Er benötigt den Linux-CLI-Stand aus dem Checkout oder das separate Benchmark-Paket mit COMMIT, sources und docs/brand-domain-research.csv. Die Testdateien sind nur zum Ausführen der Regressionen nötig. PHP 8.3 oder neuer, 64 Bit, iconv, mbstring und intl mit ICU sind erforderlich, für Archive zusätzlich ZipArchive.

## Aufruf und Eingaben

```text
php83 sources/benchmark.php --compare-brands [--labels FILE] [--brand-dir DIR] CONFIG_DIR A,C SPAM NEW_OUTPUT [LEGITIMATE|-] [extra.list]
```

Optionen in der angegebenen Reihenfolge übergeben. Absolute kanonische Pfade außerhalb von Git verwenden. Verzeichnisse 0700 und private Dateien 0600, keine symbolischen oder mehrfach verlinkten Eingabedateien. NEW_OUTPUT darf noch nicht existieren. extra.list ist wie bisher ein einfacher Dateiname relativ zu CONFIG_DIR. Ohne separaten legitimen Bestand dafür das Argument - setzen. Pro Bestand entweder ein EML-Verzeichnis, eine ZIP-Datei oder ein reines ZIP-Verzeichnis verwenden. Die Mengen-, Pfad-, Größen-, Kompressions- und Integritätsprüfungen von [Samples](../sources/benchmark/Samples.php) bleiben aktiv.

Das Format der optionalen .labels-Datei lautet SHA-256, Leerzeichen, spam oder legitimate. Hashes beziehen sich auf alle EML-Bytes. Jede identische Nachricht zählt im gesamten Lauf einmal, auch ohne Labels. Unterschiedliche Zuordnungen desselben Inhalts über zwei Bestände erfordern ein explizites Label. Konflikte und unbekannte manuelle Hashes führen zum Abbruch. Die Klassifikation hat keinen Einfluss auf die Filter.

## Was wird konstant gehalten?

Je ausgewähltem Postfach muss die Markenstufe aktiv sein und genau ADAC, DHL, PayPal, Amazon, DKB, Trade Republic, Consorsbank, Sparkasse und ING enthalten. Maßgeblich sind die primären Namen ohne Beachtung der ASCII-Großschreibung. Die Abschnitts-IDs sind frei. Abweichende Zusammenstellungen und .invalid-Platzhalter werden abgelehnt. Kein automatischer Rückgriff auf Beispielprofile.

Die Engine prüft zuerst den Absender, dann lokale und zentrale Sperrlisten, Marken, lokale und zentrale Freigaben, Suffixe und Standardaktion. Die im Profil aktivierten Stufen bleiben erhalten. Nur die Markenstufe ist experimentell. Ein passender Host oder ein diagnostischer Treffer lässt die weitere Prüfung zu. Beide erzwingen keine Inbox. Die optionalen MIME- und Unsichtbarkeitsprüfungen bleiben auf den im Profil gewählten Zustand und den engen Parser-Retry beschränkt. Ein ungültiger Absender kann darüber nur bei einem eindeutigen Spamtreffer umgestuft werden. Ein diagnostischer Fund beseitigt keinen Parser-Review.

Alle Gruppen lesen dieselbe Nachricht, dasselbe Label und denselben geladenen Konfigurationsstand. Für die neun Marken gelten ihre individuellen ICU-Schalter. Zusätzliche Marken verwenden ICU genau dann, wenn alle neun Regeln es aktiviert haben. Bei gemischten Profilen bleiben die bisherigen Schalter individuell erhalten und neue Marken verwenden nur literale Treffer. Kein Wechsel des Parsers oder der Laufzeit innerhalb einer Paarung. Mit Zusatzliste gibt es zwei getrennte Versuchsblöcke je Postfach. Der zweite ergänzt ausschließlich die zentrale Sperrliste im Speicher. Eine deaktivierte zentrale Sperrstufe bleibt deaktiviert.

## Varianten und Kontraste

| Variante | Referenz | Einzige beabsichtigte Änderung |
| --- | --- | --- |
| nine | geladene Engine | Unveränderte neun Regeln mit Hosts, Teilbäumen, Aliasen, Titeln, ICU und Parseroptionen |
| all | nine | 20 neue Marken einschließlich Volkswagen Bank mit vorsichtiger Wortprüfung. Für die bisherigen neun bleibt die damalige Trefferentscheidung aktiv. |
| word | all | Auch für die neun Bestandsmarken die konservative Domainbewertung des Versuchs verwenden |
| context | word | Markenabhängige Strategien und eng definierte Kollisionsfälle |
| observe | context | Nur unsichere Markenbefunde diagnostisch weiterreichen. Eindeutige Täuschungsmerkmale und Parserfehler bleiben wirksam. |
| domains | context | Nur explizite private Hoständerungen |
| aliases | context | Nur explizite private Aliasergänzungen |

Die letzten beiden Gruppen entstehen nur bei passenden Einträgen. Auch bei gemeinsamer Datei werden sie separat gemessen. Zum getrennten Messen von Ergänzungen und Einschränkungen jeweils nur eine Art Hoständerung pro Lauf verwenden und den identischen Referenzfingerabdruck kontrollieren. Alle ungeordneten Paare werden einmal in der Reihenfolge des Manifests ausgegeben. Ein Vergleich von nine direkt mit context enthält mehrere Effekte.

Die [Forschungstabelle](brand-domain-research.csv) liefert Testhosts für die zusätzlichen Marken. Ihre ersten neun Hostlisten überschreiben keine einzige Bestandsfreigabe. Insbesondere bleibt ein vorhandenes tree:amazon.es einschließlich Unterdomains wirksam. Die Hypothese exact:volkswagenbank.de ist auf den experimentellen Vergleich beschränkt. Die unbestätigten und zurückgestellten Einträge helfen, offene Befunde zu kennzeichnen. Unbekannte Domains bei lückenhaften neuen Regeln sind kein Spamnachweis. Ein aktiver Altfilter kann in nine und all weiterhin schärfer entscheiden.

Bei der vorsichtigen Auswertung gilt für jeden Treffer die [Strategiebeschreibung](brand-false-positive-strategy.md). Der eng gefasste Täuschungsfall ist ein wörtlicher Markentreffer mit einem vollständigen bekannten Host als vorangestellte Labels einer anderen Domain. Das ist eine Heuristik. Für mehrere Treffer gilt Spam vor Review vor Weiterprüfung. Alle Befunde werden einzeln gezählt. Ein Sender mit nur ähnlich geschriebener Domain ohne Markenname löst diese Stufe nicht aus. Technische Absenderfehler sind getrennt von Markenbefunden auszuwerten.

## Private Markenänderungen

Ohne --brand-dir wird keine Ergänzung gelesen. Explizit einen eigenen privaten Ordner mit genau der Eingabedatei brands.conf angeben. Die folgenden synthetischen Beispiele gelten nur für diesen Modus.

```text
# Abschnitts-ID aus der Spalte brand_id, danach Operation und Argument
vwbank add exact:notice.example.test
vwbank remove exact:volkswagenbank.de
stripe alias Example Payment Service
```

UTF-8, maximal 64 KiB, je ein Leerzeichen zwischen den Feldern. Nur die 29 bekannten IDs sind zulässig. Keine freie Erweiterung der Gruppengröße. Hosts müssen kanonisch, kleingeschrieben und exakt sein. Keine Bäume, Wildcards, Adressen oder .invalid. Doppelte und widersprüchliche Eingriffe, unbekannte Löschungen und schon abgedeckte Zusätze sind Fehler. Bestehende Teilbäume können hier nicht entfernt werden. amazon.es ist geschützt. Änderungen müssen für alle ausgewählten Profile gültig sein. Für neue Aliase gelten NFC, 3 bis 101 Zeichen, Buchstaben, Ziffern, einfache Leerzeichen, Punkt, & und Bindestrich, höchstens 16 Aliase je Marke. Keine bereits vergebenen oder alleinstehenden VW- bzw. VR-Kürzel.

Nur tatsächlich zugeordnete From-Hosts eintragen. Das Werkzeug prüft die Syntax, keine Domaininhaberschaft. Bekannte Infrastrukturdomains werden zusätzlich blockiert, die Sperrauswahl ist nicht vollständig. Keine gemeinschaftlichen Versanddienste, keine Ableitung aus DKIM, Reply-To oder Return-Path. Ein passendes From ist kein Echtheitsnachweis. Keine produktive Auswertung von Authentication-Results.

## Ergebnisdateien

Nur einen Lauf mit COMPLETE verwenden. Die Ausgaben bleiben privat. Auch SHA-256-Werte und Profilkennungen können zuordenbar sein. Keine Betreffzeilen, Anzeigenamen, vollständigen Adressen, Dateinamen oder Rohheader in diesem Modus. Es gibt keinen personenbezogenen Detailmodus. Die bestehende CSV-Absicherung und das Limit von 256 MiB je CSV gelten weiter.

| Datei | Auswertung |
| --- | --- |
| summary.csv, comparison.md | Je Postfach, Profil, Listenblock und Variante Gesamtaktionen und Quoten. Erkennung und Fehlalarm beziehen sich jeweils auf den gesamten zugehörigen Teilbestand einschließlich Review. Review-Anteil bezieht sich auf alle Nachrichten. NA bedeutet fehlender Nenner. |
| assignments.csv | Eingangsbestand, SHA-256, effektive Klasse, lokale ID, Grundlage und Dublettenstatus. source bleibt leer. |
| brand-diagnostics.csv | Eine Zeile je Nachricht und Markenbefund, sonst no-match, not-reached oder parser-review. Grund der Endaktion separat. |
| brand-summary.csv, strategy-summary.csv | Anzahl tatsächlicher Treffer pro Klasse. Fehlende Zeilen bedeuten keinen Treffer. Mehrere verschiedene Marken können dieselbe Nachricht zählen. |
| decision-reasons.csv, review-reasons.csv | Endaktionen nach Engine-Grund sowie Review-Ursachen. unavailable-brands ist über die Einzelbefunde aufzuschlüsseln. |
| decision-transitions.csv | Auch unveränderte Aktionen. new_spam und lost_spam nur im Spam-Bestand, neue und vermiedene Fehlalarme nur bei legitimen Nachrichten. Neue und aufgelöste Reviews getrennt. reason_only betrifft gleiche Aktion und geänderten Engine-Grund. |
| transition-matrix.csv, pair-summary.csv | Alle neun Aktionspaare einschließlich Nullzellen je vorhandenem Teilbestand, zusätzlich Summen der Änderungsmerkmale. Diese können sich überlappen. |
| run-manifest.json | Git-Stand, PHP, ICU, Varianten, Parseroptionen, Unicode-Modi, Populationen und SHA-256-Fingerabdrücke für geladene Richtlinien, Regelmatrix, Katalog und nach Nachrichtenhash sortierte effektive Labels. Keine Listeninhalte oder privaten Pfade. |

Die Git-ID stammt aus HEAD oder der COMMIT-Datei des Pakets. Sie attestiert keinen unveränderten Arbeitsbaum. Nur geprüfte Pakete bzw. saubere Checkouts verwenden. Ein Abbruch hinterlässt gegebenenfalls unvollständige Dateien. Für einen erneuten Versuch ein frisches Ziel wählen.

## Synthetischer Testkatalog

```bash
php83 sources/benchmark.php --check
php83 tests/benchmark.php
```

[Integrationstests](../tests/benchmark-brands.php) prüfen die geladenen neun Marken mit eigenen IDs, Alias und Titel, amazon.es samt Unterdomains, strikte und offene Profile, lokale und zentrale Sperrlisten, nachgelagerte Freigaben, Zusatzliste, Volkswagen Bank, ICU, mehrere Marken, Diagnosen, fehlende Belege und private Änderungen. Sie prüfen alle neun Übergänge, reine Grundwechsel, manuelle Labels, Dubletten, fehlende legitime Fälle, Archivgleichheit, Vertraulichkeit, Ablehnungen und späten Abbruch. Der [historische Katalog](../tests/phase-2/brands-244b.php) bleibt als gesonderter Stufentest erhalten.
