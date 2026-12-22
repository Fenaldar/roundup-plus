# Phase 2.4.4b · Vorbereitung und Versuchsplan

Stand 22.12.2026 · [Recherche](brand-domain-research.md) · [CSV](brand-domain-research.csv) · [Strategien](brand-false-positive-strategy.md)

**Status** · Ausschließlich synthetischer Versuch. Die Auswertung des früheren Parserstands steht aus. Die Ergebnisse sind keine Messung realer Erkennungsquoten. Keine neue Produktionskonfiguration, keine Aktivierung und keine Änderung der bisherigen Listen oder Laufzeit.

## Reproduzierbare Tests

Im Checkout mit PHP 8.3, iconv, intl und mbstring ausführen. Die zweite Zeile benötigt das für den bestehenden Loader übliche Unix-Dateisystem.

```bash
php tests/phase-2/brands-244b.php
php tests/phase-2/config.php
```

Der [neue Katalog](../tests/phase-2/brands-244b.php) erzeugt 80 synthetische Headerblöcke und prüft je vier Stufenentscheidungen. Die Sollkürzel N, R und S stehen für Weiterprüfung, Review und experimentellen Spam. In der Kontextgruppe wird zusätzlich die vollständige Zuordnung der Marken zu Gründen geprüft. [BrandPrototype.php](../tests/phase-2/BrandPrototype.php) liest nur die veröffentlichte Forschungstabelle. Es gibt keinen Nachrichteneingang über Kommandozeilenargumente. Der bestehende Konfigurationstest bindet den Katalog bei vorhandenen Erweiterungen ein.

Der ältere Vergleich aus [2.4.4a](phase-2.4.4-plan.md) bleibt mit 238 Fällen reproduzierbar. Seine 109 Zeilen und die damaligen Hostentscheidungen sind in der CSV separat markiert. Der neue Versuch greift nicht auf die Platzhalter dieses historischen Beispiels zurück.

## Vier isolierte Gruppen

| Gruppe | Marken | Unterschied |
| --- | ---: | --- |
| nine | 9 | ADAC, DHL, PayPal, Amazon, DKB, Trade Republic, Consorsbank, Sparkasse, ING |
| all | 29 | Gleiche Wortprüfung, zusätzlich die 19 Erweiterungen und Volkswagen Bank |
| context | 29 | Markenabhängige Strategien, kontrollierte Kollisionsfälle und rein diagnostische Einzelregeln |
| observe | 29 | Wie context, aber unsichere Markentreffer protokollieren und regulär weiterprüfen |

nine ist die Referenz für den **Markenumfang**. Die Entscheidungspolitik im synthetischen Test ist bewusst für alle vier Gruppen konservativ. Das Ergebnis darf nicht als Reproduktion eines historischen Produktivlaufs ausgegeben werden. Für zeitliche Vergleiche später zusätzlich den unveränderten früheren Stand als getrennte Kontrolle ausführen. Im Test bleiben starke Täuschungsmerkmale in observe wirksam und Parser-Reviews in jeder Gruppe erhalten.

**Interpretation der Kontraste:** all gegen nine isoliert die zusätzlichen Namen. context gegen all untersucht Fehlalarmvermeidung. observe gegen context misst, wie viele offene Fälle wieder die weitere Regelkette erreichen. Alle drei Varianten zusätzlich direkt gegen nine ausweisen. Keine Vermischung mit den alten A–D-Profilen.

## Späteres privates Messprotokoll

1. Erst nach Auswertung von 2.4.3a den Parserstand, beide Kompatibilitätsoptionen, ICU-Modus, PHP- und ICU-Version, Markentabelle sowie die Entscheidungsreihenfolge festlegen. Pro Durchlauf nur eine Suffixpolitik wählen. Für offene Endungen und die .de-Beschränkung bei Bedarf getrennte Viererblöcke bilden.
2. Dieselben unveränderten lokalen und zentralen White- und Blacklists in jeder Gruppe verwenden. Privaten Stand unter derselben Lesesperre einfrieren und dessen Revisionsnachweis ausschließlich lokal halten. Keine Einträge aus der Markentabelle übertragen. Blocklisten vor der Markenprüfung, Freigaben danach wie im bestehenden Ablauf. Nicht erreichte Prüfungen von echten Nichttreffern unterscheiden.
3. Denselben deduplizierten Bestand mit unveränderten manuellen SHA-256-Zuordnungen verwenden. Vorläufige und bestätigte Labels getrennt kennzeichnen. Ungeklärte Labels aus überwachten Quoten ausschließen und separat zählen. Nie auf Spam schließen, weil eine Nachricht aus dem Spam-Ordner stammt. Unabhängige Validierung getrennt und bis zur endgültigen Festlegung unberührt lassen.
4. Eine private Zeile je Nachricht, Gruppe und Profil festhalten. Benötigt werden eine laufinterne ID, Referenzlabel, endgültige Aktion und Grund, erreichte Stufen, alle Marken-IDs mit Befund sowie der stärkste Entscheidungsgrund. Keine Rohheader oder privaten Quelldaten in Git oder CI. Die Vorstufe next muss für diese Messung tatsächlich durch die weiteren Regeln laufen.
5. Paarungen auf Vollständigkeit prüfen. Nur identische Populationen vergleichen. Bei null Fällen im Nenner keine Quote angeben. Rohzahlen und Prozentpunkte gemeinsam ausweisen.

| Kennzahl | Berechnung je Gruppe und Profil |
| --- | --- |
| Spam-Erkennung | Als Spam entschiedene Spamfälle geteilt durch alle Spamfälle, einschließlich Reviews im Nenner |
| Fehlalarmquote | Als Spam entschiedene legitime Fälle geteilt durch alle legitimen Fälle |
| Review-Anteil | Reviews geteilt durch alle eindeutigen Fälle, zusätzlich je Label |
| Neue Erkennungen | Spamlabel und Wechsel von Inbox oder Review zu Spam |
| Neue Fehlalarme | Legitimes Label und Wechsel von Inbox oder Review zu Spam |
| Reine Grundwechsel | Endaktion unverändert, Entscheidungsgrund verändert |
| Treffer je Marke | Eindeutige Nachrichten pro Marken-ID, getrennt nach kompatibel, Hinweis, Review und starker Täuschung |

Für jedes Paar die vollständige 3×3-Übergangstabelle inklusive verlorener Erkennungen und aufgehobener Fehlalarme führen. Gründe und Diagnosen getrennt betrachten. Bei Mehrfachtreffern zählt jede Marke je Nachricht höchstens einmal. Die Summe der Markenwerte ist keine Nachrichtenzahl. Zur Bewertung der Fehlalarmvermeidung insbesondere legitime Übergänge von Spam nach Review und nach Inbox auseinanderhalten.

## Vor einer Freigabe offen

- Aktuelle Belege für weitere Institute, Länder und Dienstleister.
- Trennung der Dachmarke Volkswagen Financial Services von der Bank, Umgang mit Titel- und Alltagstexten, Vollständigkeit der exakten N26-Erkennung.
- Unabhängige Prüfung der engen Präfixheuristik, der Kosten zusätzlicher Reviews und der Risiken diagnostischer Durchleitung. Keine Freigabeentscheidung allein aufgrund synthetischer Sollwerte.
- Die Prototypgruppen sind keine neuen Optionen des privaten Benchmark-CLI. Eine spätere Einbindung und eine vertrauenswürdige Authentifizierungsquelle erfordern eine eigene Entscheidung.
