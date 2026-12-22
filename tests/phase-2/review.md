# Acceptance review through Phase 2.3

[Original German catalog](test-catalog.md), RP2-001 through RP2-126.
Source SHA-256: `82050340ee221f0d9d52c2c7a3628a9c54dd26111c07f4c719583a0d2793f405`.
The supplied table remains unchanged. Acceptance here concerns offline decisions with intl available. A spam
decision is never evidence of delivery. All IDs below have prefix RP2-.

| IDs | Evidence and status |
| --- | --- |
| 001–056, 066–079, 099–112 | Accepted offline in [lists.php](lists.php) with the default engine and synthetic A–H rules. Checks include action and reason per alias. |
| 080–098 | Accepted offline in [sender.php](sender.php). Recording wrappers delegate to production matchers and verify actual inputs. Review rows verify no matcher calls. |
| 113–115, 117–126 | Accepted for offline validation and decisions in [config.php](config.php), subject to the snapshot scope below. |
| 116 | Partial. Deduplication and one block decision covered. Single target action needs transport. |
| 057–065 | Pending profile transport. Legacy regression tests do not establish profile behavior. |

That is 116 offline rows, one partial and nine pending. No row proves live
IMAP behavior, preservation of originals, or checkpoint safety in a future
profile adapter. Configuration rejection stops the entire preview.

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

## Integration considerations

5. **Domain scopes (RP2-008–024, 046–050, 109–112).** Keep address,
   exact host, tree including root, and suffix distinct. Require dot boundaries.
   Add a blocked subdomain under an exact blocked parent, multiple suffixes,
   tree roots, siblings and overlapping trees. Propose preserving local-part
   case and plus tags and rejecting trailing dots until explicitly approved.
   The catalog lacks separate local blacklist cases and same-action ties.
   Assert local before central whitelist and define a blacklist reason tie.
6. **Internationalization (RP2-093–096).** Keep the IDN exemption isolated to
   the four rows. Assert A-label and U-label equality, distinct ASCII lookalike
   and invalid-input review. Add mixed case, bidi, alternate separators and
   transitional mapping differences. PHP 8.3 preview needs iconv and uses
   intl/ICU for IDNs. Test with and without intl. Missing support must never
   turn an IDN into a default inbox decision. Phase 2.1 supports NFC UTF-8 local parts without case folding. No DNS or similarity service.
7. **Priorities and switches (RP2-023–026, 066–079, 126).** RP2-070 attributes
   spam to a domain restriction. A positive suffix rule that misses yields
   the default action, so preserve spam and propose reason default. Add
   simultaneous local and central hits. One catalog blacklist switch maps
   to both blacklist stages. A disabled list may retain entries (F).
   Distinguish E's retained local exceptions from A-only baseline language.
8. **Configuration (RP2-113–126).** RP2-115/116 require warning and
   deduplication. Repeated settings fail even when identical. RP2-024/126
   allow opposing business rules. Missing required configuration blocks all.
   The prototype validates one entire snapshot before use, so even one bad
   mailbox currently stops the preview. Decide whether unaffected mailboxes
   must continue. Require a present JSON [] for an empty referenced list.
   An omitted local reference means no local entries. RP2-125 validates the
   plan only. Source folder identity and route cycles need transport checks.
9. **Legacy precedence and transport.** The catalog does not specify how
   NOTHING or a legacy route interacts with a profile decision. Keep modes
   exclusive until defined. Add tests for an alias configured in both modes,
   changed rules during recovery and a diagnostic before a later UID.
   RP2-057–063 need separate copy and move assertions for MIME bytes and
   Seen. Legacy MARK_JUNK in copy mode can alter the original's keyword.
   Specify it as off for unchanged-original tests or approve a separate
   destination-only policy. RP2-064 must distinguish rejection from lost
   acknowledgement. RP2-065 should reuse the same UID, UIDVALIDITY and
   checkpoint after confirmed success. An indistinguishable second delivery
   or uncertain write cannot guarantee exactly-once behavior. Preserve
   manual recovery and never auto-expunge a diagnostic.
