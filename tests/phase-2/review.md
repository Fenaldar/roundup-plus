# Acceptance review through Phase 2.2

[Original German catalog](test-catalog.md), RP2-001 through RP2-126.
Source SHA-256: `82050340ee221f0d9d52c2c7a3628a9c54dd26111c07f4c719583a0d2793f405`.
The supplied table remains unchanged. The interpretations and additional
fixtures below are proposals. None replaces a catalog expectation.

## Coverage by area

| IDs | Current evidence | Acceptance still needed |
| --- | --- | --- |
| RP2-001–007 | Fixture addresses drive suffix/default tests | Complete profile A with all matchers |
| RP2-008–027 | Real address, exact, tree, scope and conflict decisions | Production brand stage, especially 025–026 |
| RP2-028–056 | Brand selection and detector boundary | Actual display-name tests for all nine brands |
| RP2-057–065 | Legacy PHP and TLS suites remain regression gates | Profile-driven synthetic transport, attachment, flag, retry and failure assertions |
| RP2-066–079 | A–H decisions and reasons for every listed alias | Replace synthetic brand answers |
| RP2-080–098 | Sender probes plus real IDN matches for 093–095 | Full production brand and list profile |
| RP2-099–112 | Real tree checks for 109–112 | ING and Amazon brand detection |
| RP2-113–126 | Private-file validation and engine decisions | Scope policy and single target action in 116 |

The tests check ID continuity and use table values for selected fixtures.
An assertion count is not a count of accepted rows. For each future test
record ID, alias, enabled stages, expected and actual action and reason,
transport mode and evidence of side effects separately. Restore input state
between cases except the second pass in RP2-065.

## Phase 2.2 list evidence

[run.php](run.php) includes [lists.php](lists.php). The matrix reads the
catalog sender and display fields for 41 IDs. Each line records alias,
expected action/reason and observed action/reason. No sender values are
logged. The synthetic brand double supplies only fixture answers. All rows
that depend on that detector remain partial, including non-hit paths.
The following pairs summarize the expected and checked outcomes with intl.
An ID with multiple aliases can appear in more than one row.

| Expected and observed action/reason | RP2 IDs and aliases (A unless specified) |
| --- | --- |
| inbox/central-whitelist | 008, 011, 013 (each A+B), 015–016, 027, 068, 072, 075 F, 093–094, 109–110 |
| inbox/local-whitelist | 018, 073 A+E, 074 |
| spam/central-blacklist | 020, 022–024, 076 A+C |
| inbox/suffix | 021, 066, 069 D, 076 G, 078 A |
| spam/default | 009–010, 012, 014, 017, 019 B, 067 A, 070 D, 072 E, 074 F, 077–078 H, 095 |
| inbox/default | 067 C, 077 C |
| spam/brands (synthetic only) | 025–026, 069 A, 071 C, 079 C+H, 111 A+C, 112 C |

Separate tree-only checks isolate 109–110 (central whitelist) and 111–112
(default spam in a restricted test policy) before a brand hit can mask a
false match. Without intl these tree checks still run with ASCII mailboxes,
while the non-ASCII display matrix is skipped. For 093–094 the no-intl
safety result is review/intl-required. The loader rejects IDN rules there.

[config.php](config.php) checks 14 more IDs using private synthetic files.
113–114 and 119–120 reject invalid entries and missing files. 122–125
reject an unknown profile, invalid default, repeated setting and missing
move target. 115 yields inbox/central-whitelist, 116 and 126 yield
spam/central-blacklist, 117 and 121 yield inbox/suffix, and 118 yields
spam/default in A and inbox/default in C. The omitted local file in 121
differs from a missing named file. 116 verifies one effective block entry
for that sender and one decision only. No delivery runs in this suite.

## Phase 2.1 sender coverage

[Sender tests](sender.php) read the supplied rows and verify ID continuity,
action, reason for decisive outcomes and exact inputs to synthetic matchers.
Each diagnostic must stop before any matcher runs. These are parser and
decision-contract tests. The production list checks run separately.

| Catalog IDs | Evidence |
| --- | --- |
| RP2-080–081 | Encoded ING name, actual host, simulated brand mismatch or exact whitelist |
| RP2-082–083 | Empty display and real suffix/default decisions |
| RP2-084–087 | Missing, duplicate, list and invalid From with unrelated Sender and Return-Path |
| RP2-088–090 | Conflicting Reply-To and brand text in the local part cannot supply policy identity |
| RP2-091–092 | Same host with different display names in the open policy |
| RP2-093–096 | Unicode/Punycode equivalence, ASCII lookalike and invalid A-label |
| RP2-097–098 | Quoted display addresses cannot supply list or authorized brand host identity |

CI runs with both intl and mbstring, each individually and neither.
RP2-093 and 094 require intl for their catalog inbox result. Without intl
the safety test expects review before any matcher call, so two matcher
input assertions are inapplicable. These fallback expectations do not
replace the original catalog. Additional tests cover malformed MIME,
encoded controls, folds, injection, size limits, escaped quotes, Unicode
composition, case and quoted local parts. The CLI test keeps a sentinel
checkpoint intact even on review. Live UID blocking remains an integration
requirement.

## Decisions to confirm before expanding the engine

1. **Brand scope (RP2-025–050, 080–081, 090–092, 097–098).** Use only the
   decoded From display name. Compare the actual From domain against the
   detected brand's own hosts. Neither subject, body, Reply-To, local part
   nor an address printed inside the display name can authorize it.
   A valid brand host merely clears that check. Add a valid brand host
   without a whitelist entry in E to prove it does not grant inbox access.
   Repeat foreign-host negatives in C and assert the reason to avoid a
   false pass via A's spam default.
2. **ING boundaries (RP2-051–056, 099–108).** RP2-051 says "ING mitten
   im Wort", but Planung does not contain ing. Keep it as a negative control.
   RP2-052 and 103 repeat Engineering. Add a true interior occurrence and
   Unicode letters, combining marks, digits, underscore and punctuation
   around the name. Proposed rule: case-insensitive whole tokens bounded
   by characters outside letters, marks and digits, with hyphen a boundary.
   Decide explicitly whether underscore is a separator. Add title and subject
   negatives in an open profile with an asserted reason.
3. **Title exception (RP2-054).** Preserve the proposed inbox expectation.
   A general case-insensitive exception for Ing. would also exempt lookalikes.
   Test exact leading mixed-case Ing. followed by a plausible personal name
   separately from ING. Service, Ing. Kundenservice, repeated titles and
   an additional brand. Agree on a testable name grammar and bypass policy
   before enabling any exception. A title must never whitelist an address.
4. **Multiple brands.** No row specifies a display name containing two
   enabled brands. Propose checking every detected enabled brand and returning
   spam if any host mapping fails, independent of order. Test one authorized,
   both authorized, neither authorized and one disabled. Decide overlapping
   names, multiword spacing, punctuation, case folding and normalization.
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
   turn an IDN into a default inbox decision. Phase 2.1 supports NFC UTF-8 local parts without case folding. No DNS or similarity service. Full Unicode brand handling may
   need mbstring and intl in a later phase.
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
