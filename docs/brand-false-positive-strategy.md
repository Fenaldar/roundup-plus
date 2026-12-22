# Markenentscheidungen bei unvollständigen Belegen

[Prototyp](../tests/phase-2/BrandPrototype.php) · [Testkatalog](../tests/phase-2/brands-244b.php) · [Öffentliche Quellen](brand-domain-research.md)

## Vertrag der Markenstufe

Seit 2.4.4c liegt die gemeinsame Implementierung in [BrandCatalog](../sources/benchmark/BrandCatalog.php) und [BrandStage](../sources/benchmark/BrandStage.php). Der historische Testadapter verwendet seine synthetischen Kontrollen. Der [CLI-Vergleich](phase-2.4.4c.md) verwendet die tatsächlichen neun Regeln und die vollständige Engine. Die Testdateien werden von der CLI nicht geladen. Das bestehende Senderparsing trennt Anzeigenamen und Adresse. Parserfehler bleiben in jeder Gruppe Review. Für zulässige Nachrichten erhält jede Marke separat den dekodierten Namen und die normalisierte From-Domain. Im historischen Test ist ICU eingeschaltet. Die CLI hält die Einstellungen des geladenen Profils konstant. Innerhalb einer Marke zählen mehrere Aliasnamen als ein Treffer.

**next** bedeutet, dass die folgenden Regeln entscheiden. Es ist keine Freigabe. **review** bedeutet, dass eine Entscheidung offen bleibt. **spam** ist eine experimentelle Einstufung für eine eng begrenzte Kombination von Merkmalen. Nur der Offline-Versuch bewertet diese Hypothese. Keine Nachricht wird verändert. Der Versuch liefert zusätzlich pro Marke einen Grund. Die Bezeichnung compatible sagt ausschließlich, dass der konkrete Host zur Testliste passt.

Für eine spätere Integration wäre ein optionaler Strategieeintrag pro Marke denkbar. Ohne Eintrag müsste die heutige Entscheidung vollständig erhalten bleiben, einschließlich der Behandlung von ING, Listenpriorität und bisherigen Hosts. Der jetzige Loader kennt keinen solchen Eintrag. Keine neue Syntax in aktive Dateien kopieren. Eine Beobachtungsregel ohne Hosts wäre künftig getrennt von blockierenden Regeln zu validieren. Im Versuch ist die Hostmenge einfach leer. Die alten .invalid-Werte kommen im neuen Modell nicht zum Einsatz.

## Strategien der optimierten Gruppe

| Strategie | Beispiele | Verhalten nach der Worterkennung |
| --- | --- | --- |
| Eindeutiger Name | DKB, PayPal | Vollständiges Wort oder Alias. Domain separat prüfen. |
| Mehrdeutiger Name | AVIS, Finom, Lidl | Eng definierte Alltagstexte ergeben collision und next. Andere Treffer ergeben Review. |
| Zusammengesetzter Name | Volkswagen Bank, VW Bank, Trade Republic, Mercedes-Benz | Nur vollständige konfigurierte Bezeichnungen im Namen. Kein isoliertes VW, VR oder Bank. Die Begrenzung entsteht durch die Aliasliste. |
| Exakter Anzeigename | N26 | Nur der vollständige Name N26 ohne Beitext führt zur Hostbewertung. Andere literale Vorkommen werden als partial protokolliert. |
| Kontextabhängig | ING, Stripe | Ing. mit nachfolgendem Namen bleibt Review. Blue Stripe allein läuft weiter. Andere Kontexte unterliegen der normalen Hostprüfung des Versuchs. |
| Diagnostisch | Volksbank/Raiffeisenbank, Sparkasse, ELSTER | Treffer aufzeichnen und weitere Regeln prüfen. Keine pauschale Zuordnung regionaler Institute. |

Der Versuch prüft kompatible Hosts zuerst. Ein Treffer auf einer exakten Domain entkräftet nur diese eine Marke. Andere Marken werden vollständig weitergeprüft. Ein bekannter, aber zurückgestellter Host ergibt unresolved. Ohne verwertbare Hosts ergibt sich no-host. Beides schlägt grundsätzlich Review vor, sofern die Regel nicht bereits rein diagnostisch oder eine erkennbare Kollision ist. Eine unbekannte Domain allein ergibt höchstens Review. Im Beobachtungsmodus laufen unsichere Markentreffer mit demselben Diagnosegrund weiter.

**Enger Spam-Kandidat.** Ein wörtlicher Markentreffer und der vollständige bekannte Host am Anfang einer fremden Domain mit anschließendem Punkt, etwa volkswagenbank.de.fake.test, ergeben im Versuch deceptive-host. Eine echte Subdomain wie notice.volkswagenbank.de und ein bloß ähnlicher Name erfüllen diese Bedingung nicht. Auch die Präfixheuristik kann etwa legitime Proxy- oder Testnamen treffen. Vor jeder Freigabe separat validieren. Ein ICU-Treffer auf fremdem Host ergibt höchstens Review. Verdeckte oder strukturell ungültige Zeichen bleiben Sache des strengen Parsers.

**Mehrfachtreffer.** Nach erfolgreichem Parsing gewinnt ein starker Treffer vor Review, danach folgt next. Die Reihenfolge der Marken darf keine Wirkung haben. Bei DKB und Volkswagen Bank auf dkb.de bleibt der zweite Treffer offen. Eine glaubwürdige Marke ist kein Schutzschild für weitere Namen. Keine Mehrheitsentscheidung und keine automatische Freigabe wegen eines passenden Hosts.

## Fehlalarme und Gegenrisiken

- Avis de livraison, Blue Stripe, Finom étel, Frau Lidl und Bus N26 sind synthetisch legitime Gegenbeispiele. Die engen Muster sind Testhypothesen. Ein Angreifer kann diese Phrasen übernehmen. Darum gewähren sie keinen Posteingang und unterdrücken keine anderen Marken oder späteren Prüfungen.
- N26 mit Zusatz, etwa Service, kann bei exakter Strategie verloren gehen. Unbekannte Titel und Großschreibung allein reichen für ING nicht. Keine persönlichen Namenslisten als Teil des Prototyps.
- VW Financial Services und Volkswagen Financial Services können berechtigte Nichtbank-Kommunikation umfassen. Bei Bedarf nach Gesellschaft und Versandzweck trennen. Ein regionaler Institutsname braucht eigene Nachweise.
- Bei unvollständiger Abdeckung zunächst die diagnostische Gruppe bevorzugen. Weder ein abweichender Dienstleister noch ein fehlender Nachweis begründet allein Spam. Die Entscheidungskosten zusätzlicher Reviews und übersehener Nachahmungen sind gesondert auszuweisen.

## Authentifizierung als spätere Option

Der Prototyp ignoriert alle Dienstleisterkennungen und behaupteten Prüfergebnisse. Die synthetischen Testdienste sind frei erfunden. Geteilte Versandplattformen dürfen grundsätzlich keine Ausnahme für Mandanten erhalten.

Für eine spätere, standardmäßig deaktivierte Auswertung gelten folgende Voraussetzungen.

1. Nur ein kontrolliertes empfangendes System darf Ergebnisse liefern. Vorzugsweise getrennte Metadaten mit eindeutiger Nachrichtenbindung verwenden. Bei Headern muss der Eingangsserver fremde Behauptungen über seine eigene Identität entfernen und eigene Ergebnisse verlässlich kennzeichnen. Ein passender authserv-id-Text allein reicht nicht. Ohne garantierte Vertrauensgrenze bleibt der Zustand unbekannt. Siehe [RFC 8601](https://www.rfc-editor.org/rfc/rfc8601.html).
2. [SPF](https://www.rfc-editor.org/rfc/rfc7208.html) bezieht sich auf den SMTP-Umschlag bzw. HELO. [DKIM](https://www.rfc-editor.org/rfc/rfc6376.html) identifiziert mit d= eine signierende Domain. Bei mehreren Signaturen die Ergebnisse einzeln binden. Keine automatische Gleichsetzung mit dem sichtbaren From.
3. [DMARC](https://www.rfc-editor.org/rfc/rfc9989.html) verlangt eine zum From ausgerichtete erfolgreiche SPF- oder DKIM-Prüfung. Das vertrauenswürdige Ergebnis und dessen Bezugsdomain übernehmen. Keine Nachbildung über einfache String-Endungen. Auch DMARC PASS beweist keine Berechtigung zum Führen einer fremden Marke.
4. Fehlende, widersprüchliche, veraltete oder temporär fehlerhafte Ergebnisse getrennt erfassen. Bei Weiterleitungen mit veränderten Ergebnissen zunächst nur diagnostizieren. Keine automatische Spam- oder Inbox-Entscheidung allein aus FAIL, PASS, Reply-To oder Return-Path. Ein späterer Test muss insbesondere eingeschleuste und doppelte Ergebnisfelder enthalten.

Es gibt keine produktive Authentifizierungsprüfung, keine DNS-Abfragen im Prototyp.
