# Phase 2.4.5a · Offline-Prüfung von Sperrvorschlägen

Ausgangsstand [77426dab](https://github.com/Fenaldar/roundup-plus/commit/77426dab771a341e94cf2b448baddcad92ffd2da) auf [feature/phase-2](https://github.com/Fenaldar/roundup-plus/tree/feature/phase-2), [PR 2](https://github.com/Fenaldar/roundup-plus/pull/2). Die [Implementierung](https://github.com/Fenaldar/roundup-plus/commit/744fda349a9331201b4dc5e926220509147dcfe5) erweitert ausschließlich den Offline-Benchmark. Parser, Profil-Engine, Markenentscheidungen, produktive Installation, Checkpoints, Transport, aktive Listen und v3.0.0 bleiben unverändert.

## Ergebnis

Die Analyse liefert lokale Beobachtungen, strukturelle Konflikte und isolierte Vergleichsläufe. Sie akzeptiert nur den expliziten Entwicklungsmodus. Keine Auswahl aktiviert eine Regel. Der Prüfablauf trennt statistische Beobachtungen, geeignete experimentelle Kandidaten und eine manuell geprüfte Teilmenge.

- [Aufruf, Bewertung und Ergebnisdateien](blacklist-analysis.md)
- [Sicherheitsgrenzen, PSL, Lizenz und Validierung](blacklist-safety.md)
- [Synthetischer Testkatalog](blacklist-tests.md)
- [Separate Installation und spätere private Phasen](all-inkl-245.md)

## Technische Nachweise

[Push-CI](https://github.com/Fenaldar/roundup-plus/actions/runs/51284233040) und [PR-CI](https://github.com/Fenaldar/roundup-plus/actions/runs/51284240049) der Implementierung waren erfolgreich. Beide verwenden den vorhandenen Workflow. Der Benchmark bestand unter PHP 8.3.37 mit ICU 72.1 und PHP 8.3.6 mit ICU 74.2. Die Tests umfassen die bestehenden 120 synthetischen Nachrichten mit 1.440 Entscheidungen sowie die zusätzliche Blacklist-Suite. Die Profiltests meldeten 1.399 Prüfungen mit und 218 ohne die optionalen Unicode-Erweiterungen. Die vier Senderkombinationen ergaben 284, 284, 272 und 272 erfolgreiche Prüfungen. Die älteren Markenserien mit 238 und 80 Fällen, beide Konfigurationsläufe mit je 72 Prüfungen, 87 Grundprüfungen, sieben Loopback-Szenarien und 27 lokale TLS-Verschiebeszenarien bestanden. Die CI prüft auch den unveränderten Inhalt des Installationspakets. Der Release-Job bleibt übersprungen.

Die private CLI setzt Unix-Rechte, Verzeichnissperren und kanonische Pfade voraus. Ein lokaler Windows-Lauf kann diese Prüfungen nicht ersetzen. Andere ICU-Daten können die Unicode- und Markenbefunde beeinflussen. Vor jedem Vergleich Versionen und Manifest kontrollieren.

## Offene Arbeit

Ausschließlich synthetische Nachrichten wurden ausgewertet. Für die spätere Phase 2.4.5b sind das Schutzinventar und die tatsächliche 594/582/12-Aufteilung zu bestätigen. In 2.4.5c bleiben Grenzwerte, tolerierbare Reichweiten und die manuelle Auswahl offen. Es gibt keine Aussage über den privaten Zugewinn, keine produktive Empfehlung und kein Validierungsergebnis. Die 1.169 separaten Nachrichten bleiben unberührt. Frühere SSH-abhängige Arbeiten 2.4.3a und 2.4.4c.2 sind davon unabhängig.
