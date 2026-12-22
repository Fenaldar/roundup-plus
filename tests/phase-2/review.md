# Acceptance review through Phase 2.4.1

[Original German catalog](test-catalog.md), RP2-001 through RP2-126.
Source SHA-256: `82050340ee221f0d9d52c2c7a3628a9c54dd26111c07f4c719583a0d2793f405`.
The supplied table remains unchanged. Acceptance here concerns offline decisions with intl available. A spam
decision is never evidence of delivery. All IDs below have prefix RP2-.

The [evidence matrix](matrix.md) records each alias separately. With intl,
[acceptance.php](acceptance.php) loads private synthetic A–H configurations
for every row and repeats each decision through the production parser,
list matcher and brand detector. It validates expected diagnostics for
configuration failures before emitting their sanitized categories.
[coexistence.php](coexistence.php) adds cross-mailbox, legacy, review and
policy-change tests outside the 126 IDs.

| IDs | Status |
| --- | --- |
| 001–056, 066–115, 117–126 | 116 accepted for offline behavior |
| 057–065 | Nine partial. Filter decisions verified. Transport checks remain open. |
| 116 | Partial. Deduplication and one block decision verified. One target action needs transport. |

No live delivery or checkpoint behavior is established. Global errors and
mailbox errors both invalidate the complete snapshot. The profile suite
without intl still covers conservative diagnostics. The sender suite
separately checks matcher inputs across the four extension combinations.

## Brand evidence

[brands.php](brands.php) defines nine synthetic rules and extra edge tests.
025–026, odd IDs 029–045, 048–050, 055–056, 069 A, 071 C, 079 C+H,
080, 091, 098, 105–106 and 111–112 assert spam/brands. Even IDs 028–044,
046–047, 081 and 107–110 reach the central whitelist. 051–054 and
099–104 reach suffix. 069 D reaches suffix and 070 D reaches default.
090, 092 and 097 isolate non-display identity and address text.
See the [title policy and limitations](../../docs/phase-2.md#display-name-protection).

Separate tree-only checks isolate 109–110 (central whitelist) and 111–112
(default spam in a restricted test policy) before a brand hit can mask a
false match. Without intl these tree checks still run with ASCII mailboxes,
while 046–048 and 109–112 assert review/intl-required. For 093–094 the no-intl
safety result is review/intl-required. The loader rejects IDN rules there.

[config.php](config.php) checks 14 more IDs using private synthetic files.
113–114 and 119–120 reject invalid entries and missing files. 122–125
reject an unknown profile, invalid default, repeated setting and missing
move target. 115 yields inbox/central-whitelist, 116 and 126 yield
spam/central-blacklist, 117 and 121 yield inbox/suffix, and 118 yields
spam/default in A and inbox/default in C. The omitted local file in 121
differs from a missing named file. 116 verifies one effective block entry
for that sender and one decision only. No delivery runs in this suite.

## Separate advanced catalog

[advanced.json](advanced.json) adds 46 Unicode cases and 23 label pairs
across the 18 requested additions plus ING and PayPal. Each primary label
and alias has an unrelated host and a matching synthetic host. The
[advanced runner](advanced.php) checks these through loaded profiles,
with supplemental negative configuration, precedence and interface tests.
These cases run with intl and mbstring and do not alter the original
catalog or matrix. See [design and limits](../../docs/advanced-spam.md).

## Integration considerations

See the [routing and recovery contract](../../docs/phase-2.md#offline-routing-and-recovery).
The ordered tests model in-memory state only. In particular RP2-057–063
need separate copy, move and dry-run checks for attachment bytes, flags
and preservation of originals. Keep legacy MARK_JUNK off when testing
unchanged originals. RP2-064 must distinguish rejection from a lost
acknowledgement. RP2-065 needs the same source, UIDVALIDITY, UID and
checkpoint after confirmed success. A pending operation requires manual
reconciliation if its outcome cannot be proven.
