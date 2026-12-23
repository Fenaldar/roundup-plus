# ALL-INKL · Phase 2.4.5b und 2.4.5c

Erst nach Wiederherstellung des Zugangs und ausdrücklichem Start der jeweiligen Phase ausführen. Die folgenden Blöcke sind für dieselbe Bash-Sitzung vorgesehen. Keine Verbindung zu einem Postfach. Keine Änderung der bisherigen Installation. Archiv und zugehörige SHA-256-Datei vorab privat unter den unten genannten Namen in den bestehenden Arbeitsbereich übertragen. Den Hash zusätzlich mit dem Abschlussbericht vergleichen.

## 1 · Separate Installation

```bash
set -euo pipefail
umask 077
B=/tmp/roundup-benchmark
CODE="$B/code-2.4.5a"
ZIP=roundup-245a.zip
cd "$B"
test "$(pwd -P)" = "$B"
test "$(stat -c %a .)" = 700
test -O .
test -f "$ZIP" && test ! -L "$ZIP" || exit 1
sha256sum -c "$ZIP.sha256"
unzip -tq "$ZIP"
mkdir -m 700 "$CODE"
unzip -nq "$ZIP" -d "$CODE"
cd "$CODE"
cat COMMIT
```

Ein vorhandenes Ziel beendet den Block. Für spätere Sitzungen bei bereits geprüfter Installation nur B und CODE wie oben setzen, `umask 077` und `cd "$CODE"` ausführen. Kein erneutes Entpacken.

## 2 · Umgebung

```bash
command -v php83
php83 sources/benchmark.php --check
php83 -r 'exit(PHP_INT_SIZE===8 && extension_loaded("zip") && function_exists("proc_open") ? 0 : 1);'
php83 -r 'echo "memory_limit ",ini_get("memory_limit"),PHP_EOL;'
df -h "$B"
find sources tests -name '*.php' -print0 | xargs -0 -n1 php83 -l
```

Erforderlich sind PHP CLI ab 8.3, 64 Bit, iconv, intl mit ICU, mbstring und für die ZIP-Tests zip. Die synthetische CLI-Suite benötigt Unterprozesse und ein beschreibbares privates temporäres Verzeichnis. Bei abweichenden PHP- oder ICU-Versionen die Versionen protokollieren und sämtliche folgenden Tests bestehen lassen.

## 3 · Synthetische Regression

```bash
php83 tests/phase-2/config.php
php83 tests/benchmark.php
```

Die reduzierte Installation enthält die Konfigurations-, Marken- und Benchmarktests. Die vollständige Repository-CI prüft zusätzlich die produktionsnahen Regressionen. Bei einem Fehler hier abbrechen.

## 4 · Phase 2.4.5b vorbereiten und messen

Die Abfragen erwarten die tatsächlich vorhandenen absoluten Pfade. Kein Suchlauf. Nur den Entwicklungsbestand mit 594 eindeutigen Nachrichten angeben. Die vorhandene SHA-256-Datei ordnet 12 davon manuell als legitim ein. Die übrigen 582 bleiben vorläufig Spam. Keinen weiteren legitimen Bestand dazumischen. Die Schutzliste ist eine separat vorbereitete JSON-Datei nach [Sicherheitsanleitung](blacklist-safety.md). Als Zusatzliste den einfachen Namen innerhalb von CONFIG_DIR angeben, beispielsweise extra.list.

```bash
read -r -p 'Absoluter Pfad zu CONFIG_DIR (0700) > ' CFG
read -r -p 'Entwicklungsdaten SPAM (EML, ZIP oder ZIP-Verzeichnis) > ' DEV
read -r -p 'Bestehende manuelle .labels-Datei > ' LABELS
read -r -p 'Private Schutzdatei protected.list > ' PROTECTED
read -r -p 'Name der vorhandenen Zusatzliste in CONFIG_DIR > ' EXTRA
test -f "$CFG/profiles.conf"
test -f "$CFG/$EXTRA"
test -f "$LABELS"
test -f "$PROTECTED"
test -e "$DEV"
R=$(mktemp -d "$B/analysis-245.XXXXXXXX")
printf 'Privates Arbeitsverzeichnis %s\n' "$R"
BASE=(php83 "$CODE/sources/benchmark.php" --analyze-blacklist --development
      --labels "$LABELS" --protected "$PROTECTED" --thresholds 2,3,5,10)
check245() {
    test -f "$1/COMPLETE" || return 1
    php83 -r '
    $m=json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR);
    $c=$m["classification_counts"];
    if ($m["unique_messages"]!==594 || $c["spam"]["dataset"]!==582
        || $c["legitimate"]["manual"]!==12) exit(1);
    echo "594 / 582 / 12 OK",PHP_EOL;
    ' "$1/run-manifest.json"
}
"${BASE[@]}" --strategy nine --variants existing-extra \
  "$CFG" A,C "$DEV" "$R/check" - "$EXTRA"
check245 "$R/check"
"${BASE[@]}" --strategy nine --private --variants existing-extra,conservative,extended \
  "$CFG" A,C "$DEV" "$R/review" - "$EXTRA"
check245 "$R/review"
```

Bei Abweichungen die Zuordnung und Eingaben privat klären. Die Ordner unter R werden ausschließlich neu angelegt. Bei einer Wiederholung ein neues R erzeugen.

## 5 · Vorschläge prüfen

```bash
cd "$R/review"
cat comparison.md
cat incremental-detection.csv threshold-comparison.csv
cat whitelist-conflicts.csv protected-domains.csv blacklist-overlap.csv
cat address-candidates.csv domain-candidates.csv tree-candidates.csv
cat campaign-summary.csv candidate-overlap.csv
cat private-review.csv
php83 -r 'foreach(json_decode(file_get_contents("candidate-blacklist.list"),true,4,JSON_THROW_ON_ERROR) as $i=>$v) echo $i+1," ",$v,PHP_EOL;'
```

Nur in einer privaten Sitzung ausgeben. Keine Klartexte, Pfade oder Terminalprotokolle weitergeben. Die lokale ID aus private-review.csv verbindet Beobachtung, Umfang und Konflikte. Ausschlüsse nicht übernehmen. Vor allem bei C neue Erkennung, gemeinsame Kampagnen, bestehende Deckung und mögliche Folgen für künftige legitime Absender prüfen. Bei gleicher Wirkung den engeren Eintrag wählen. Ohne vertretbare Auswahl hier enden.

## 6 · Phase 2.4.5c · Manuelle Auswahl

Die Nummern aus der vorigen Ausgabe einzeln prüfen. Danach die gewünschten Nummern durch Leerzeichen getrennt eingeben. Keine Freitexteinträge. Die Datei entsteht außerhalb der Konfiguration.

```bash
read -r -p 'Geprüfte Nummern > ' NUMBERS
php83 -r '
$a=json_decode(file_get_contents($argv[1]),true,4,JSON_THROW_ON_ERROR);
$s=[];
foreach (preg_split("/ +/",trim($argv[2])) as $n) {
    if (!preg_match("/^[1-9][0-9]*$/D",$n) || !isset($a[$n-1])) exit(1);
    $s[$n]=$a[$n-1];
}
sort($s,SORT_STRING);
$data=json_encode($s,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
$f=fopen($argv[3],"xb");
if (!$f || fwrite($f,$data)!==strlen($data) || !fclose($f)) exit(1);
' "$R/review/candidate-blacklist.list" "$NUMBERS" "$R/selected.list"
sha256sum "$R/selected.list"
```

## 7 · Vergleich und Festschreibung

```bash
cd "$CODE"
V=existing-extra,address-only,exact-only,tree-only,conservative,extended
"${BASE[@]}" --strategy nine --private --variants "$V,selected" --selected "$R/selected.list" \
  "$CFG" A,C "$DEV" "$R/nine" - "$EXTRA"
check245 "$R/nine"
cmp "$R/selected.list" "$R/nine/selected-blacklist.list"
cat "$R/nine/comparison.md" "$R/nine/incremental-detection.csv"
cat "$R/nine/variant-overlap.csv" "$R/nine/false-positives.csv"
cat "$R/nine/run-manifest.json"
for strategy in all word context observe; do
    "${BASE[@]}" --strategy "$strategy" --variants "$V" \
      "$CFG" A,C "$DEV" "$R/$strategy" - "$EXTRA"
    check245 "$R/$strategy"
    cat "$R/$strategy/comparison.md"
done
( set -C; sha256sum "$R/selected.list" "$R/nine/run-manifest.json" > "$R/frozen.sha256" )
sha256sum -c "$R/frozen.sha256"
```

Für eine zusätzliche Strategie mit vorhandenen privaten Änderungen optional diesen Block verwenden.

```bash
read -r -p 'Verzeichnis mit brands.conf > ' BRANDS
read -r -p 'domains oder aliases > ' STRATEGY
case "$STRATEGY" in domains|aliases) ;; *) exit 1 ;; esac
"${BASE[@]}" --strategy "$STRATEGY" --brand-dir "$BRANDS" --variants "$V" \
  "$CFG" A,C "$DEV" "$R/$STRATEGY" - "$EXTRA"
check245 "$R/$STRATEGY"
cat "$R/$STRATEGY/comparison.md"
```

Die Zusatzläufe bilden jeweils eigene Kandidaten. Zum Vergleich einer identischen Auswahl jeweils `--variants "$V,selected" --selected "$R/selected.list"` mit neuem Ziel verwenden. Falls eine Regel bei dieser Strategie nicht mehr zulässig ist, scheitert der Lauf bewusst. Keine neue Auswahl unter demselben Namen erzeugen. Alle Dateien vor der Bereinigung von /tmp privat sichern. Keine Übernahme in aktive Listen. Kein Aufruf mit den 1.169 Validierungsnachrichten.
