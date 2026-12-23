# Synthetischer Testkatalog · 2.4.6a

`php83 tests/benchmark.php` erzeugt temporäre synthetische Eingaben. Die [Inhaltssuite](../tests/benchmark-content.php) verwendet für den CLI-Teil die konstruierte Neun-Marken-Konfiguration der vorherigen Tests. Keine persönlichen Daten, keine tatsächlichen ausführbaren Dateien, keine Verbindungen zu den im Text genannten Beispieldomains. Der Acht-Byte-ZIP-Präfix ist ein reines Testsignal.

| Fallgruppe | Erwartetes Ergebnis |
|---|---|
| MIME-Betreff | Gefaltete ISO-8859-1-Q- und UTF-8-B-Wörter werden zusammen dekodiert. Fehlend, leer, doppelt, überlang oder unbekannter Zeichensatz erscheinen als technische Fehler. |
| Unicode | Unsichtbares Zeichen, kyrillisches е in Rechnung, getrenntes Z A H L U N G und verfremdetes PayPal werden normalisiert oder diagnostiziert. Die reine Schreibweise bewirkt null Punkte. |
| Sprache und Transfer | Englischer Betreff und deutscher Quoted-Printable-Text bleiben getrennt. Base64, ungültige Transferdaten und nicht unterstützte Zeichensätze werden geprüft. |
| Mehrteilige Nachrichten | Pay now in Betreff, Klartext und HTML mit Entity ergibt zwei Punkte in einer Familie. Related mit verschachteltem alternative und message/rfc822 isoliert weitergeleitete Inhalte. |
| Zitate und aktive Bereiche | PayPal im Zitat, Amazon nach Signaturtrenner und eingebettete Marken bleiben getrennt. Script, Style, verborgener Text, Blockzitat und Bildquelle steuern keine Textaufforderung bei. Das Formular wird erkannt. |
| Links | Userinfo, IPv4 und IPv6, Port 8080, relative Ziele, IDN, Punycode, Prozentkodierung, Markenpfad, tiefere Markenposition, Kurzlink und abweichender sichtbarer Host liefern getrennte Merkmale. Die Tracking-Domain allein genügt nicht. |
| Anhänge | Harmlose Zeichenfolge mit doppelter ausführbarer Endung ergibt fünf Punkte in zwei Familien. Ein ZIP-Verschlüsselungsbit wird diagnostiziert. Ein legitimes PDF löst keine Entscheidung aus. |
| Geschäftspost | 16 Kontrollbetreffe zu Rechnungen, Mahnungen, Angeboten, Lieferungen, Buchhaltung, Bank, Versicherung, HR, Behörden, Steuerberatung, Anmeldungen, Newsletter, Antworten und Zahlungen bleiben unter zwei gewichteten Familien. |
| Authentifizierung | Gegenläufige SPF-Angaben, behaupteter DKIM-Erfolg und fehlendes DMARC bleiben unbestätigt. |
| Grenzen | Über 4 MiB Nachricht, zu viel dekodierter Text, 129 URLs, mehr als 64 Teile, Tiefe über acht, unvollständiges Multipart, verschlüsselte Nachricht, Entity-Deklaration und offenes Script liefern Fehlercodes. |
| Entscheidungen | Echter synthetischer Unterschied der Modelle bei freigegebenem From. Blacklist und Markenphishing bleiben wirksam. Sender-Review bleibt erhalten. Nur die technische Review-Variante verschiebt einen zusätzlichen Fall. |
| Versuchsregeln | Privater P001 mit AND, OR und NOT sowie eingeschränktes Regex. Wiederholte Familien zählen einmal. Unzulässiger Ausdruck, Gewicht, Bezeichner, Referenz, Doppel- oder Zusatzfeld und Schwelle null werden abgelehnt. |
| Vertraulichkeit | Alle Standarddateien aus EML und ZIP sind bytegleich. Kontrollstrings, Adressen, URLs, Betreffphrasen und Dateinamen fehlen. Nur expliziter Detailmodus erzeugt private CSVs. |
| Abbruch | Kein impliziter Vergleich oder Validierungsmodus, keine Überschreibung. Unbekannter Label-Hash scheitert nach dem Einlesen ohne COMPLETE. |

## Summen der Integrationstests

Neun eindeutige Eingaben aus dem Spam-Ordner, eine bytegleiche Dublette und eine getrennte legitime Nachricht ergeben zehn eindeutige Fälle. Ein manuelles Label verschiebt eine Nachricht in die legitime Klasse. Referenz und observe sowie je Modell fünf Gruppen, combined, vier scored-Schwellen und review ergeben 24 Varianten. Die 276 Paare pro Postfach erzeugen 5.520 Detailzeilen und 9.936 Matrixzeilen über beide Postfächer und Klassen. Jede Matrix wird intern gegen den zugehörigen Nenner geprüft. Für einen Versuch ohne legitime Daten gilt NA. Die Kontrollläufe nutzen nine sowie context und separat geladene Zusatzlisten.

Die bestehenden Tests prüfen außerdem CSV-Formelschutz, Dateirechte, Symlinks, ZIP-Pfade und Kompressionsgrenzen, Absenderparser, Konfigurationsfehler, Markenvarianten und die Blacklist-Analyse. Die vollständige CI ergänzt die früheren Profil-, Loopback-, TLS- und Paketprüfungen. Für 2.4.6b die [Hostprüfung](all-inkl-246.md) vor jeder privaten Untersuchung durchführen.
