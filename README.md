Attempting to perform the InitializeDefaultDrives operation on the 'FileSystem' provider failed.
# Roundup Plus

Roundup Plus is a CLI mail filter for scheduled jobs on shared Linux hosting.
It reads IMAP messages, applies ordered regular-expression rules and **copies**
matches into existing folders. Originals stay in place. It never requests a
move, deletion or expunge. Dry-run is on by default.

## Installation

Use PHP CLI with iconv and IMAP, a trusted CA store and a filesystem supporting
directory locks and atomic rename. PHP 8.3 can provide IMAP as a bundled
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
cp sources/roundup.php "$HOME/roundup/"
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
  match by UID unless header marking selects APPEND. No rule deletes mail,
  even if a legacy EXPUNGE option is present.
- MARK_JUNK defaults to false. When enabled, a match for JUNK_TARGET (default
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
  contention. One nonblocking lock covers the entire private directory.

## Spam header marking

For a live match, Roundup fetches the complete raw message by UID with a
non-marking body read, even when OVERSIZE limited filtering. Allow memory
for the entire message and temporary copies. Roundup checks the byte count,
replaces the first top-level spam flag and removes duplicates and their
continuation lines. It leaves MIME parts, attachments and other headers
intact. Changing a field signed or oversigned by DKIM can invalidate the
signature on the copy. The original message content stays unchanged.

APPEND supplies the original internal date in UTC and the Seen, Answered,
Flagged and Draft flags. With MARK_JUNK enabled it also requests `$Junk`.
PHP's overview does not expose arbitrary keywords. The server controls which
flags it retains. Recent is server-managed and pending deletion blocks processing.
Only a successful APPEND acknowledgement without IMAP errors permits the
checkpoint to advance. This does not verify a webmail icon.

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
restarts that source. Each successful decision, including no match, is saved
by atomic replacement. A failed read, pending deletion, keyword failure, COPY or APPEND
failure or failed save stops that source before advancing past the affected
message. Independent sources can continue. Resolve pending deletions manually.

IMAP and local storage cannot commit together. A lost APPEND or COPY
acknowledgement or a crash before saving can cause a duplicate on retry. Inspect the destination
before retrying an ambiguous failure. Keep backups. Do not edit state during a run.

**Upgrading from 2.x** — stop cron, back up private files, move the legacy
serialized roundup.data aside and start in dry-run. Legacy state is rejected.
A fresh state scans all existing messages and can duplicate previous copies.
Changes to rules or code no longer reset progress automatically. To deliberately
rescan all mailboxes, stop cron and archive the JSON file. Folder rules now copy
instead of moving. Review first-match order and remove obsolete EXPUNGE settings.

## Offline validation

Run from the repository root. The PHP suite uses in-memory mailboxes. The
optional native integration suite requires Python 3 and OpenSSL and creates a
temporary TLS server on loopback. Neither suite needs an external mailbox.

```sh
php -l sources/roundup.php
php -l tests/run.php
php tests/run.php
python3 tests/loopback.py
```

Phase 1 passed both syntax checks, 46 PHP assertions and three loopback
scenarios (dry-run, rejected copy and successful copy) on PHP 8.3.38,
8.4.29 and 8.5.14. The latter two used IMAP 1.0.3. The simulated failures in
the PHP suite deliberately print error messages.

Phase 1.1 adds raw MIME and checkpoint tests and four APPEND scenarios.
**Header display in ALL-INKL remains unverified.** Use an isolated test
mailbox with synthetic messages only. Check TLS, folder delimiter, keyword
support, unread flags, cron locking, rejected destination recovery and repeat
runs before deployment. Never use production mailboxes for validation.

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
