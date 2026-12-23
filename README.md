# Roundup Plus 3.0.0

Roundup Plus is a CLI mail filter for scheduled jobs on shared Linux hosting.
It reads IMAP messages and applies ordered regular-expression rules.
Dry-run is on by default. Live runs copy matches into existing folders
unless you explicitly enable verified moves.

## Unreleased offline profile tools

[Private review diagnostics](docs/review-diagnostics.md) compare sender
parsing on existing EML or ZIP samples, apply optional private per-message
labels for evaluation, and count review causes in previous
[benchmark](docs/private-benchmark.md) reports. Run these tools in a
separate private directory. The installed v3.0.0 runtime remains unchanged.

## Installation

Use 64-bit PHP CLI 8.2+ with iconv and IMAP, a trusted CA store and a filesystem supporting
directory locks, fsync and atomic rename. PHP 8.3 can provide IMAP as a bundled
extension. PHP 8.4 and 8.5 require a separate extension (PECL imap). Check the
hosting provider's **cron PHP binary**, which may differ from web PHP. If
IMAP is unavailable, ask the provider for a supported build. No root access,
Composer, database or daemon is needed.

From the project root, choose a new directory **outside every document root**.
Keep the checkout private too. The following commands assume a fresh install.

```sh
php -r 'exit(extension_loaded("imap") && extension_loaded("iconv") ? 0 : 1);'
umask 077
mkdir -m 700 "$HOME/roundup"
cp sources/roundup.php sources/move.php "$HOME/roundup/"
cp sources/roundup.ini.example "$HOME/roundup/roundup.ini"
cp sources/roundup.filter.example "$HOME/roundup/roundup.filter"
chmod 600 "$HOME"/roundup/roundup.*
```

Edit only the private copies. Configure each referenced account or remove its
rules. Use quoted values in the form `ALIAS = "imaps://host username password"`.
The password is the remainder after the username. Use a dedicated test account
and an app password where supported. Never put secrets in command arguments,
version control, web-accessible files or support requests. IMAPS defaults to
port 993. Legacy imap:// now requires STARTTLS on port 143. Both validate
certificates. An optional URL path prefixes both source and target names.

Run `php "$HOME/roundup/roundup.php"` after reviewing the private configuration.
Alternatively set ROUNDUP_HOME to an absolute private directory containing
roundup.ini and roundup.filter. The directory must have mode 0700 and private
files must have no group or other permissions. Symlinked files are rejected.
Keep the script and tests out of public web directories even with the CLI guard.

## Operation

- DRY_RUN defaults to true. It opens sources read-only, peeks at messages and
  reports matching rule numbers. It reads existing checkpoints without changing
  them. It does not check target writability or keyword support.
- Set DRY_RUN to false only after reviewing the output. Live mode copies each
  match by UID unless header marking selects APPEND or you enable moves.
  Remove legacy EXPUNGE. Unknown COMMON options and duplicate settings fail validation.
- MOVE_MESSAGES defaults to false. Enabling it affects **all folder targets**.
  NOTHING and unmatched messages remain untouched. DRY_RUN overrides moves,
  including recovery of unfinished operations.
- MARK_JUNK defaults to false. In copy mode a match for JUNK_TARGET (default
  /Spam) adds the literal IMAP keyword `$Junk` to the **original** and verifies
  it before COPY or APPEND. A failed write can leave the keyword
  on the original. Keyword propagation to copies depends on the server.
- MARK_SPAM_HEADER defaults to false. Enable it independently in [COMMON]
  to write one `X-Spam-Flag: YES` on copies matching JUNK_TARGET. Other
  destinations still use UID COPY. Webmail decides how to display the header.
- OVERSIZE defaults to 4096K. At or above this total size the body becomes
  `OVERSIZE <bytes>` for filtering. Zero selects headers only.
- Cron should run the absolute PHP and script paths under the same account.
  Use `umask 077` before redirecting output to a private 0600 log outside the
  web root. Rotate logs. Roundup prints rule numbers and sanitized errors,
  never message contents or credentials. Exit 1 signals a failure or lock
  contention. Treat any nonzero exit, including a PHP fatal error, as a failure. One nonblocking lock covers the entire private directory.

## Spam header marking

For a live match, Roundup fetches the complete raw message by UID with a
non-marking body read, even when OVERSIZE limited filtering. Allow memory
for the entire message and temporary copies. Roundup checks the byte count,
replaces the first top-level spam flag and removes duplicates and their
continuation lines. It leaves MIME parts, attachments and other headers
intact. Changing a field signed or oversigned by DKIM can invalidate the
signature on the copy. The original message content stays unchanged.

In copy mode APPEND supplies the original internal date in UTC and the Seen, Answered,
Flagged and Draft flags. With MARK_JUNK enabled it also requests `$Junk`.
PHP's overview does not expose arbitrary keywords. The server controls which
flags it retains. Recent is server-managed and pending deletion blocks processing.
Only a successful APPEND acknowledgement without IMAP errors permits the
checkpoint to advance. This does not verify a webmail icon.

## Verified moves

Install both PHP files together, including on upgrades. Live moves also need
PHP OpenSSL streams, verified IMAPS or mandatory STARTTLS, LOGIN over TLS,
UIDPLUS and CONDSTORE. Roundup checks capabilities after login, requires a
writable source with persistent modification sequences and needs read access
to both folders. The server must allow UID-specific removal and preserve flags,
dates and message bytes. A missing capability or failed check stops that source
with exit status 1. No unrestricted expunge, CLOSE or copy-only fallback is used.

The PHP IMAP extension handles previews and ordinary copies. Its move helper
cannot expose all the UID mappings and conditional operations needed here.
Live moves use a separate, certificate-validated IMAP stream. Native MOVE
and UID MOVE remove the source before the application can check the result,
even on servers advertising MOVE. Roundup uses UID COPY with COPYUID for
unchanged messages. For either marking option it uses APPEND with APPENDUID
and applies the requested marks to the destination only. Existing supported
keywords and system flags travel with the message. Recent is server-managed.
Previously deleted messages are excluded from the move scan. If you undelete
one below the checkpoint later, it will not automatically be processed.

Roundup checks the mapped destination UID and UIDVALIDITY, full raw message
digest, internal timestamp and flags. It rechecks the original UID, folder
validity, content, flags and matching rule, then conditionally sets Deleted
using UNCHANGEDSINCE. It verifies both sides again before issuing UID EXPUNGE
for that one UID. The non-silent STORE reply must identify that UID, Deleted and
a higher MODSEQ. Roundup journals that sequence and requires an unchanged
value before expunging. Source absence and another destination check precede
the final checkpoint. OVERSIZE limits filtering only. Allow memory for
several copies of the largest matched message.

### Interrupted moves

The private roundup.data file holds the previous checkpoint and a pending
record with UIDs, validity values, flags for the chosen options, modification
sequence and fingerprints. Keep the directory lock and atomic rename support.
Back up this file with the configuration. Do not downgrade with pending moves.

1. Stop cron after a failure. Preserve roundup.data and inspect both folders
   by UID and UIDVALIDITY. Use a client that will not auto-expunge. A failed
   removal may leave the original flagged Deleted. Avoid emptying trash.
2. With the same settings, rules and mailbox identities, retry a transient
   failure. A tagged storage refusal allows another attempt. A known destination
   UID is verified again without another write. Recovery after a lost EXPUNGE
   reply requires a journaled STORE confirmation and a verified destination.
3. A lost delivery mapping cannot be inferred from identical bytes, even if
   only one new message matches. If STORE was interrupted and the source is
   Deleted without a recorded confirmation, Roundup cannot attribute the flag.
   Both cases require manual review. A changed MODSEQ also blocks expunge.
4. For unresolved cases, keep cron stopped. Back up the messages, verify the
   final contents and reconcile the affected source manually. Only after
   reconciliation, archive the state and preview a fresh scan in dry-run.
   A fresh scan includes all sources and can repeat earlier deliveries.

IMAP cannot atomically combine destination verification, source removal and
local persistence. Another client could remove the destination after a check
or submit an indistinguishable message during a lost acknowledgement. Avoid
concurrent writers and auto-expunge policies. Exactly-once delivery cannot be
guaranteed. The local lock covers only jobs sharing the same private directory.

## Confirmed ALL-INKL live results

The operator tested on ALL-INKL Business shared hosting with PHP 8.3.37
CLI, native PHP IMAP and a dedicated disposable mailbox. TLS, UIDPLUS,
CONDSTORE, dry-run protection, matching, copying and verified moves worked.
The source disappeared after the move. The message stayed unread and its
PDF attachment was preserved and opened successfully. Webmail showed the
red spam warning with `X-Spam-Flag: YES`. The `$Junk` keyword alone did
not produce the icon. Live execution exited 0 and repeat runs showed no
reported reprocessing.

The final Phase 1.3 retest on ALL-INKL Business with PHP 8.3.37 also
passed strict conditional STORE verification. The verified move removed
the inbox original. The unread destination showed the red spam warning
and its PDF opened successfully. Repeat execution showed no reported
reprocessing and the job exited 0. This test covers the observed mailbox
and server configuration. The IMAP races below still apply.

## ALL-INKL setup and cron

1. In a private shell, find the absolute CLI path with `command -v php`.
   Use the same binary for installation checks and scheduled runs. Check
   `php -v`, `php -m` (imap, iconv, openssl) and `php -i | grep memory_limit`.
   Follow Installation above with the account's private home directory.
   Confirm that the chosen path is outside all website directories.
2. Create a disposable mailbox and a destination folder. Confirm the exact
   IMAPS hostname and folder names in your account. Replace the private INI
   and filter contents with a minimal test, substituting your own values.

```ini
[COMMON]
DRY_RUN = true
MOVE_MESSAGES = false
MARK_SPAM_HEADER = true
MARK_JUNK = false
JUNK_TARGET = /Spam
OVERSIZE = 4096K

[ACCOUNT]
DEMO = "imaps://imap.example.invalid MAILBOX_LOGIN MAILBOX_PASSWORD"
```

```text
DEMO /INBOX > /Spam
A: /^Subject: roundup-disposable-test\r?$/im
A
```

3. Send a matching unread message with a sample PDF and a nonmatch.
   Run the absolute CLI and script paths and check `echo $?` immediately.
   Expect a preview and unchanged mail. Set DRY_RUN=false for a copy test.
   Check the icon and attachment. Enable MOVE_MESSAGES only for a separate
   test with **new mail** since completed UIDs are skipped. Verify removal,
   unread status, attachment, unrelated mail and a second run. Stop on errors.
4. In the hosting scheduler select a command job if available. Set the
   interval separately (for example every 15 minutes). Substitute absolute
   paths in this command. For a shell crontab prefix it with `*/15 * * * *`.

```sh
umask 077 && /absolute/path/to/php /private/ACCOUNT/roundup/roundup.php >>/private/ACCOUNT/roundup/cron.log 2>&1
```

Use a private rotated log and monitor exit status. Never schedule a public
URL. Start scheduled runs in dry-run and inspect the first log before
enabling writes. Use one job per private directory and avoid overlapping
mailboxes across installations.

## Remaining limitations and IMAP races

- Filtering is a heuristic view of MIME, not a complete parser. Malformed or
  uncommon encodings can miss matches. Raw attachments are never rebuilt from
  that view. Up to 512 MIME nodes and 32 nesting levels are supported.
- Header processing is bounded at 256 KiB and buffered messages at 32 MiB,
  with a lower effective budget under PHP memory limits. Native IMAP may
  allocate headers and UID lists before PHP checks them. Large mailboxes,
  pathological MIME or server responses can still exhaust memory. Check logs
  and reconcile any journal before retrying. OVERSIZE is a filtering setting.
- The move parser limits response lines and search results (100,000 UIDs).
  Unsupported flags, response forms and sequences above PHP_INT_MAX fail
  closed. Only the server can enforce concurrent access. Another client may
  change flags after the last check or expunge a Deleted original before
  local recovery. Stop competing writers during moves and recovery.
- The checkpoint is flushed and synced before same-directory rename.
  Directory durability on power loss depends on the hosting filesystem.
  Protect parent directories too. Do not share the job's OS account.

## Rules

Separate sections with blank lines. Lines beginning with # are comments.
Indented continuations join the preceding line. Account aliases and variable
names are case insensitive. Use slash paths for dot-separated mailboxes and URL
encoding for spaces. Pre-create destinations. Avoid overlapping aliases.

```text
DEMO /INBOX > NOTHING
A: /^Subject: allowed/im
A

DEMO /INBOX > /Spam
A: /^Subject: offer/im
B: /requested/i
C: /unwanted/i
(A && !B) || C
```

Rules run in file order within each source. The first match wins. NOTHING
protects the message from subsequent rules. Expressions allow named patterns,
parentheses, !, &, |, && and || in descending precedence. Unknown names,
malformed patterns, self-copies and copy cycles fail validation. See
[sample rules](sources/roundup.filter.example).

## Recovery and migration

The CLI groups rules by account and source, snapshots sorted UIDs, then reads
one new message at a time. A private JSON file (roundup.data) stores the last
completed UID and UIDVALIDITY per server, user and folder. A validity change
allows a dry preview from the start but blocks live work
until the mailbox identity and checkpoint have been reconciled. Each successful decision, including no match, is saved
by atomic replacement. A failed read, pending deletion, keyword failure, COPY or APPEND
failure or failed save stops that source before advancing past the affected
message. Copy mode can continue independent sources. A live move failure stops the run. Resolve pending deletions manually.

### Ordinary copy failures

Before COPY or APPEND the checkpoint records a pending copy. Even a reported
refusal can leave this marker because the native API cannot reliably classify
an uncertain write. A live retry stops before repeating it. Stop cron, preserve
private backups and compare source and destination by UID, date and contents.
If delivery is confirmed, reconcile the source so a fresh scan cannot deliver
it again (for example move it to an unfiltered holding folder). If delivery
failed, keep the original for retry. Archive the checkpoint only after
reconciling **all** sources and pending records. Preview the full rescan
before enabling writes. If uncertain, keep cron disabled and retain both copies.

### Upgrade checklist

**From earlier Phase 1 builds** — stop cron, resolve outstanding operations
with the installed version and back up configuration, filters, state and mail.
Install both PHP files together, retain clean JSON state, use separate login
and password fields after the endpoint, remove obsolete settings and check
permissions. Do not rename accounts or folders during recovery. Preview
before restarting. Never roll back code over a pending journal.

**Upgrading from 2.x** — stop cron, back up private files, move the legacy
serialized roundup.data aside and start in dry-run. Legacy state is rejected.
A fresh state scans all existing messages and can duplicate previous copies.
Changes to rules or code no longer reset progress automatically. To deliberately
rescan all mailboxes, stop cron and archive the JSON file after resolving pending
moves. Review first-match order and remove obsolete EXPUNGE settings.

## Offline validation

Run from the repository root. The PHP suite uses in-memory mailboxes. The
optional native integration suite requires Python 3 and OpenSSL and creates a
temporary TLS server on loopback. Neither suite needs an external mailbox.

```sh
php -l sources/roundup.php
php -l sources/move.php
php -l tests/run.php
php tests/run.php
python3 tests/loopback.py
python3 tests/moves.py
```

On Ubuntu with PHP 8.3, Phase 1.3 passed all three syntax checks,
87 PHP assertions, seven native TLS preview/copy scenarios and 27 move
TLS scenarios. Five retries succeeded and six stopped as intended.
Tests included a certificate hostname mismatch and concurrent changes. Expected fault cases print sanitized errors. See the PR checks for
results per revision. No production mailbox is used.

## Packaging

The first stable Roundup Plus version is **3.0.0**, continuing the
2.x history with a major change to configuration, state and delivery defaults.
Run `ant -f development/build.xml release` in a clean checkout for a local
ZIP only. It contains README.md, CHANGES, LICENSE, both PHP files and two
examples under sources/. Keep the original Apache 2.0 notices. The local Ant build does not tag or publish.

# Changes

[Read more](CHANGES)

# License

Copyright (C) 2024 Seanox Software Solutions

Licensed under the Apache License, Version 2.0 (the "License"); you may not use
this file except in compliance with the License. You may obtain a copy of the
License at

https://www.apache.org/licenses/LICENSE-2.0

Unless required by applicable law or agreed to in writing, software distributed
under the License is distributed on an "AS IS" BASIS, WITHOUT WARRANTIES OR
CONDITIONS OF ANY KIND, either express or implied. See the License for the
specific language governing permissions and limitations under the License.
