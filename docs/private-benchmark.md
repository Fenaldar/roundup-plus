# Roundup Plus private offline benchmark

## Development-only content experiments

See the [content CLI](content-analysis.md), [rule model](content-rules.md),
[resource and privacy limits](content-safety.md), [tests](content-tests.md)
and [ALL-INKL procedure](all-inkl-246.md). Only the explicit content modes
retain a bounded in-memory message for MIME analysis. Use anonymous profile
aliases. Never supply the independent validation set. The optional private
CSV files contain rule IDs and counts for manual examination only.

## Development-only blacklist analysis

Use the [separate analysis mode](blacklist-analysis.md) with an explicit
`--development` input. Read the [safety boundaries](blacklist-safety.md)
and [ALL-INKL instructions](all-inkl-245.md) first. Never pass the independent
validation set. Standard analysis files use local identifiers. Only the explicit
`--private` option adds the sensitive review mapping and experimental JSON lists.
This mode never updates a configured list. Earlier commands retain their existing
report formats and privacy requirements.

## Isolated brand comparisons

Use [the 2.4.4c guide](phase-2.4.4c.md) for the opt-in brand experiment,
its private edits, paired transitions and test catalog. This mode does not
write samples.csv or source filenames. Its SHA-256 deduplication also applies
without a label file. Existing modes retain their original output schemas.

## What runs

This Linux CLI reads existing local EML samples and evaluates mailbox
profiles with the production SenderParser, NormalizedListMatcher,
DisplayBrandDetector and Engine. It performs no IMAP, SMTP, HTTP, DNS,
attachment rendering, URL following, mailbox writes or checkpoint I/O.
It never installs rules or converts a review into a delivery. Results
describe filter decisions. This is separate from the v3.0.0 installation.

## Optional review diagnostics

Use [the ALL-INKL diagnostic instructions](review-diagnostics.md) for an
existing installation. The regular CLI retains its samples.csv and appends
review_pct to summary.csv. The --compare-review mode uses identical input
bytes and policy variants for the baseline and optimized parsers. It writes
only summaries, review counts and sanitized review diagnostics. The
--count-reviews option counts unique spam samples in a completed previous
run without printing identities. Neither mode edits previous reports.

## Manual classification

Run `php83 sources/benchmark.php --inventory SPAM NEW_INDEX [LEGITIMATE]`
to map local filenames to full-message SHA-256 values. Use
`php83 sources/benchmark.php [--compare-review] --labels PRIVATE.labels CONFIG_DIR A,B SPAM NEW_OUTPUT [LEGITIMATE|-] [extra.list]`.
Use canonical absolute paths and a private 0600 plain text file outside Git.
One SHA-256 hex value, whitespace and either spam or legitimate per line.
The [German step-by-step guide](review-diagnostics.md#manuelle-klassifizierung)
covers duplicates, input conflicts, private mapping and interpretation.

## ALL-INKL installation

Use a private SSH shell. Choose a directory **outside every public web
root, Git checkout and sync service**. Keep the operator's data on its
existing trusted host. Do not send messages or reports to GitHub,
CI, a web form, a spreadsheet service or an assistant. Do not use a
web-accessible PHP script or configure cron.

Use the supplied code-only ZIP or a trusted feature/phase-2 checkout.
For a ZIP installation, place the code archive in the chosen private
directory. Unpack only this trusted software bundle. Never extract sample ZIPs.

```sh
umask 077
# Run from the private directory chosen above.
mkdir -m 700 code bench
unzip -q roundup-private-benchmark.zip -d code
cd code
PHP_BIN="$(command -v php)"
"$PHP_BIN" -v
"$PHP_BIN" sources/benchmark.php --check
"$PHP_BIN" tests/benchmark.php
```

With a checkout, run the last four commands in its root and create the
private bench directory alongside it. If the default PHP is different,
set PHP_BIN to the provider's absolute PHP 8.3 CLI path. Verify the
printed version and modules with the same binary used for the run.
Target 64-bit PHP 8.3.37 with iconv, intl (Normalizer and Spoofchecker)
and mbstring. ZIP input additionally needs ext-zip with getStreamIndex.
The synthetic self-test needs proc_open and a writable private temporary
area. The benchmark itself does not spawn other processes. If ZIP support
is unavailable, use an existing directory of EML files.

## Private layout and configuration

```sh
umask 077
B="$(cd ../bench && pwd -P)"
mkdir -m 700 "$B/config" "$B/spam" "$B/legitimate"
cp examples/profiles.conf.example "$B/config/profiles.conf"
cp examples/shared.list.example "$B/config/shared.list"
cp examples/empty.list.example "$B/config/empty.list"
printf '%s\n' '["exact:extra.example.test"]' > "$B/config/extra.list"
chmod 600 "$B/config/"*
```

Use these copy commands for a **fresh** trial directory only. Replace the
examples with private, verified policies in a separate benchmark snapshot.
Keep the file format from [Phase 2](phase-2.md) and [brand settings](advanced-spam.md).
No passwords or account connections are needed. The example uses mailbox
A for strict filtering, C for the inbox default and D for the sample brand.
It is synthetic and provides no production brand coverage. Select aliases
that actually exist in your snapshot. Like profile-preview, this command
explicitly evaluates staged profiles even if live engine selection is legacy.

Use absolute canonical paths. Keep the configuration and dataset directories
at 0700, input files at 0600, and the parent of the new report directory
at 0700. No symbolic or hard links. Do not change data during a run.
Use one flat directory per population with .eml files (case insensitive)
or one ZIP per population. Keep legitimate mail separate and do not count
duplicates or alternate copies as independent evidence. Without --labels the tool counts
one observation per file and does not infer a ground truth label.

## Execution

```text
php sources/benchmark.php CONFIG_DIR ALIAS[,ALIAS...] SPAM NEW_OUTPUT [LEGITIMATE|-] [extra.list]
```

Run from code with PHP_BIN and B set as above. Pick one command or use
different new output directories. Replace sample paths with local paths.

```sh
# Spam directory only
"$PHP_BIN" sources/benchmark.php "$B/config" A,C,D "$B/spam" "$B/run1"

# Both populations and a private comparison list
"$PHP_BIN" sources/benchmark.php "$B/config" A,C,D "$B/spam.zip" "$B/run2" "$B/legitimate" extra.list

# Extra blacklist without legitimate mail
"$PHP_BIN" sources/benchmark.php "$B/config" D "$B/spam" "$B/run3" - extra.list
```

The optional filename is relative to CONFIG_DIR and uses the ordinary
JSON list grammar (address, exact, tree). It is merged into a temporary
central blacklist in memory. An inactive central blacklist stays inactive.
For a clean comparison do not reference the extra list in the baseline.
No settings are saved. A configuration error rejects the full run.

Exit 0 and a COMPLETE file indicate success. Exit 1 indicates failure.
A run may leave partial private files after failure. Discard them locally
and use a new path. Existing output directories are never reused. Each
successful run creates a 0700 directory and 0600 files.

## Reading the reports

* **samples.csv** has dataset, sequential sample ID in byte-sorted filename
  order, private source name, alias, profile ID, Unicode setting, extra-list
  switch, parsed sender, decoded NFC display, first unfolded subject with
  best-effort encoded-word decoding, action, reason, matched brand labels,
  Unicode signal and manual suggestion. IDs align variants within one run.
  Invalid senders have empty identity fields. Brand labels are candidate
  names, including authorized hits and title exceptions. Earlier terminal
  decisions can skip brand evaluation. A confusable signal records an ICU
  or overlay hit. Invalid Unicode may occur anywhere in the sender. Other
  signal values are off, none, uncertain and not-evaluated. No signal proves
  authenticity or intent. Only spam-labeled inbox misses suggest
  investigating an exact sender. Verify false positives and identity before
  considering a change. Never feed this CSV back into a filter.
* **summary.csv** counts spam, inbox and review outcomes by population,
  mailbox, profile and variant. Detection is 100 × spam / all spam samples.
  False positives are 100 × spam / all legitimate samples. Reviews stay
  in both denominators. A missing population has no rate. Do not add counts
  across aliases or variants. The same samples are deliberately reused.
* **configured** preserves each brand's own switch. **off** and **on**
  force Unicode comparison off or on for all selected brands without
  enabling disabled stages. Each mode runs once with the original lists
  and, if supplied, again with the extra list. The Unicode delta compares
  on minus off at fixed blacklist status. The blacklist delta compares
  extra minus baseline at fixed Unicode mode. Both are percentage points
  calculated before rounding. Positive legitimate deltas mean more false
  positives. Compare the configured, extra=0 row first. Inspect reviews
  separately. A spam default can yield a high detection rate on its own.

For 120 spam messages, three aliases and an extra list, expect 2,160 spam
detail rows and 18 spam summary rows. Each summary row should total 120.

CSV is UTF-8 with commas and double quotes. Import offline as text with
formula evaluation, external connections and automatic links disabled.
Control characters are replaced and risky cell prefixes get a leading
apostrophe. Spreadsheet re-saving can undo these precautions. See
[OWASP CSV injection guidance](https://owasp.org/www-community/attacks/CSV_Injection).
Treat all filenames and fields as untrusted and sensitive. Limit access and
retain reports only as long as needed.

## Input and resource limits

At most 16 aliases and 2,000 files per dataset. ZIP directories and other
members also count. Maximum 32 MiB per EML or archive member, 512 MiB total
per dataset, 256 MiB ZIP, 4 MiB central directory, 200:1 member expansion
ratio and 256 MiB per CSV. Only ordinary single-volume stored or deflated
unencrypted ZIPs are supported. Archive members are read by index with
[ZipArchive::getStreamIndex](https://www.php.net/manual/en/ziparchive.getstreamindex.php).
Unsafe paths, symlink entries and duplicate EML names are rejected.
ZIP payloads are streamed for size and CRC verification. No member is
extracted or opened as an attachment. Nested archives are never processed.

Only the original header through the first blank line reaches the parser.
Preserve RFC CRLF line endings. Missing separators, LF-only exports or
headers over 256 KiB result in review. Original messages are never repaired.
Subject decoding is report-only and capped at 8 KiB. Use a smaller batch
if provider memory, execution time, disk quotas or archive limits intervene.

[Phase 2.4.3a · Targeted parser comparison and ALL-INKL commands](targeted.md)

## Local corpus preparation

The optional [Corpus Manager](corpus-manager.md) runs separately on Windows.
Use one complete development or validation export per run. Pass its matching
manual.labels with --labels to enable ZIP directories and exact-byte labels.
Only confirmed legitimate and spam cases qualify, with confirmed phishing
mapped to spam. Never use validation exports for development. Keep all data,
hashes, manifests and reports outside the checkout and web root.

## Herkunft ab Corpus Manager 2.4.6f

Vorab die Bestände [gruppenerhaltend trennen](corpus-manager-automation.md). Entwicklungsdaten, einzelne Sichtungen und Sammelprüfungen im privaten Prüfbericht unterscheiden. Für die Validierung nur getrennt und unabhängig bestätigte Nachrichten verwenden. Die Trennung gilt pro Arbeitsdatenbank. Vor dem Zusammenführen externer Exporte SHA-256 und Kampagnen prüfen. Weder Vorschlagsregeln noch Vertrauensstufen werden als Benchmarklabels exportiert. Es gelten weiterhin die PHP-Grenzen je Klasse.

## Herkunft ab Corpus Manager 2.4.6g

Im privaten manifest.json ordnet origins jedem SHA-256 die aktuelle Entscheidungsherkunft zu. Einzelprüfung, Repräsentativ geprüft und Gruppenprüfung · übernommen getrennt auswerten. Ältere Sammelbestätigungen getrennt führen. Manuell aus Altdaten anhand der Historie bewerten. Die PHP-Schnittstelle manual.labels bleibt unverändert. Gruppenmitglieder sind keine unabhängigen Belege für die Qualität des Filters. Für den abschließenden Holdout ausschließlich unabhängig einzeln geprüfte Validierung heranziehen. Keine Produktionsentscheidung als Referenz, keine nachträgliche Umwidmung bereits zur Entwicklung verwendeter Daten.
