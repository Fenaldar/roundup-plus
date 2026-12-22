# Phase 2.4.1 · Advanced spam detection

## Implementation proposal and scope

Protect the display names selected for each profile. Keep the existing
sender parser and exact brand rules as the baseline. Enable ICU comparison
only for explicitly selected brands with a tested set of aliases. The
five additional interfaces are integration points for separate decisions.
No production email, authentication service or message reader is involved.

### Configuration

```ini
[brand volksbank]
name = "Volksbank"
aliases = ["VR Kundenservice"]
hosts = ["exact:volksbank.advanced.test"]
confusables = "icu"
```

Select the ID in the profile's brands array and enable the brands stage.
Aliases inherit the same switch and exact or tree hosts. Each label is
limited to 256 bytes, with up to 16 aliases per brand. Keep distinct
services separate when host policies differ. Duplicate labels after
normalization, space collapsing and lowercasing cause a configuration
error. Without mbstring only ASCII case is folded for this duplicate check.
The default is `confusables = "off"`. Exact aliases work independently.
Opting into ICU requires intl with Spoofchecker and Normalizer plus
mbstring. Missing support rejects the snapshot. Policy schema profile-v2
includes aliases, the opt-in flag and ICU runtime version. Review outstanding
operations under their original revision before changing versions.

All new domains are synthetic. Verify real sending hosts separately and
keep the resulting profile private. Short labels and ordinary surnames
can collide with brands even in exact mode.

### Why use ICU

[Unicode UTS #39, sections 4 and 5](https://www.unicode.org/reports/tr39/)
defines confusable comparisons through skeletons and separately describes
script analysis. Script mixing is common in international correspondence.
A mixed display name alone is poor evidence of a protected identity.

Use [PHP Spoofchecker::areConfusable](https://www.php.net/manual/en/spoofchecker.areconfusable.php)
to compare candidate pairs locally with the installed ICU data. This
avoids a hand-maintained alphabet or downloading tables at message time.
This is a scoped detector. It makes no claim to full UTS #39 conformance,
bidirectional skeleton generation or comprehensive mixed-script analysis.
ICU results can change across versions. Re-run the fixtures before upgrades.

### Decision path

1. Preserve the raw header and the parsed mailbox. Existing sender validation
   rejects malformed addresses, invalid encoding, forbidden format characters,
   zero-width spaces, joiners, non-joiners, soft hyphens, bidi controls and
   selected invisible marks before filtering. The Unicode cases produce
   `review/invalid-unicode`. Do not remove those characters and retry.
2. Run the existing blacklist stages and literal display-name checks.
   For an opted-in label, derive candidates from whole Unicode word runs,
   respecting its punctuation and separators. Compare only the candidate
   with the label. A Greek or Cyrillic token in an unrelated part of the
   name cannot enable approximate matching for a Latin word. Both
   mixed-script and single-script lookalikes can qualify.
3. On a separate detection copy, collapse spacing, remove a narrow set of
   overlay marks (U+0334–0338, U+20D2–20D3, U+20E5–20E6) and use NFD to
   identify stacked nonspacing marks. If removing a stack reveals a protected
   label, request review. Preserve ordinary single accents. Compare NFC
   candidates in original and lowercase forms. Overlong matching gaps,
   failed checks, suspect windows over 1,024 bytes or exhaustion of the
   1,024 candidate budget per evaluation require review. The budget counts
   comparisons across labels, including repeated tokens.
4. Check each detected brand's own hosts against the parsed From domain.
   One definite mismatch produces `spam/brands`. Unresolved comparisons
   produce `review/unavailable-brands` unless another definite mismatch
   wins. Compatible hosts continue. No skeleton or altered text becomes
   a mailbox, whitelist key, report field or authorization credential.

Known limits include visually similar glyphs outside the targeted scripts,
font-specific similarity, single accents, ASCII substitutions, alternative
punctuation and ICU data differences. Unusual legitimate names may need
review. Messages containing zero-width controls in legitimate writing remain
subject to the existing strict validation policy.

## Optional interfaces

[AdditionalChecks](../sources/profiles/AdditionalChecks.php) accepts separate
optional PHP implementations. Construct an Engine for the intended policy
and supply Evidence explicitly. No checks are registered by the CLI,
configuration loader or ProfileRun. No production scoring weights ship.

| Order after validation | Decision |
| --- | --- |
| Local then central blacklist | Existing block reasons win |
| Brand checks | Existing spam or review wins |
| AuthenticationRule | Evaluate a trusted alignment verdict |
| OwnDomainRule | Check the actual mailbox and trusted alignment |
| SubjectMatcher | Inspect a separately decoded subject |
| ContentMatcher | Inspect bounded text supplied by an adapter |
| SpamScorer | Block at or above an explicit positive integer threshold |
| Local then central whitelist, suffix, default | Existing behavior when earlier stages continue |

A missing implementation means disabled. An enabled rule with missing
required evidence, an indeterminate authentication verdict for an identity rule,
an exception or an indeterminate return produces a
sanitized review. A passing rule continues. None can directly grant inbox
access. Scorers declare missing inputs by returning null. The first terminal
result stops evaluation. Sender, subject and content must stay separate.

Future integration must establish a trusted inbound boundary, remove
untrusted authentication assertions and bind verified alignment to the
actual From domain before constructing Authentication. The enum is a data
contract and cannot prove provenance. Raw Authentication-Results headers
are never parsed here. Require explicit MIME, decoding, size, CPU and
privacy limits before fetching content. Include enabled implementations,
versions, trusted sources, thresholds and scoring inputs in the effective
policy revision before exposing any of these checks to recoverable work.

## Verification and rollout

Run `php8.3 tests/phase-2/run.php` with iconv, intl and mbstring.
The [new synthetic catalog](../tests/phase-2/advanced.json) supplements
the unchanged RP2 cases. [The runner](../tests/phase-2/advanced.php)
uses the production loader and engine for each brand pair. Only the
interface contract tests inject sample callbacks.

* U01–U09 cover Greek and Cyrillic substitutions, aliases and combining marks.
* U10–U18 and U26 verify that invalid Unicode remains a review.
* U19–U25 cover normalization, host isolation, multiple brands and titles.
* N01–N20 cover international names, mixed writing, ING boundaries and
  legitimate accents. Every configured label also has a compatible host
  and an unrelated host case.
* Additional checks cover MIME decoding, disabled settings, configuration
  rejection, input preservation, resource limits and decision precedence.

Keep deployment off. Before enabling a brand, evaluate false positives
on representative authorized data privately, verify the host inventory
and rerun the extension matrix. Synthetic tests establish behavior on
their inputs only. They cannot estimate detection rates on the reported
120-message collection.
