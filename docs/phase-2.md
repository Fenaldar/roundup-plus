# Phase 2.4.3 filter architecture

This checkout adds an offline preview for synthetic headers. The 3.0.0 CLI,
Ant installation ZIP and private roundup.ini, roundup.filter and roundup.data
formats stay unchanged. Installing or editing a profile cannot activate it
in a cron job. The preview has no IMAP dependency, reads no credentials and
has no operation for writing mail, setting flags or advancing a checkpoint.

For local EML directories and ZIP archives, see the [private benchmark guide](private-benchmark.md).

## Run a preview on Linux

From a private checkout with 64-bit PHP 8.3 CLI and iconv, run the following
in a fresh private directory. Install intl for Unicode and IDN support. No network
connection or PHP IMAP module is needed for this command.

```sh
umask 077
dir=$(mktemp -d)
cp examples/profiles.conf.example "$dir/profiles.conf"
cp examples/shared.list.example "$dir/shared.list"
cp examples/empty.list.example "$dir/empty.list"
printf 'From: Sample <sample@sender.example.de>\r\n\r\n' |
  php sources/profile-preview.php "$dir" A
```

Expected output is `{"action":"inbox","reason":"suffix"}`. With alias C
the reason is `default`. Alias D checks Sample Brand and reaches the suffix here. Exit 0 means
a normal inbox or spam decision, 2 means diagnostic review, and 1 means
a configuration or runtime failure. Warnings and sanitized errors go to
stderr. Only action and reason go to stdout. Do not pipe entire messages,
secrets or live mail into this tool.

## Policy files

The required [profiles.conf example](../examples/profiles.conf.example)
uses one setting per line. Each value is one JSON string or array of strings.
Use UTF-8, full-line # comments, and lowercase keys and switches. The
section grammar rejects repeated declarations before any setting can be
overwritten. Named section IDs start with an ASCII letter and allow letters,
digits, hyphens and underscores up to 64 characters. They compare without
ASCII case. A future editor can serialize typed fields without evaluating
PHP, expanding variables or accepting arbitrary paths.

| Section | Required settings | Optional settings |
| --- | --- | --- |
| profile ID | default (`inbox` or `spam`), enabled (array) | suffixes and brands, required when their stages are enabled |
| mailbox ALIAS | profile ID in `profile` | engine (legacy by default), whitelist and blacklist file references |
| central | Required reference for each enabled central list | Other list references |
| brand ID | name and nonempty hosts | titles (ING only), aliases, confusables (off or icu) |
| delivery ALIAS | mode (`copy` or `move`) and target such as `/Spam` | Whole section can be omitted |

At least one mailbox and one profile are required. Profiles are immutable
and may be shared. Lists stay attached to their central or mailbox scope.
An absent optional local reference contributes no entries. Every supplied
reference must resolve even for an inactive stage. Use lowercase basenames
like `shared.list` in the same directory. List files contain one JSON array.
An empty file is invalid. The value `[]` is an explicit empty list.
[Example](../examples/shared.list.example) entries have three distinct types.

* `address:User@example.test` retains local-part case, dots and plus tags.
* `exact:example.test` represents only that host.
* `tree:example.test` represents the root and label-boundary descendants.

Brand hosts use only exact and tree forms. Repeated display names under
ASCII case folding are rejected. The profile's brands array selects
IDs independently of the global list settings. A disabled stage may retain
its data. An unknown setting, duplicate switch, broken reference, bad
action or missing delivery target aborts the entire preview before evaluation.
Normalized duplicates in a list produce one warning per duplicate with
filename and index and only one effective entry. A blacklist/whitelist overlap
is valid. Delivery plans are separate metadata for validation only. The
restricted target grammar accepts slash-separated ASCII folder identifiers,
excludes /INBOX, and does not imply live route validation.

Use a 0700 directory under trusted parents, single-link regular 0600 files,
and one OS user. File names cannot name roundup.ini. The loader takes a
nonblocking shared lock during the read and checks file identity after open.
Writers must hold the matching exclusive directory lock while replacing
files atomically. No editor or writer ships here. Limits are 1 MiB per file,
4 MiB total input and 10,000 strings per array. Those limits bound input
bytes, not total PHP memory. Keep the directory out of version control.

## Sender identity and normalization

The parser handles a conservative single-mailbox subset of
[RFC 5322](https://www.rfc-editor.org/rfc/rfc5322.html#section-3.4),
[RFC 2047](https://www.rfc-editor.org/rfc/rfc2047.html#section-5) encoded
words and [RFC 6532](https://www.rfc-editor.org/rfc/rfc6532.html#section-3.1)
UTF-8 headers. It does not authenticate a sender.

1. Supply only the original CRLF header block through its first terminating
   blank line. The limits are 256 KiB overall, 998 bytes per physical line
   excluding CRLF and 8 KiB for the unfolded From field value. Bare CR or LF,
   body bytes, control characters, orphan continuations, suspicious folded
   address fields and multiple From fields cause review.
2. Parse a bare address or an optional display phrase and angle address.
   Quoted pairs, comments nested up to eight levels, and quoted local parts
   are handled before decoding. A quoted display name may contain a comma,
   an address or angle brackets. Comments have no identity role. Missing
   display names produce an empty string. Missing From, mailbox lists,
   groups, obsolete routes, address literals and unsupported syntax require
   review, even with a valid Sender or Reply-To field.
3. DisplayName decodes each Base64 or Q word separately with canonical
   padding, strict escape validation, a 75-byte limit and lossless charset
   conversion. Whitespace between adjacent encoded words is dropped. The
   supported charsets are UTF-8, US-ASCII, ISO-8859-1, ISO-8859-15 and
   Windows-1252. A constrained RFC 2231 language tag is metadata only.
   Validate separated MIME words in flat comments and discard the comments.
   Unknown charsets, encoded words inside quotes, ambiguous comments,
   broken words and decoded controls require review. The decoded phrase
   is NFC-normalized and never parsed again as a mailbox.
4. Normalize applies the same address rules to configuration and mail.
   Domain names compare in lowercase ASCII. Unicode and xn-- labels use
   nontransitional UTS #46 with STD3, bidi and context checks and an
   A-label round trip. IDNA separator equivalents map to dots. Trailing
   dots, single-label hosts, numeric final labels and disallowed invisible
   characters require review. There is no DNS, accent stripping or visual
   similarity lookup.
5. The local part retains case, dots and plus tags. Redundant quoting and
   escapes are removed when equivalent, while a local part containing
   spaces or @ remains quoted. UTF-8 local parts must already be NFC to
   avoid silently changing mailbox identity. Empty and noncanonical local
   parts require review. Limits are 64 bytes for the supplied local part,
   253 for the ASCII domain and 254 for the normalized address.

Only MailboxAddress (local and domain) reaches ListMatcher. The decoded
display name is available only to BrandDetector together with the actual
From domain and brand settings. Reply-To is a reply destination and Sender
is a separate header. Both are ignored for policy. Return-Path is also
ignored. The SMTP envelope is outside this API. None can replace From.
This narrows the experimental Phase 2.0 matcher interface. It does not
change any 3.0.0 code or saved state.

See [review diagnostics](review-diagnostics.md) for the comparison with
214abe4, rejection categories and a future journal design. The offline
revision now uses profile-v3 to distinguish the changed parser grammar.
The simulated review barrier and legacy checkpoints are unchanged.

### PHP 8.3 extensions

The operator confirmed PHP 8.3.37 CLI with iconv, intl and mbstring on
ALL-INKL. Preview checks use local synthetic data only.

| Extension | Use | Behavior when absent |
| --- | --- | --- |
| iconv | MIME charset conversion | Preview exits 1 before evaluation |
| intl | NFC and ICU IDNA | ASCII still works. Non-ASCII sender data and xn-- domains require review. Unsupported IDN configuration aborts loading. |
| mbstring | UTF-8 validity via mb_check_encoding | PCRE UTF-8 validation with the same rejection policy |

An ICU or charset implementation change can affect supported input.
Controls, bidi overrides, zero-width format characters and variation
selectors are conservatively rejected, even in otherwise valid names.

## Evaluation contract

Engine evaluates enabled stages in fixed order. The first decisive match
ends evaluation. Local hits take precedence over central hits of the same kind.
Either blacklist takes precedence over both whitelists.
Sender validation and the default cannot be disabled.

| Stage | Decisive result |
| --- | --- |
| Sender missing, ambiguous or invalid | review |
| local-blacklist, central-blacklist | spam |
| brands | spam on impersonation only |
| local-whitelist, central-whitelist | inbox |
| suffix | inbox when the domain ends in a dot plus a configured suffix |
| No match | profile default |

Suffixes use bare labels such as `de`, `at` and `co.uk`. A suffix needs
a preceding label. Use a tree entry when the root must match too. Order in
`enabled` is immaterial. ListMatcher and BrandDetector are injection points.
The default NormalizedListMatcher scans only the current stage's validated
entries. It compares complete canonical address and exact keys byte for byte.
A tree accepts equality or a terminal dot followed by the entire root.
There is no wildcard expansion, DNS lookup or mutable cross-mailbox cache.
Overlapping trees within one list yield a single stage reason. Central files
are loaded once per snapshot. Each mailbox adds only its own local references.
Omitted local keys are inactive. Every named file must validate even when
its switch is off. The grammar is unchanged. The example strict profile now
enables the central whitelist. Try `From: a@sub.group.example.test` with
alias A or B to see `inbox` and `central-whitelist`.

## Display-name protection

Enable `brands` in the profile and select the desired IDs, for example
`brands = ["amazon", "ing"]`. Define each ID separately. These offline
examples confer no list permission and do not verify sender ownership.

```ini
[brand amazon]
name = "Amazon"
hosts = ["tree:amazon.es"]

[brand ing]
name = "ING"
hosts = ["exact:ing.marken.rp2.test"]
titles = ["Musterperson"]
```

Use the same syntax for ADAC, DHL, PayPal, DKB, Trade Republic,
Consorsbank and Sparkasse. Verify production hosts independently.
Keep private settings outside the repository. No domains ship in the detector.

DisplayBrandDetector quotes each configured NFC name literally and uses
PCRE Unicode caseless matching. Letters, combining marks, numbers and
connector punctuation (including underscore) belong to words. Hyphens
and ordinary punctuation can surround tokens. Between words use 1–8
Unicode space separators after sender parsing. A potential match with
longer spacing or a regex failure requires review. See [advanced spam detection](advanced-spam.md) for per-brand aliases,
opt-in ICU comparisons and the five disabled extension interfaces.

Each selected hit (including overlapping names) needs its own exact host
or label-boundary tree match on the parsed From domain. A mismatch wins
over uncertainty, then review wins over any later permission. An authorized
host merely continues evaluation. The report exposes only action and reason.

RP2-054 uses one explicit exception. Only the complete decoded string
`Ing. Surname` with that exact capitalization, one space and one 3–40
letter surname (uppercase initial then lowercase letters) is eligible.
ING must be the sole hit. Since service words can look like names, only
locally confirmed surnames in the optional case-sensitive `titles` array
clear this suspicion. Other name-shaped cases with an unauthorized host
return `review/unavailable-brands`. Repeated titles, bare Ing, uppercase
ING. and extra words retain ordinary checks. Never include service labels.
A copied name can still fool this heuristic. It grants no whitelist entry
and supplies no authentication.

## Offline routing and recovery

The 3.0.0 CLI always uses legacy rules. The explicit profile-preview command
is a single-header diagnostic for staged rules. Neither command dispatches
live mail according to the new field. [OfflineRoutes](../sources/profiles/Offline.php)
models the future choice once for a whole mailbox alias.

```ini
[mailbox A]
profile = "strict"
engine = "profile"
```

Omit `engine` for legacy or set it to `"legacy"`. A profile reference, list
or delivery plan alone never opts in. Existing profile snapshots still need
a profile reference for preview. Legacy-only sources need no profile file.
Supply the complete grouping from the legacy rules parser to OfflineRoutes.
A profile alias with any legacy route, even NOTHING, rejects the snapshot.
Aliases are case-insensitive. Unknown legacy sources fail closed. Only the
chosen accessor is available. Legacy uses the unchanged firstMatch on its
own filter view. NOTHING terminates matching. Profile mode receives original
headers and cannot fall back on review, error or a missed rule.

All profile configuration is one validation unit. A bad mailbox, repeated
declaration, invalid plan or missing global file rejects the entire new
snapshot. Shared definitions, lists and route ownership prevent proving
mailbox independence. Stop profile scheduling on failed reload. Do not
silently continue with stale rules or switch engines. Independently running
v3.0.0 installations are unaffected. Before live use, map aliases to unique
physical account/folder identities, reject overlapping owners and route
cycles, verify targets, and fence engine changes against outstanding work.

### Review and restart

UidSimulation models a single INBOX with a complete ordered snapshot of
outstanding UIDs. It has no mailbox or checkpoint I/O. UID gaps are legal.
Reject unordered input before evaluating anything. The simulated cursor
advances only across completed inbox decisions or a confirmed leave.
Spam creates a pending barrier for recovery tests and performs no delivery.

1. At the first review stop that stream. Leave the original, flags, folders
   and existing checkpoint unchanged for this UID. Never evaluate later UIDs
   as completed. Expose only UID and fixed action/reason codes.
2. On restart restore the barrier before scanning. A missing UID, changed
   UIDVALIDITY, policy mismatch or later batch cannot clear it. A future
   adapter needs durable, private barrier records and exclusive source
   locking. The tests clone in-memory state only.
3. An authorized operator must inspect the original privately. To leave it
   in place, confirm the same source, policy, UIDVALIDITY, UID and exact
   header identity. Record the operator decision before advancing through
   that UID and restarting in order. A stale or repeated confirmation fails.
   Otherwise keep the source stopped for manual reconciliation. Never use
   this resolution for pending delivery or an uncertain server outcome.

### Policy revisions

ProfileRun fingerprints a versioned JSON snapshot of alias, normalized
profile, selected brands, lists, delivery plan and runtime versions with
SHA-256. Conservative mismatches, including order changes, stop the stream.
Bump the schema version for behavioral changes. Keep revisions private.
A digest identifies the snapshot but cannot restore or authenticate it.

Before any future write, persist the immutable effective snapshot or a
protected reference together with engine, revision, account, source,
UIDVALIDITY, UID, message identity, destination, operation phase, flag
options and any server acknowledgement. Include all transport options and
adapter semantics in the future revision. Check the original binding before
dispatch, including a switch to legacy. Missing or different evidence blocks
recovery. Restore the exact policy and reconcile server evidence before any
continuation. Even matching policy cannot authorize blind retries, deletion
or expunge. An uncertain copy stays blocked for manual verification. A move
still needs all Phase 1 destination, UIDPLUS, CONDSTORE and journal checks.
Never assume exactly-once delivery. Adopt new policy only at a clean boundary
after resolving all outstanding work. Live state formats remain unchanged.

## Implementation plan

* **2.1** Sender parsing, MIME decoding and normalization are covered by the offline suite below.
* **2.2** The offline suite covers real address, exact domain and tree matches,
  conflicts, duplicate suppression and mailbox isolation.
* **2.3** The production display detector covers the nine catalog brands.
* **2.4** The A–H runner verifies routing, validation and simulated UID barriers.
* **2.4.1** Unicode spoof checks and independent filter interfaces are available offline.
* **2.5** Integrate the transport adapter only after those decisions. Run
  synthetic TLS copy, move, failure, recovery, status and attachment tests.
  Publish an evidence matrix for all 126 IDs before any deployment decision.

## Repeat the checks

Run these commands from the repository root on Ubuntu with PHP 8.3 and
the indicated modules installed. The -n variants assume shared modules.

```sh
php8.3 tests/phase-2/run.php
php8.3 tests/phase-2/config.php
php8.3 tests/phase-2/sender.php intl/mb
php8.3 -n -d extension=iconv -d extension=intl tests/phase-2/sender.php intl/no-mb
php8.3 -n -d extension=iconv -d extension=mbstring tests/phase-2/sender.php no-intl/mb
php8.3 -n -d extension=iconv tests/phase-2/sender.php no-intl/no-mb
```

With intl, run.php emits the [acceptance matrix](../tests/phase-2/matrix.md) and checks offline recovery.
CI also repeats the profile and configuration suites without intl or mbstring,
then runs both TLS loopback suites and checks the legacy ZIP.

See the [catalog review](../tests/phase-2/review.md) for open decisions.
