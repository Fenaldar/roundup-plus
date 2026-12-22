# Phase 2.4 acceptance evidence

Based on the [PHP 8.3 run with intl](https://github.com/Fenaldar/roundup-plus/actions/runs/51028499332).
CI compares all 142 rows on each full run. Each alias has its own row. Stages follow evaluation order. Rejected snapshots
show the matched diagnostic category and no active stages. Offline means
the decision or validation passed. Partial means transport evidence remains
open. See the [coverage notes](review.md) for scope.

| ID | Alias | Enabled stages | Expected | Actual | Status | Transport pending |
|---|---|---|---|---|---|---|
| RP2-001 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-002 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-003 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-004 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-005 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-006 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-007 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-008 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-008 | B | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-009 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-010 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-011 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-011 | B | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-012 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-013 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-013 | B | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-014 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-015 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-016 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-017 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-018 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/local-whitelist | inbox/local-whitelist | offline | — |
| RP2-019 | B | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-020 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/central-blacklist | spam/central-blacklist | offline | — |
| RP2-021 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-022 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/central-blacklist | spam/central-blacklist | offline | — |
| RP2-023 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/central-blacklist | spam/central-blacklist | offline | — |
| RP2-024 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/central-blacklist | spam/central-blacklist | offline | — |
| RP2-025 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-026 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-027 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-028 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-029 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-030 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-031 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-032 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-033 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-034 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-035 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-036 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-037 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-038 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-039 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-040 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-041 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-042 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-043 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-044 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-045 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-046 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-047 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-048 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-049 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-050 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-051 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-052 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-053 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-054 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-055 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-056 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-057 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | partial | PDF bytes |
| RP2-058 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | partial | MIME parts and bytes |
| RP2-059 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | partial | unread original |
| RP2-060 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | partial | read original |
| RP2-061 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | partial | unread target |
| RP2-062 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | partial | read target |
| RP2-063 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | partial | dry-run state |
| RP2-064 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | partial | failed delivery |
| RP2-065 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | partial | repeat delivery |
| RP2-066 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-067 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-067 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | inbox/default | inbox/default | offline | — |
| RP2-068 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-069 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-069 | D | local-blacklist, central-blacklist, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-070 | D | local-blacklist, central-blacklist, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-071 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/brands | spam/brands | offline | — |
| RP2-072 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-072 | E | local-blacklist, central-blacklist, brands, local-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-073 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/local-whitelist | inbox/local-whitelist | offline | — |
| RP2-073 | E | local-blacklist, central-blacklist, brands, local-whitelist, suffix | inbox/local-whitelist | inbox/local-whitelist | offline | — |
| RP2-074 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/local-whitelist | inbox/local-whitelist | offline | — |
| RP2-074 | F | local-blacklist, central-blacklist, brands, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-075 | F | local-blacklist, central-blacklist, brands, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-076 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/central-blacklist | spam/central-blacklist | offline | — |
| RP2-076 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/central-blacklist | spam/central-blacklist | offline | — |
| RP2-076 | G | brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-077 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | inbox/default | inbox/default | offline | — |
| RP2-077 | H | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/default | spam/default | offline | — |
| RP2-078 | H | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/default | spam/default | offline | — |
| RP2-078 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-079 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/brands | spam/brands | offline | — |
| RP2-079 | H | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/brands | spam/brands | offline | — |
| RP2-080 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/brands | spam/brands | offline | — |
| RP2-081 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-082 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-083 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-084 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | review/missing-from | review/missing-from | offline | — |
| RP2-085 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | review/multiple-from | review/multiple-from | offline | — |
| RP2-086 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | review/ambiguous-mailbox | review/ambiguous-mailbox | offline | — |
| RP2-087 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | review/invalid-address | review/invalid-address | offline | — |
| RP2-087 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | review/invalid-address | review/invalid-address | offline | — |
| RP2-088 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-089 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-090 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-091 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/brands | spam/brands | offline | — |
| RP2-092 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | inbox/default | inbox/default | offline | — |
| RP2-093 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-094 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-095 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-096 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | review/invalid-idn | review/invalid-idn | offline | — |
| RP2-097 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-098 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/brands | spam/brands | offline | — |
| RP2-099 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-100 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-101 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-102 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-103 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-104 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-105 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/brands | spam/brands | offline | — |
| RP2-106 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/brands | spam/brands | offline | — |
| RP2-107 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-108 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-109 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-110 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-111 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/brands | spam/brands | offline | — |
| RP2-111 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/brands | spam/brands | offline | — |
| RP2-112 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | spam/brands | spam/brands | offline | — |
| RP2-113 | global | none | reject/invalid list entry | reject/invalid list entry | offline | — |
| RP2-114 | global | none | reject/invalid list entry | reject/invalid list entry | offline | — |
| RP2-115 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/central-whitelist | inbox/central-whitelist | offline | — |
| RP2-116 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/central-blacklist | spam/central-blacklist | partial | single target action |
| RP2-117 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-118 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/default | spam/default | offline | — |
| RP2-118 | C | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist | inbox/default | inbox/default | offline | — |
| RP2-119 | global | none | reject/missing configuration | reject/missing configuration | offline | — |
| RP2-120 | global | none | reject/missing list | reject/missing list | offline | — |
| RP2-121 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | inbox/suffix | inbox/suffix | offline | — |
| RP2-122 | A | none | reject/unknown profile | reject/unknown profile | offline | — |
| RP2-123 | A | none | reject/invalid default | reject/invalid default | offline | — |
| RP2-124 | A | none | reject/duplicate setting | reject/duplicate setting | offline | — |
| RP2-125 | A | none | reject/missing target | reject/missing target | offline | — |
| RP2-126 | A | local-blacklist, central-blacklist, brands, local-whitelist, central-whitelist, suffix | spam/central-blacklist | spam/central-blacklist | offline | — |
