# Phase 2.4.3 · Private Review-Diagnose

## Start auf ALL-INKL

Nur in der privaten SSH-Sitzung ausführen. Die Pfade setzen das bestehende
eigene, geschützte Verzeichnis unter /tmp voraus. /tmp kann geleert werden.
Private Daten außerhalb des Webroots halten. Keine Rechte fremder Dateien
ändern. Keine Nachrichten oder Berichte an GitHub, CI oder externe Dienste
übertragen. Der Vergleich benötigt weder IMAP noch Zugangsdaten.

Die neue Softwaredatei roundup-review-2.4.3.zip unter
/tmp/roundup-benchmark ablegen. Nur dieses vertrauenswürdige Programmpaket
entpacken. Das bisherige code-Verzeichnis bleibt unverändert. Die folgenden
Bash-Befehle brechen ab, wenn code-2.4.3 bereits existiert. Für weitere
Vergleiche danach den Block unter „Neuen Vergleich ausführen“ wiederholen.

```bash
(
  set -eu
  umask 077
  cd /tmp/roundup-benchmark
  test -d code && test -d bench/config || exit 1
  mkdir -m 700 code-2.4.3
  unzip -nq roundup-review-2.4.3.zip -d code-2.4.3
  cd code-2.4.3
  php83 sources/benchmark.php --check
  php83 tests/benchmark.php
)
```

Die Ausgabe von --check muss vor dem Vergleich die gewünschte PHP- und
ICU-Version sowie ZIP-Unterstützung bestätigen. Für den Selbsttest wird
proc_open benötigt. Die Testdateien entstehen in einem eigenen temporären
Verzeichnis und enthalten ausschließlich synthetische Nachrichten.

## Ursachen aus dem bisherigen Lauf nachzählen

Nach der Installation lässt sich jede abgeschlossene alte Ausgabe separat
lesen. Der Befehl greift ausschließlich auf die vorhandene lokale
samples.csv und die Fertigmarkierung des jeweiligen Laufs zu.

```bash
(
  set -eu
  cd /tmp/roundup-benchmark/code-2.4.3
  for D in /tmp/roundup-benchmark/bench/results-*; do
    [ -f "$D/COMPLETE" ] && [ -f "$D/samples.csv" ] || continue
    printf '\n%s\n' "$D"
    php83 sources/benchmark.php --count-reviews "$D"
  done
)
```

samples und decisions zählen ausschließlich den Spam-Bestand.
review_any zählt IDs mit mindestens einem Review, review_all diejenigen
mit Review in jeder aufgezeichneten Variante. Die Ursachen werden pro
Sample-ID und Grund einmal gezählt. Unbekannte Kategorien erscheinen
als other. Den passenden Lauf anhand der Gesamtzahlen identifizieren.
Bei getrennten Läufen beginnen IDs erneut. Keine überlappenden Bestände
addieren. Fehlende alte Berichte lassen sich nur durch einen neuen Vergleich
annähern. Die folgenden Befehle verändern weder Eingaben noch alte Berichte.

## Neuen Vergleich ausführen

Für die Vergleichbarkeit dieselben Mailbox-Aliasse und denselben
experimentellen Listendateinamen wie im bisherigen Lauf eingeben.
Den Dateinamen relativ zu bench/config angeben. Ohne Zusatzliste leer
lassen. Der optionale Bestand legitimer Nachrichten darf nicht in der
Spam-Sammlung liegen. Für diesen Bestand einen absoluten Pfad angeben
oder leer lassen. Der Befehl erzeugt für jeden Lauf ein neues Verzeichnis.

```bash
(
  set -eu
  umask 077
  cd /tmp/roundup-benchmark/code-2.4.3
  B=/tmp/roundup-benchmark/bench
  read -r -p 'Mailbox-Aliasse wie im alten Lauf, durch Kommas getrennt: ' A </dev/tty
  read -r -p 'Zusätzliche .list-Datei oder leer: ' X </dev/tty
  read -r -p 'Absoluter Pfad zu legitimen EMLs oder ZIP, sonst leer: ' H </dev/tty
  R=$(mktemp -d "$B/results-243-XXXXXXXX")
  set -- "$B/config" "$A" "$B/spam" "$R/comparison" "${H:--}"
  if [ -n "$X" ]; then set -- "$@" "$X"; fi
  php83 sources/benchmark.php --compare-review "$@"
  test -f "$R/comparison/COMPLETE"
  printf 'Private Ergebnisse in %s\n' "$R/comparison"
  for V in baseline optimized; do
    printf '\n%s\n' "$V"
    cat "$R/comparison/$V/summary.csv"
    grep -F ',"*","*","*",' "$R/comparison/$V/review-reasons.csv" || true
  done
)
```

Die Aliasse und der Name der experimentellen Liste sind nicht Teil des
Programmpakets. Der neue Vergleich liest keine alten Ergebnisse ein. Verzeichnisse müssen 0700 und Dateien 0600 haben. Bei Fehlern
keine Teilergebnisse verwenden. Ein neuer Versuch erzeugt einen neuen Pfad.

## Manuelle Klassifizierung

Für einen korrigierten Lauf die folgenden Befehle in derselben privaten
Bash-Sitzung ausführen. Die Klassifizierung gilt nur für die Auswertung.
Sie verändert keine Entscheidung, aktiviert keine Regeln und führt nie zu
einer Freigabe des Absenders oder einer ganzen Domain.

### 1. Inventar anlegen

```bash
umask 077
cd /tmp/roundup-benchmark/code-2.4.3
B=/tmp/roundup-benchmark/bench
I=$(mktemp -d "$B/results-labels-XXXXXXXX")
read -r -p 'Optionaler legitimer Bestand, absoluter Pfad oder leer: ' H </dev/tty
(
  set -eu
  test -n "$I"
  set -- "$B/spam" "$I/index"
  if [ -n "$H" ]; then set -- "$@" "$H"; fi
  php83 sources/benchmark.php --inventory "$@"
  test -f "$I/index/COMPLETE"
  printf 'Privates Inventar: %s\n' "$I/index/inventory.csv"
)
```

Die private inventory.csv offline als Text ansehen. Über source die
manuell geprüften Nachrichten identifizieren. source_id ist nur eine
laufabhängige Nummer. Ausschließlich den 64-stelligen Wert aus sha256
verwenden. duplicate_of verweist bei identischen Kopien auf den ersten
Eintrag. Auch Dateinamen und Hashes vertraulich behandeln.

Der Hash umfasst alle unveränderten EML-Bytes einschließlich Header,
Leerzeile, Body und eingebetteter Anhänge. Bei ZIPs zählen die entpackten
Bytes des Eintrags. Der Inhalt wird blockweise gelesen und weder interpretiert
noch gespeichert. Umbenennen und erneutes Verpacken ändern den Hash nicht.
Andere Zeilenenden oder geänderte Header ergeben einen anderen Hash.

### 2. Private Liste erzeugen

Pro eindeutig bestätigter legitimer Nachricht den SHA-256-Wert aus dem
Inventar einfügen. Mit einer leeren Zeile abschließen. Die Abfrage schreibt
die Werte nicht in die Shell-Historie. Eine vorhandene Datei wird nicht
überschrieben. Die Liste kann später mit einem lokalen Texteditor geprüft
und um explizite spam-Zeilen ergänzt werden.

```bash
L="$I/manual.labels"
(
  set -euC
  test -n "$I" && test -f "$I/index/COMPLETE" || exit 1
  exec 3>"$L"
  while read -r -p 'SHA-256 für legitimate, leer zum Beenden: ' S </dev/tty; do
    [ -n "$S" ] || break
    [[ "$S" =~ ^[0-9a-fA-F]{64}$ ]] || { echo 'Ungültiger Hash, Liste prüfen.'; exit 1; }
    printf '%s legitimate\n' "$S" >&3
  done
  exec 3>&-
  printf 'Eindeutige markierte Nachrichten: '
  tr 'A-F' 'a-f' < "$L" | sort -u | wc -l
)
```

Dateiformat ist UTF-8 ohne BOM, Endung .labels, maximal 1 MiB und
Dateimodus 0600. Jede Datenzeile enthält SHA-256, Leerraum und genau
spam oder legitimate. Nur Leerzeilen und ganze Kommentarzeilen mit #
werden ignoriert. Keine Adressen, Domains oder Betreffzeilen eintragen.
Die private Datei bleibt außerhalb von Git.

### 3. Beide Parser mit derselben Liste prüfen

```bash
(
  set -eu
  test -s "$L"
  read -r -p 'Bisherige Mailbox-Aliasse, durch Kommas getrennt: ' A </dev/tty
  read -r -p 'Zusätzliche .list-Datei oder leer: ' X </dev/tty
  R=$(mktemp -d "$B/results-243-XXXXXXXX")
  set -- "$B/config" "$A" "$B/spam" "$R/comparison" "${H:--}"
  if [ -n "$X" ]; then set -- "$@" "$X"; fi
  php83 sources/benchmark.php --compare-review --labels "$L" "$@"
  test -f "$R/comparison/COMPLETE"
  printf 'Neue private Auswertung: %s\n' "$R/comparison"
  for V in baseline optimized; do
    printf '\n%s\n' "$V"
    cat "$R/comparison/$V/summary.csv"
    grep -F ',"*","*","*",' "$R/comparison/$V/review-reasons.csv" || true
  done
)
```

Ohne --compare-review läuft der normale Detailbenchmark mit derselben
Klassifizierung. Dieser schreibt auch das private samples.csv mit Adressen
und Betreffzeilen. Ohne --labels bleibt die bisherige Zählweise je Datei
erhalten. Für einen reinen Vergleich mit dem ursprünglichen Lauf daher
den unklassifizierten Vergleich und die korrigierte Auswertung trennen.

### Regeln und Auswertung

* Eine explizite Zuordnung gilt vor der ursprünglichen Bestandszuordnung.
  Ohne Eintrag gilt der Eingabebestand. Mit --labels zählt jeder identische
  EML-Inhalt genau einmal über beide Bestände. Das gilt auch bei leerer
  Liste. Gleichlautende Zuordnungen sind unschädlich.
* Unbekannte Hashes, ungültige Werte, widersprüchliche Einträge oder ein
  identischer Inhalt in beiden Beständen ohne explizite Entscheidung
  stoppen den Lauf als Konfigurationsfehler. Ohne COMPLETE darf kein
  Teilbericht ausgewertet werden.
* assignments.csv ordnet jede Quelle dem Hash, der wirksamen Klasse, der
  neuen Sample-ID und dem Status counted oder duplicate zu. Die erste
  Kopie wird ausgewertet. Für Vergleiche zwischen Läufen den Hash verwenden.
  Beide Parser erhalten die gleichen eindeutigen Nachrichten.
* detection_pct ist der Spam-Anteil unter den tatsächlich als Spam
  klassifizierten Nachrichten. false_positive_pct ist der Spam-Anteil unter
  den als legitim klassifizierten Nachrichten. Reviews bleiben im Nenner
  und zählen in keiner der beiden Quoten als Spam. Fehlt eine Klasse,
  entfällt deren Ergebniszeile. Ein gezielt ausgewählter Bestand früherer
  Fehlalarme ist keine repräsentative Stichprobe für die allgemeine
  Fehlalarmquote.

## Eingaben und Vergleich

Der optionale Schalter --compare-review akzeptiert die gleichen Argumente
wie der [private Benchmark](private-benchmark.md). Als Bestand sind ein
einzelnes ZIP, ein flaches EML-Verzeichnis oder ein Verzeichnis mit bis
zu 64 ZIPs zulässig. Keine Mischung aus ZIPs und EMLs im selben Ordner.
Für mehrere Archive gelten 2.000 Einträge und 512 MiB entpackte Daten
insgesamt. Die übrigen Größen-, Pfad-, CRC- und Kompressionsprüfungen
bleiben aktiv. Es wird nichts extrahiert. Doppelte Nachrichten in
verschiedenen Archiven werden separat gezählt.

Pro Datei wird derselbe unveränderte Headerblock im selben Prozess mit
derselben Konfiguration ausgewertet. baseline wählt die Grammatik von
214abe4 innerhalb des gemeinsamen Parsers, optimized die aktuelle Grammatik.
Es handelt sich um einen kontrollierten Vergleich der beiden Syntaxänderungen.
Für einen historischen Binärvergleich bleibt die alte Installation separat
erhalten. Jede neue Parseränderung muss den Vergleichsmodus erneut prüfen.
Samples werden je Bestand nach Archiv- und Dateinamen sortiert. IDs sind
innerhalb dieses Vergleichs stabil. Geänderte Bestände können andere IDs
erhalten. Bei mehreren ZIPs enthält source auch den Archivnamen.

Beide Ergebnisverzeichnisse enthalten jeweils drei private CSV-Dateien.

| Datei | Auswertung |
| --- | --- |
| summary.csv | Je Bestand, Alias, Profil, Unicode-Modus und Listenvariante die Gesamtzahl, spam, inbox, review, Erkennungsquote, Fehlalarmquote, Differenzen und review_pct |
| review-reasons.csv | Häufigkeiten pro Grund und Variante. Drei Sterne in den Variantenfeldern bedeuten eindeutige Sample-IDs je Bestand und Grund über alle Varianten |
| review-diagnostics.csv | Nur Review-Entscheidungen, mit Sample-ID, Quelle, Variante, Grund, Stufe, Header, Position, Merkmalen, auffälligen Codepoints und technischer Erklärung |

Bei einem Sample mit unterschiedlichen Gründen kann es mehrere Sternzeilen
betreffen. Sternzeilen nie mit Einzelvarianten summieren. Die Gesamtzahl der
Nachrichten steht in total einer Variante. spam + inbox + review = total.
Die Erkennungsquote zählt nur spam im Spam-Bestand, die Fehlalarmquote
nur spam im legitimen Bestand. Die Review-Quote ist review / total.
Eine fehlende Vergleichspopulation liefert keine Fehlalarmquote. Vor jeder
Bewertung die Gesamtzahl sowie die Alias- und Listenauswahl vergleichen.

Es gibt im Diagnosemodus kein samples.csv, keine Ausgabe von Betreff,
Adresse, Anzeigename oder Originalheader und keinen Rohdatenexport.
Dateinamen können privat sein. Die CSV-Dateien offline als Text öffnen.
Nur bei einer Review-Entscheidung wird der Produktionsparser mit einer
Diagnosespur erneut ausgeführt. Die Spur speichert keine Headerwerte.
Unbekannte Feldnamen erscheinen als other. line und byte zählen ab eins
im Originalheader. unfolded token byte bezeichnet den Tokenanfang im
entfalteten, außen getrimmten From-Wert. Leere Positionen sind unbekannt.
fold, quote, comment und mime sind Indizien im geprüften From-Präfix.
Ein abgewiesener Fold setzt fold auch bei anderen Feldern. Bis zu zwölf
verschiedene auffällige Codepoints aus From und geprüften MIME-Teilen sind
Hinweise, kein Nachweis einer Manipulation. invalid-utf8 hat keine sichere
Codepoint-Darstellung. Eine unvollständige oder übergroße Eingabe kann
schon vor der Feldanalyse scheitern.

## Parserprüfung und Grenzen

* [RFC 5322 §§ 2.2.3 und 3.2](https://www.rfc-editor.org/rfc/rfc5322.html#section-2.2.3)
  erlaubt gefaltete Felder, Kommentare und quoted pairs. Das Entfernen
  des CRLF lässt den folgenden Leerraum stehen. Gültige zitierte Namen,
  maskierte Anführungszeichen und Backslashes sowie verschachtelte
  Klartextkommentare funktionierten bereits. Neue Tests sichern sie ab.
* [RFC 2047 § 5](https://www.rfc-editor.org/rfc/rfc2047.html#section-5)
  erlaubt encoded words in Kommentaren. Die bisherige pauschale Sperre
  betraf auch eindeutige Fälle. Der Parser validiert nun einzelne,
  korrekt getrennte Wörter in flachen Kommentaren und verwirft den
  Kommentar danach. Kodierte Strukturzeichen, verschachtelte oder maskierte
  MIME-Kommentare bleiben im Review. Kommentare erteilen keine Berechtigung.
  In quoted strings und Adressen bleibt die Sperre bestehen.
* [RFC 2231 § 5](https://www.rfc-editor.org/rfc/rfc2231.html#section-5)
  ergänzt den Zeichensatz um eine optionale Sprachangabe. Unterstützt
  werden zwei oder drei Sprachbuchstaben, optional vier Schriftbuchstaben
  und optional zwei Regionsbuchstaben oder drei Regionsziffern. Die Angabe
  ändert weder Zeichensatz noch Dekodierung. Das 75-Byte-Limit umfasst sie.
* [RFC 6532 § 3](https://www.rfc-editor.org/rfc/rfc6532.html#section-3)
  erlaubt UTF-8 an zusätzlichen Stellen. Anzeigenamen werden nach dem
  Zusammensetzen NFC-normalisiert. Ein nicht kanonischer lokaler Adressteil
  wird nicht automatisch umgeschrieben. Unsichtbare Formatzeichen,
  Steuerzeichen und Bidi-Manipulationen bleiben gesperrt. Auch legitime
  Namen können dadurch eine Prüfung benötigen.
* Mehrere Mailboxen können nach RFC zulässig sein, sind aber für diese
  Ein-Mailbox-Regel nicht eindeutig. Gruppen, Adressliterale, veraltete
  Routen, unbekannte Zeichensätze und manche syntaktisch zulässigen
  Fortsetzungen bleiben außerhalb des unterstützten Teilbereichs.
  Eine wie ein neuer Header aussehende Fortsetzung kann auch harmloser Text
  sein. Die Sperre bleibt wegen unterschiedlicher Parserinterpretationen.
  Doppelte From-Felder, beschädigte MIME-Wörter, offene Zitate und
  unzulässige Adressen führen weiterhin zum Review.

Ohne private Originale lässt sich keine konkrete frühere Ablehnung sicher
diesen Änderungen zuordnen. Eine Kategorie allein beweist weder einen
Parserfehler noch eine absichtliche Täuschung.

## Konzept für spätere IMAP-Verarbeitung

Heute bleibt die simulierte UID-Barriere unverändert. Dieses Konzept
aktiviert weder IMAP noch einen neuen Checkpoint.

| Strategie | Vorteil | Risiko oder Voraussetzung |
| --- | --- | --- |
| An erster Review-UID anhalten | Einfache Reihenfolge und Wiederaufnahme | Spätere UIDs warten auf manuelle Klärung |
| Original im Posteingang belassen und offene UIDs separat führen | Unabhängige spätere Nachrichten können bearbeitet werden | Dauerhaftes, transaktionales Journal und zusätzlicher Speicher nötig |
| Manuell bestätigtes Belassen | Eindeutige Entscheidung ohne Nachrichtenänderung | Identitätsprüfung und Operatoraufwand |
| Optionale Quarantäne | Getrennter Prüfbestand | Zusätzlicher Schreibvorgang mit Kopier-, Rechte- und Duplikatrisiko |

Empfehlung für eine spätere Integration ist ein privates Journal je
physischer Quelle. Vor jeder Folgeaktion unter exklusiver Sperre Quelle,
UIDVALIDITY, UID, unveränderliche Nachrichtenidentität, Richtlinienrevision,
Grund, Zeitpunkt und Zustand dauerhaft speichern. Den Scanfortschritt vom
bestätigten zusammenhängenden Abschluss trennen. Der bestätigte Checkpoint
darf keine offene UID überspringen. Spätere bestätigte Einzelaktionen nur
im Journal merken und beim Neustart nicht wiederholen. Erst nach Klärung
aller Lücken den zusammenhängenden Fortschritt atomar nachziehen. Bei
fehlendem Journal, widersprüchlicher Identität, UIDVALIDITY-Wechsel oder
Schreibfehler stoppen und manuell abgleichen.

Ein Parser-Review vor jedem Schreibversuch darf nach sicherer Journalsicherung
später unabhängig behandelt werden. Original und Flags bleiben unverändert.
Eine manuelle Freigabe erfordert erneuten Identitätsabgleich und protokolliert
Operator, Zeit und Entscheidung ohne Headertext. Eine verschwundene UID gilt
nicht automatisch als Erfolg. Quarantäne nur nach ausdrücklicher Aktivierung
und eindeutiger Zielprüfung. Vor jeder Entfernung den Zielbestand verifizieren
und alle bisherigen UIDPLUS-, CONDSTORE- und Wiederanlaufregeln einhalten.

Ein unklarer Transportstatus nach möglicher Serveraktion ist eine eigene
Sperre. Keine automatische Wiederholung, Löschung, Freigabe oder Behandlung
als Parser-Review. Quelle bis zur Rekonstruktion anhand belastbarer
Serverbelege blockieren. Ein lokales Journal allein garantiert keine
genau einmalige Ausführung auf dem Server.
