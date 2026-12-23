# Synthetischer Testkatalog · 2.4.5a

Aus dem Checkout oder dem Offline-Paket mit `php83 tests/benchmark.php` starten. Der Einstieg erzeugt ausschließlich temporäre Testdaten. [Neue Tests](../tests/benchmark-blacklist.php) verwenden die neun künstlich konfigurierten Marken der vorherigen Suite.

| Gruppe | Eingabe und erwartetes Ergebnis |
|---|---|
| Grenzen | co.uk, github.io, unbekannte Endung, CK-Wildcard und Ausnahmen in CK und Japan. Kein Baum oberhalb der registrierbaren Domain. |
| Identität | Großgeschriebener Lokalteil, @ im zitierten Lokalteil, Unicode und Punycode, ähnliche Domain notgmail.com, ungültiges From und fremdes Reply-To. Eine IDN-Identität, keine Ersatzadresse. |
| Reichweite | Fünf Sendungen eines Absenders über mehrere Tage, zwei Adressen desselben Hosts und wechselnde Unterdomains. Vorrat aus zwei Adressen, zwei exakten Hosts und einem Baum. Konservativ bleibt nur die wiederkehrende Einzeladresse. |
| Schutz | Gmail, Shopify, Amazon SES, privater Mandant, eigene Schutzliste, gemischter legitimer Versand, Markenhost und unbeobachtete lokale Adresse. Kein entsprechender Eintrag im Vorrat. |
| Konflikte | Exakte Freigabe auf einem unbeobachteten Kindhost, freigegebener Baum, lokaler und zentraler Schutz, legitimes Label, überlappende bestehende Sperren. Konfliktquelle auch ohne beobachteten Treffer. |
| Kampagne | Zehn nummerierte Betreffe in einem kurzen Zeitraum bleiben ein Muster. Ein Byte-Duplikat zählt einmal. Wiederholung über zwei ZIPs und manuelle Labels führen zur hohen Prüfpriorität der Einzeladresse. |
| Messung | A mit de-Freigabe und Spam-Standard, C offen. In C zwei bestehende Sperrtreffer, ein Markenfall, zwei zusätzliche Treffer der Zusatzliste und 13 der erweiterten Variante, davon zwei manuell. Keine Übertragung auf reale Daten. |
| Übergänge | Sieben Varianten einschließlich Referenz ergeben 21 Paare. Zwei Profile, zwei Klassen und neun Zellen pro Paar ergeben 756 Matrixzeilen. Detailzahlen und Summen müssen stimmen. |
| Reproduzierbarkeit | Lose EML und eine ZIP erzeugen identische Standarddateien, auch beim Vergleich eines privaten mit einem pseudonymisierten Lauf. Die gewählte Liste ergibt fünf zusätzliche Treffer. |
| Fehler | Fehlende Entwicklungsfreigabe, Validierungsoption, Schwelle null, unbekannte Variante, ungültige Auswahl, fehlende Aliasdaten und vorhandenes Ziel werden abgewiesen. Keine neue Abschlussmarke. |
| Datenschutz | Klartext- und Dateinamenkontrollen, restriktive Rechte, keine Listen im Standardlauf, unveränderte Konfiguration und Sperrliste. Kein legitimer Nenner ergibt NA. |

Die gemeinsame Suite prüft separat Schadpfade, ZIP-Kompressionsgrenzen, CSV-Schutz, symbolische Links, beschädigte Konfigurationen, separate legitime Eingaben, Labelkonflikte, späte Abbrüche sowie optionale Markenänderungen. Die vollständige CI ergänzt die unabhängigen Profil- und Transportregressionen.
