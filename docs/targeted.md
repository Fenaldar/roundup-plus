# Phase 2.4.3a · Privater Vergleich

Im bestehenden Abschnitt [profile …] sind beide Schalter optional. Erlaubt sind
die JSON-Strings "off" (Standard) und "on". Für den Vergleich bleibt die
bestehende Konfiguration unverändert.

```ini
quotedmime = "off"
invisiblebrands = "off"
```

MIME encoded words innerhalb von quoted strings sind nach RFC 2047 §5
nicht zulässig. quotedmime prüft ausschließlich einen vollständig zitierten
Anzeigenamen aus einem oder mehreren durch Leerraum getrennten, einzeln
gültigen B/Q-Wörtern. Die bisherigen Grenzen für Header, Zeile, From und
MIME-Wort (75 Bytes) gelten weiter. Keine gemischten Klartextteile,
verschachtelten MIME-Marker oder dekodierten Adressstrukturzeichen.
Die einfache einzelne Winkeladresse wird vor dem Dekodieren unabhängig
validiert. Kommentare und komplexe Mailboxformen bleiben beim
Kompatibilitätsversuch ausgeschlossen.

invisiblebrands entfernt nur U+200B, U+200C, U+200D und U+2060 aus einer
temporären Vergleichskopie des validierten UTF-8-Textes vor NFC und der
bestehenden Markenprüfung einschließlich optionaler ICU-Prüfung. Andere
gesperrte Zeichen bleiben gesperrt. Weder Original noch Adresse werden
umgeschrieben. Joiner können sprachlich notwendig sein.

Nur nach einem passenden strengen Parserfehler und genau einem eindeutigen
Treffer einer aktivierten Marke auf einer unautorisierten Domain entsteht
Spam mit brands-quoted, brands-invisible oder brands-quoted-invisible.
Andernfalls bleibt der ursprüngliche Review-Grund erhalten, auch bei
autorisierter Domain, unklarem ING-Titel oder fehlender Prüfung.
Kein Rückfall auf Listen, Suffix oder Standardaktion. Ein Treffer ist
ein Verdachtsmerkmal, kein Nachweis der Absenderidentität.

## Fortsetzungen

Die zehn Befunde mit Feld other belegen keinen sicheren Ausnahmefall.
Auch eine Signatur kann eine gefaltete Liste von Feldnamen enthalten.
Aus dem Präfix allein lässt sich diese Erklärung nicht bestätigen.
Keine Freigabe und keine Umdeutung als neues Feld. Zusätzlich führen
eingerückte Authentication-Results-Präfixe zu Review, auch bei beiden
Schaltern auf off. Die private Diagnose nennt nun auch bekannte DKIM-
und ARC-Felder, das erkannte feste Präfix (fold_target) und das erste
Einrückungszeichen (indent). Unbekannte Feldnamen bleiben other.

## ALL-INKL per SSH

Das bereitgestellte Offline-ZIP als roundup-243a.zip nach
/tmp/roundup-benchmark hochladen. Bash fragt nach den bisherigen
Mailbox-Aliasen und der optionalen experimentellen Liste relativ zu config.
Bei unbekannten Aliasen im bisherigen optimized/summary.csv nachsehen.
Das Skript bricht bei vorhandenem Installationsverzeichnis ab.

```bash
(
  set -eu
  umask 077
  cd /tmp/roundup-benchmark
  B=$PWD/bench
  L="$B/results-labels-CRCkT8Zu/manual.labels"
  OLD="$B/results-243-3CI2fS3C/comparison"
  test -f "$OLD/COMPLETE"
  test -r "$L"
  test -d "$B/config"
  test -d "$B/spam"
  unzip -tq roundup-243a.zip
  mkdir -m 700 code-2.4.3a
  unzip -nq roundup-243a.zip -d code-2.4.3a
  cd code-2.4.3a
  php83 sources/benchmark.php --check
  php83 tests/benchmark.php
  cut -d, -f2 "$OLD/optimized/summary.csv" | sort -u
  read -r -p 'Mailbox-Aliase mit Komma ohne Leerzeichen: ' A </dev/tty
  read -r -p 'Zusätzliche .list-Datei oder leer: ' X </dev/tty
  R=$(mktemp -d "$B/results-243a-XXXXXXXX")
  set -- "$B/config" "$A" "$B/spam" "$R/comparison" -
  if [ -n "$X" ]; then set -- "$@" "$X"; fi
  php83 sources/benchmark.php --compare-targeted --labels "$L" "$@"
  cd "$R/comparison"
  test -f COMPLETE
  pwd
  for v in strict mime fold invisible combined; do
    echo "$v"
    cat "$v/summary.csv"
  done
  if cmp -s strict/summary.csv "$OLD/optimized/summary.csv"; then
    echo 'Summen und Reihenfolge identisch'
  else
    echo 'Vergleichsbestand, Optionen und Reihenfolge prüfen'
  fi
)
```

Nur vollständige Läufe mit COMPLETE auswerten. strict reproduziert 2.4.3.
mime und invisible setzen je einen Schalter bei bisheriger Folding-Prüfung.
fold isoliert die zusätzliche Sperre. combined aktiviert alle drei.
Diese Matrix überschreibt die zwei Profiloptionen nur im Arbeitsspeicher.
Jede Variante behält die bisherigen ICU- und Listenvergleiche bei.

summary.csv trennt Erkennung im Spam-Bestand und Fehlalarme bei legitimen
Nachrichten. review_pct bezieht sich jeweils auf den gesamten Teilbestand.
review-reasons.csv und review-diagnostics.csv zeigen Häufigkeiten und
Einzelfälle. changes.csv enthält nur Unterschiede zu strict einschließlich
reiner Grundwechsel. new_spam und new_inbox je Bestand, Variante, Alias,
Unicode-Modus und Listenoption separat summieren. Neue Spam-Entscheidungen
im legitimen Bestand sind Fehlalarme. Keine Summierung über mehrere
Varianten derselben Nachricht. assignments.csv verbindet die laufinternen
IDs mit den manuellen SHA-256-Zuordnungen. Labels beeinflussen ausschließlich
die Auswertung. Alle Berichte privat halten.
