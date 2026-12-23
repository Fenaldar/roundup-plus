# ALL-INKL · Inhaltsanalyse in 2.4.6b und 2.4.6c

Die Blöcke erst nach Freigabe der jeweiligen Phase in einer privaten Bash-Sitzung ausführen. Kein SSH-Befehl, kein IMAP und kein Mailversand erforderlich. Die bestehende Installation bleibt unverändert. ZIP und SHA-256-Datei vorab unter den folgenden Namen in den bestehenden privaten Arbeitsbereich übertragen. Den Hash zusätzlich mit dem separat aufbewahrten Abschlussbericht vergleichen.

## 1 · Installation in ein neues Ziel

```bash
set -euo pipefail
umask 077
B=/tmp/roundup-benchmark
CODE="$B/code-2.4.6a"
ZIP=roundup-246a.zip
cd "$B"
test "$(pwd -P)" = "$B"
test "$(stat -c %a .)" = 700
test -O .
for x in "$ZIP" "$ZIP.sha256"; do
    test -f "$x"
    test ! -L "$x"
    test "$(stat -c %h "$x")" = 1
done
sha256sum -c "$ZIP.sha256"
unzip -tq "$ZIP"
mkdir -m 700 "$CODE"
unzip -nq "$ZIP" -d "$CODE"
cd "$CODE"
cat COMMIT
```

Ein vorhandenes Ziel stoppt die Installation. Bei späteren Sitzungen nach erfolgreicher Installation nur die Shell-Optionen und Variablen setzen und `cd "$CODE"` ausführen. Kein erneutes Entpacken.

## 2 · Umgebung des Hosts kontrollieren

```bash
command -v php83
php83 sources/benchmark.php --check
php83 -r '
$missing=[];
foreach (["intl","mbstring","iconv","zip","pcre","filter","hash","json","SPL"] as $e) {
    if (!extension_loaded($e)) $missing[]=$e;
}
foreach (["proc_open","idn_to_ascii","idn_to_utf8","iconv_mime_decode","mb_scrub","filter_var","flock"] as $f) {
    if (!function_exists($f)) $missing[]=$f;
}
foreach (["Normalizer","Spoofchecker","ZipArchive"] as $c) {
    if (!class_exists($c)) $missing[]=$c;
}
if ($missing) {fwrite(STDERR,"Fehlt ".implode(", ",$missing).PHP_EOL); exit(1);}
printf("PHP %s ICU %s Speicher %s Laufzeit %s\n",PHP_VERSION,INTL_ICU_VERSION,ini_get("memory_limit"),ini_get("max_execution_time"));
if (PHP_VERSION!=="8.3.37" || INTL_ICU_VERSION!=="74.2") echo "Abweichung vom geplanten Hoststand dokumentieren.\n";
exit(PHP_INT_SIZE===8 && PHP_VERSION_ID>=80300 ? 0 : 1);
'
df -h "$B"
find sources tests -name '*.php' -print0 | xargs -0 -n1 php83 -l
```

Bei fehlenden Erweiterungen stoppen. Keine Schutzprüfung entfernen. PHP 8.3.37 und ICU 74.2 sind die erwarteten Hostversionen. Die CI deckt beide Versionen in unterschiedlichen Kombinationen ab. Die Prüfung vor Ort ist entscheidend. Für große Paarvergleiche ausreichend Platz einplanen und bei Bedarf weniger Varianten je Lauf auswählen.

## 3 · Nur synthetische Regression

```bash
php83 tests/phase-2/config.php
php83 tests/benchmark.php
```

Beide Aufrufe müssen erfolgreich enden. Das reduzierte Paket umfasst Konfigurations-, Marken-, Blacklist- und Inhaltsprüfungen. Die restlichen Regressionen laufen in der Repository-CI.

## 4 · Phase 2.4.6b, private Diagnose

Nur die tatsächlich vorhandenen absoluten Pfade eingeben. Keine Suche nach weiteren Postfachdateien. Erwartet sind die 594 eindeutigen Entwicklungsnachrichten mit 12 manuellen legitimen Labels und 582 verbleibenden vorläufigen Spam-Fällen. Die 1.169 separaten Nachrichten für 2.4.7 bleiben unerreichbar. Kein zusätzliches legitimes Verzeichnis für diese konkrete Aufteilung angeben.

```bash
read -r -p 'Privates CONFIG_DIR > ' CFG
read -r -p 'Entwicklungsbestand EML, ZIP oder ZIP-Verzeichnis > ' DEV
read -r -p 'Bestehende manuelle .labels-Datei > ' LABELS
read -r -p 'Name der bestehenden Zusatzliste in CONFIG_DIR > ' EXTRA
test -f "$CFG/profiles.conf"
test -f "$CFG/$EXTRA"
test -e "$DEV"
test -f "$LABELS"
R=$(mktemp -d "$B/content-246.XXXXXXXX")
printf 'Arbeitspfad privat sichern %s\n' "$R"
COMMON=(--development --labels "$LABELS")
AN=(php83 "$CODE/sources/benchmark.php" --analyze-content "${COMMON[@]}")
CP=(php83 "$CODE/sources/benchmark.php" --compare-content "${COMMON[@]}")
check246() {
    test -f "$1/COMPLETE" || return 1
    php83 -r '
    $m=json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR);
    $c=$m["classification_counts"];
    if ($m["unique_messages"]!==594 || $c["spam"]["dataset"]!==582 || $c["legitimate"]["manual"]!==12) exit(1);
    echo "594 / 582 / 12 OK",PHP_EOL;
    ' "$1/run-manifest.json"
}
"${AN[@]}" --strategy nine "$CFG" A,C "$DEV" "$R/diagnose"
check246 "$R/diagnose"
"${AN[@]}" --strategy nine "$CFG" A,C "$DEV" "$R/extra" - "$EXTRA"
check246 "$R/extra"
```

Daten bei abweichenden Zahlen privat prüfen. Für Wiederholungen neue Ziele angeben. Die erste Diagnose enthält ausschließlich die geladene Baseline und observe. Der zweite Lauf hält die bestehende experimentelle Zusatzliste in beiden Varianten konstant. Keine der Listen wird geändert.

## 5 · Gruppen und technische Fehler auswerten

```bash
cd "$R/diagnose"
cat comparison.md incremental-detection.csv
cat subject-summary.csv body-summary.csv link-summary.csv
cat structure-summary.csv attachment-summary.csv feature-overlap.csv
cat analysis-errors.csv review-reasons.csv false-positives.csv
head -n 25 diagnostics.csv
head -n 25 brand-locations.csv
head -n 25 campaign-summary.csv
cat "$R/extra/comparison.md"
cd "$CODE"
```

Bei observe müssen Aktion und Grund identisch bleiben. Null zusätzliche Treffer sind hier beabsichtigt. Klassifikationsbasis, technische Fehler und vorhandene False Positives getrennt prüfen. `NA` bedeutet fehlender Nenner oder technisch nicht auswertbarer Score. Die folgenden Zusatzberichte nur bei tatsächlichem Bedarf erzeugen und vertraulich behandeln.

```bash
"${AN[@]}" --private --strategy nine "$CFG" A,C "$DEV" "$R/details"
check246 "$R/details"
head -n 30 "$R/details/private-candidates.csv"
head -n 30 "$R/details/private-evidence.csv"
```

Die Kandidatentabelle enthält wiederkehrende Regel-IDs und Gegenbeispiele. Sie lässt sich nicht als produktive Konfigurationsdatei laden. Die lokale Fallnummer kann bei identischer Eingabereihenfolge mit den Entscheidungen verknüpft werden.

## 6 · Phase 2.4.6c, private Versuchsdatei

Nur nach manueller Prüfung. Die Vorlage enthält absichtlich eine synthetische Phrase mit Gewicht null. Sie prüft den Mechanismus. Für reale Experimente jeweils eine neue Datei mit fachlich begründeten P-IDs, passenden Familien und expliziten Ausnahmen erstellen. Nie aktive Listen oder die bestehende profiles.conf bearbeiten.

```bash
RULES="$R/control.json"
(
set -C
cat > "$RULES" <<'JSON'
[
  {
    "id": "P001",
    "description": "Synthetische Kontrollphrase im Haupttext",
    "reason": "Nur die Verbindung mit einer Datenanforderung untersuchen",
    "area": "body",
    "family": "credentials",
    "points": 0,
    "op": "phrase",
    "value": "synthetic control",
    "all": [],
    "any": ["body-personal", "body-password"],
    "not": ["body-sale"]
  }
]
JSON
)
test "$(stat -c %a "$RULES")" = 600
"${AN[@]}" --rules "$RULES" "$CFG" A,C "$DEV" "$R/control"
check246 "$R/control"
cat "$R/control/rule-summary.csv"
```

Für eine bereits separat vorbereitete private Datei die Variable RULES vor dem Vergleich auf deren absoluten Pfad setzen. Scheitert die Regelprüfung, keine unvollständigen Ergebnisse verwenden.

## 7 · Vergleich unter identischen Bedingungen

```bash
V=subject,body,links,structure,attachments,combined,scored,observe,review
LEVELS=3,5,8,10
OPTIONS=(--models A,B --thresholds "$LEVELS" --variants "$V" --strategy nine)
"${CP[@]}" "${OPTIONS[@]}" "$CFG" A,C "$DEV" "$R/reference"
check246 "$R/reference"
"${CP[@]}" "${OPTIONS[@]}" --rules "$RULES" "$CFG" A,C "$DEV" "$R/trial"
check246 "$R/trial"
for result in reference trial; do
    cat "$R/$result/comparison.md" "$R/$result/incremental-detection.csv"
    cat "$R/$result/threshold-comparison.csv" "$R/$result/false-positives.csv"
    head -n 25 "$R/$result/pair-summary.csv"
done
php83 -r '
$a=json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR);
$b=json_decode(file_get_contents($argv[2]),true,32,JSON_THROW_ON_ERROR);
foreach (["git_commit","php","icu","classifications_sha256","profiles","strategy","parser","blacklist_sha256","models","thresholds","variants"] as $k) {
    if ($a[$k]!==$b[$k]) exit(1);
}
echo "Kontrollbedingungen identisch",PHP_EOL;
' "$R/reference/run-manifest.json" "$R/trial/run-manifest.json"
```

A und C sind Postfächer. Die Präfixe A- und B- in den Varianten bezeichnen strenge bzw. whitelistgeschützte Reihenfolge. Besonders bei C die zusätzlichen Treffer und alle neuen Fehlalarme nach manueller und vorläufiger Klassifikation prüfen. Die Paartabellen vergleichen Varianten innerhalb eines Laufs. Über Läufe hinweg die Manifeste und identische Kontrollvarianten prüfen.

Optional je Markenstrategie eine getrennte Vergleichsserie unter derselben geladenen Blacklist ausführen.

```bash
FIXED=(--rules "$RULES" --models A,B --thresholds "$LEVELS" --variants combined,scored,observe)
for strategy in nine all word context observe; do
    "${CP[@]}" "${FIXED[@]}" --strategy "$strategy" "$CFG" A,C "$DEV" "$R/brand-$strategy"
    check246 "$R/brand-$strategy"
done
"${CP[@]}" "${FIXED[@]}" --strategy nine "$CFG" A,C "$DEV" "$R/list-extra" - "$EXTRA"
check246 "$R/list-extra"
```

Nur wenn eine bereits festgeschriebene normalisierte JSON-Zusatzliste aus Phase 2.4.5c existiert, diese separat mit brand-nine vergleichen.

```bash
read -r -p 'Absoluter Pfad zur geprüften .list-Datei > ' FROZEN
"${CP[@]}" "${FIXED[@]}" --strategy nine --blacklist "$FROZEN" "$CFG" A,C "$DEV" "$R/list-fixed"
check246 "$R/list-fixed"
cat "$R/brand-nine/comparison.md" "$R/list-fixed/comparison.md"
```

Nur bei passenden privaten Markenänderungen zusätzlich eine der folgenden Strategien wählen.

```bash
read -r -p 'Verzeichnis mit brands.conf > ' BRANDS
read -r -p 'domains oder aliases > ' STRATEGY
case "$STRATEGY" in domains|aliases) ;; *) exit 1 ;; esac
"${CP[@]}" "${FIXED[@]}" --strategy "$STRATEGY" --brand-dir "$BRANDS" "$CFG" A,C "$DEV" "$R/brand-$STRATEGY"
check246 "$R/brand-$STRATEGY"
```

Erst nach fachlicher Auswahl den konkreten Versuch festschreiben. Im Beispiel wird trial archiviert.

```bash
( set -C; sha256sum "$CODE/COMMIT" "$RULES" "$R/trial/run-manifest.json" > "$R/trial.sha256" )
sha256sum -c "$R/trial.sha256"
```

Alle benötigten Eingabestände, Schutzregeln, Konfigurationen und Berichte getrennt von Git und vor der Bereinigung von /tmp privat sichern. Keine Übernahme in die Produktion. Keine Optimierung an den unabhängigen Validierungsnachrichten.
