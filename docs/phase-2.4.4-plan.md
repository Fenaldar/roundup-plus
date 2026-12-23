# Phase 2.4.4a · Versuchsplan für die Markenerkennung

**Status am 22.12.2026** · Nur Recherche, isoliertes Beispiel und synthetischer Katalog. Die Auswertung von 2.4.3a steht aus. Keine Aktivierung und kein privater Lauf in diesem Schritt.

[Recherche](brand-domain-research.md) · [109 Einzelnachweise](brand-domain-research.csv) · [Beispiel](../examples/brands-244a.conf.example) · [Testkatalog](../tests/phase-2/brands-244a.php)

## Vergleichsmatrix

| Alias | Domainregel | Marken | Wenn keine Regel trifft |
| --- | --- | ---: | --- |
| A | .de | 9 | Spam |
| B | .de | 28 | Spam |
| C | offen | 9 | Inbox |
| D | offen | 28 | Inbox |

A und B nutzen nach der Markenprüfung die Suffixregel für de. C und D haben keine Suffixregel. Alle vier verwenden dieselben Definitionen der gemeinsamen Marken, keine Listen, keine Zustellungspläne und die ausgeschalteten Optionen quotedmime, invisiblebrands und confusables. Für den amtlichen Namen mit Umlaut wird dennoch intl benötigt. Das Beispiel ist eine neue Versuchsgrundlage. Frühere private Profile sind damit nicht rekonstruiert.

- **B gegenüber A** und **D gegenüber C** messen die Erweiterung der Markenauswahl. **A gegenüber C** und **B gegenüber D** messen die Beschränkung der Endungen.
- Eine passende Markendomain räumt nur den Verdacht für diese Marke aus. Amazon auf amazon.es ergibt in A und B weiterhin spam/default, in C und D inbox/default. Keine Marke schafft eine Ausnahme von der Suffixregel.
- Für die Versuchsreihe zählt nur die konfigurierte Unicode-Variante. Spätere ICU-Vergleiche innerhalb derselben Variante getrennt darstellen. Keine Vermischung mit zusätzlichen Listen oder Änderungen aus 2.4.3a.
- Die alte synthetische Katalogregel tree:amazon.es bleibt unverändert. Dieses separate Beispiel verwendet exact:amazon.es. Die Endung allein belegt keinen Versand durch beliebige Unterdomains.

## Grenzen der Hostregeln

exact: prüft die normalisierte Domain als Ganzes. tree: umfasst den Stamm und beliebig tiefe Unterdomains an Punktgrenzen. Eine solche Regel kommt erst bei dokumentierter vollständiger Kontrolle und einheitlicher Versandzuständigkeit ohne fremde Mandanten infrage. Selbst für DHL bleiben die konkret belegten Beispiele einzeln aufgeführt. Für Regionalbanken, Partner, Cloud- und Newsletterdienste ist keine pauschale Freigabe vorgesehen.

Der Loader verlangt mindestens einen Host pro Marke. Für **DKB, SumUp, Volksbank, Bundeszentralamt für Steuern, Openbank, EDEKA, Lidl, Mercedes-Benz, AVIS, NinjaTrader, Barclays** ist deshalb je ein reservierter Platzhalter `exact:<id>.invalid` gesetzt. Für diese elf Regeln kann keine normale öffentliche Domain den Markenverdacht ausräumen. Auch bei anderen Marken fehlen Teilbereiche, etwa allgemeine ADAC-Post und deutsches ING-Banking. **Echte Post kann dadurch als Spam erscheinen.** Die Platzhalter sind keine Empfehlung für den produktiven Einsatz. Vor dem privaten Vergleich entweder nachbelegen oder die betroffenen Regeln separat als explorativ kennzeichnen und deren Treffer einzeln prüfen. Eine ausgelassene Domain ist kein Negativlabel.

## Synthetischer Katalog

Unter Linux im Repository mit PHP 8.3, iconv und intl ausführen. Die Datei wird nur für den Test in ein eigenes privates temporäres Verzeichnis kopiert. Der reguläre Konfigurationstest prüft zusätzlich die erwartete Ablehnung ohne intl.

```bash
php tests/phase-2/brands-244a.php
php tests/phase-2/config.php
```

Der Katalog enthält 238 Fälle mit vier Sollentscheidungen einschließlich Grund. 109 prüfen die einzelnen Domains, 65 die 28 Namen und 37 Aliasvarianten auf fremden Hosts, 28 weitere MIME-Base64, 12 eingebettete Wörter oder neutrale Namen, 7 absichtlich mehrdeutige Namen und 17 weitere Grenzfälle zu Syntax, Domain und Unicode. Die Kürzel im Test stehen in Reihenfolge A, B, C, D.

| Code | Entscheidung | Grund |
| --- | --- | --- |
| B | Spam | brands |
| D | Inbox | suffix |
| X | Spam | default |
| I | Inbox | default |
| R | Review | unavailable-brands |
| U | Review | invalid-unicode |
| Q | Review | invalid-quoted-text |

Die Sollwerte beschreiben das heutige Verhalten. Ein bestandener Test kann einen **bekannten Fehlalarm** dokumentieren. Alle Absender sind synthetisch, auch bei Verwendung eines öffentlich dokumentierten Domainnamens.

| Fall | Beobachtung und Konsequenz |
| --- | --- |
| Ing. Beispiel / ING. Beispiel | Review bzw. Markentreffer. Titel und Großschreibung separat zählen. Keine neue Namensausnahme. |
| VR Studio / VR Bank Seminar | VR allein fehlt bewusst. Der zusammengesetzte Begriff kann dennoch eine Veranstaltung treffen. |
| Avis de livraison | Französischer Alltagstext trifft AVIS unabhängig von Großschreibung. Längere Aliase allein begrenzen den Hauptnamen nicht. |
| Blue Stripe / Finom étel | Englisches und ungarisches Wort treffen die Marken. Kontext vor einer Aktivierung prüfen. |
| Frau Lidl / Bus N26 | Familienname und Linienbezeichnung sind eigenständige Wörter. Lidlington und N260 bleiben ohne Treffer. |
| Amazon Stripe auf amazon.es | Autorisierung einer Marke hebt den anderen Treffer nicht auf. |
| Kyrillische Ersetzungen / unsichtbare Zeichen | Bei ausgeschaltetem ICU können Ersetzungen unerkannt bleiben. Gesperrte unsichtbare Zeichen ergeben Review. |
| Neutraler Name auf ähnlich geschriebener Domain | Die vorhandene Logik betrachtet Marken im Anzeigenamen. Eine ähnliche Domain allein löst keinen Markentreffer aus. |

## Freigabepunkte nach 2.4.3a

1. Parserstand festlegen und für alle vier Profile einfrieren. Quellen aktualisieren, insbesondere Regionalinstitute, Landesgesellschaften, Kampagnendomains und Wechsel von Barclays zu easybank.
2. Entscheiden, ob mehrdeutige Hauptnamen in einer späteren Teilgruppe nur als längere Bezeichnung geprüft werden. Keine automatische Aliasübernahme und keine Übertragung in Listen.
3. Erst nach dieser Entscheidung den Vergleich getrennt von der unabhängigen Validierung planen. Identische Eingaben, manuelle SHA-256-Labels und Deduplizierung für A bis D verwenden. Review bleibt eine eigene Entscheidung.
4. Erkennung und Fehlalarme pro Teilbestand, Review-Anteile, neue Spam- und Inbox-Entscheidungen sowie reine Grundwechsel ausweisen. Besonders bei A/B kann spam/default zu spam/brands wechseln, ohne die Erkennungsquote zu ändern. Keine Summe über mehrere Varianten derselben Nachricht bilden.
5. Jeden neuen legitimen Treffer und jede ungeklärte Hostzuordnung vor Freigabe prüfen. Für mehrdeutige Begriffe, Partner und fehlende Länderbelege bleibt die Entscheidung offen.
