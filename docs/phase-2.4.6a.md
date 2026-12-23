# Phase 2.4.6a · Optionale Betreff- und Inhaltsprüfung

Von [d65b773](https://github.com/Fenaldar/roundup-plus/commit/d65b77349b3714a1fb8e70605b153dcf30c46111) auf [feature/phase-2](https://github.com/Fenaldar/roundup-plus/tree/feature/phase-2), [PR 2](https://github.com/Fenaldar/roundup-plus/pull/2). Die [Implementierung](https://github.com/Fenaldar/roundup-plus/commit/870fa85ce12b985deb9fc1c93ba9c68177d7e670) ergänzt die bestehende Offline-CLI. Die abschließende Härtung prüft die benötigten Funktionen vor dem Lauf und weist doppelte JSON-Schlüssel zurück.

## Fachlicher Umfang

Die Diagnose lässt die Aktion unverändert. Im Vergleich lassen sich Betreff, Text, Links, Struktur, Anhänge, kombinierte Hinweise, Punkteschwellen und ein technischer Review getrennt messen. Eine einzige Parser- und Markenentscheidung je Postfach und Nachricht bleibt die Referenz. Die Whitelist-Modelle sind ausschließlich Versuchsanordnungen. Kein Modus bewertet einen Analysefehler allein als Spam.

- [Aufruf, Schnittstellen und Berichte](content-analysis.md)
- [Gewichte, Regel-IDs und privates JSON](content-rules.md)
- [Datenschutz, Normalisierung und Grenzen](content-safety.md)
- [Synthetische Fälle und erwartete Summen](content-tests.md)
- [Separate Installation und Befehle für 2.4.6b und 2.4.6c](all-inkl-246.md)

## Prüfung und Abgrenzung

[Push-CI](https://github.com/Fenaldar/roundup-plus/actions/runs/51288125042) und [PR-CI](https://github.com/Fenaldar/roundup-plus/actions/runs/51288132964) der Implementierung bestanden einschließlich der bisherigen Regressionen. Benchmark unter PHP 8.3.37 mit ICU 72.1 und PHP 8.3.6 mit ICU 74.2. PHP 8.3.37 mit ICU 74.2 auf ALL-INKL ist vor Ort zu überprüfen. Der CLI-Check und die Erweiterungsprüfung in der Anleitung gehören zur Vorbereitung. Die vollständigen Paket- und CI-Nachweise des jeweiligen Endstands stehen im separaten Abschlussbericht.

Die produktive Version v3.0.0, ihre Installation, die Filterreihenfolge, der strikte From-Parser, Markenregeln, AdditionalChecks, aktive Listen und Checkpoints bleiben unverändert. Ausschließlich synthetische Tests. Keine SSH-Verbindung, keine produktiven IMAP-Aktionen, keine versendeten Testnachrichten. Die bisherigen privaten Läufe 2.4.3a, 2.4.4c.2, 2.4.5b und 2.4.5c bleiben offen.

## Offene Entscheidungen

In 2.4.6b zunächst die Technikfehler und Merkmalsabdeckung im Entwicklungsbestand untersuchen. Für C zusätzliche Erkennung separat prüfen. In 2.4.6c private Hypothesen mit unabhängigen Kontrollvarianten messen. Die 582 vorläufigen Zuordnungen sind unsicher. Zwölf legitime Fälle erlauben keine belastbare Aussage zur Sicherheit geschäftlicher Korrespondenz. Regeln, Schwellen, Freigabepriorität, Umgang mit Fehlern und eine spätere vertrauenswürdige Authentifizierung bleiben offen.

Die 1.169 separaten Nachrichten sind für 2.4.7 reserviert. Entwicklung und Validierung räumlich trennen. Vor der ersten unabhängigen Auswertung einen unveränderlichen Regel- und Konfigurationsstand festlegen. Jede Optimierung anhand der Validierung verbraucht diesen Bestand.
