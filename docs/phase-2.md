# Phase 2.0 filter architecture

This checkout adds an offline preview for synthetic headers. The 3.0.0 CLI,
Ant installation ZIP and private roundup.ini, roundup.filter and roundup.data
formats stay unchanged. Installing or editing a profile cannot activate it
in a cron job. The preview has no IMAP dependency, reads no credentials and
has no operation for writing mail, setting flags or advancing a checkpoint.

## Run a preview on Linux

From a private checkout with 64-bit PHP 8.3 CLI and iconv, run the following
in a fresh private directory. Install intl for IDN support. No network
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
the reason is `default`. Alias D returns `review` with
`unavailable-brands` until an implementation is supplied. Exit 0 means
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
| mailbox ALIAS | profile ID in `profile` | whitelist and blacklist file references |
| central | Required reference for each enabled central list | Other list references |
| brand ID | name and nonempty hosts | None |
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

## Evaluation contract

1. SenderParser accepts a single raw CRLF header block ending in a blank line
   (256 KiB maximum, 998 bytes per line). It unfolds continuations, requires
   one From field with one mailbox, and decodes the display name separately.
   Reply-To, Sender, subject and body never supply identity. The parser is
   conservative. Unsupported comments, groups, address lists, quoted local
   parts, SMTPUTF8 local parts and complex quoting require review. From is
   a claim, not proof of authentication.
2. Normalize applies the same domain rules to config and mail. ASCII labels
   compare in lowercase. Unicode and xn-- labels go through local UTS #46
   nontransitional ASCII conversion with STD3, bidi and context checks.
   Missing intl gives a configuration error for IDN entries or review for
   IDN mail. No DNS, transliteration or confusable matching occurs.
3. Engine evaluates enabled stages in fixed order. The first decisive match
   ends evaluation. Blacklist ties currently prefer local for reporting.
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
There is no production list or brand matching in this phase. An enabled,
nonempty rule without its implementation returns review immediately. An empty
rule cannot match. A recognized brand on an authorized host must continue
evaluation. Only display name and normalized domain reach the brand detector.
DecisionReport never includes raw input, list entries or credentials.

## Legacy coexistence and future integration

The existing roundup.php always runs legacy rules, including NOTHING and
first-match order. The preview runs only profiles. There is no implicit
fallback or combined chain. Before integration, approve an explicit per-source
selection with legacy as the default. Reject conflicting modes. A profile
diagnostic must never fall through to legacy, change a flag, deliver mail
or be marked as a completed move. Decide how unresolved diagnostics block
or defer a UID before enabling any checkpoint integration.

A future transport adapter must request the original header via PEEK,
preserve dry-run, validate route cycles and target folders, and re-evaluate
the same policy during move verification and recovery. Pin pending operations
to their effective policy revision. Do not reuse the flattened legacy filter
view for From parsing. Keep all existing UIDVALIDITY, TLS, journaling,
conditional STORE, destination verification and UID EXPUNGE checks. Filtering
does not remove IMAP races or guarantee exactly-once delivery.

## Implementation plan

* **2.1** Finalize the supported sender grammar and MIME decoding. Add the
  remaining negative sender, IDN, missing-extension and normalization vectors.
* **2.2** Implement exact address, exact domain and domain-tree list matching.
  Run conflict, duplicate and mailbox isolation cases with real matchers.
* **2.3** Implement display-name brand checks after approval of token
  boundaries, the title proposal and multi-brand policy. Cover all nine brands.
* **2.4** Build the complete A–H fixture runner, report reasons and conflicting
  configuration scopes, and settle legacy selection and review/checkpoint
  semantics with read-only synthetic previews.
* **2.5** Integrate the transport adapter only after those decisions. Run
  synthetic TLS copy, move, failure, recovery, status and attachment tests.
  Publish an evidence matrix for all 126 IDs before any deployment decision.

## Repeat the checks

On Linux from the repository root, run `php tests/phase-2/run.php` with
and without intl, then `php tests/phase-2/config.php`. The latter creates
temporary private files and runs the CLI as a subprocess. CI also runs
the original PHP and TLS loopback tests and verifies the legacy archive.

See the [catalog review](../tests/phase-2/review.md) for open decisions.
