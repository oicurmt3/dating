# Sandgroper Date — Matching logic (plain-language reference)

How the **Directory** decides who you see and what **match %** each person gets.

**Code:** `includes/matching.php`, `includes/profile_matching_rules.php`, `includes/profile_catalog.php`  
**Admin:** **Admin → Matching** (`admin/profile_matching.php`) — scoring and hide live in one **Matching rules** list. Compatibility matrices stay per-field. Nothing is hard-coded in PHP except the formulas below.

Factory defaults come from seed data (`profile_catalog_legacy_*()` and `profile_matching_rules_default_seed()`). Change numbers in admin; the maths stays the same.

Site-wide switch: **Enable Match % and profile matching** (`profile_matching_settings`). When off, the Directory lists eligible members with no %, no matching hide, and no Best match sort.

---

## Table of contents

1. [Overview](#1-overview)
2. [Who can appear at all](#2-who-can-appear-at-all)
3. [Stage 1 — Hide rules (removed from Directory)](#3-stage-1--hide-rules-removed-from-directory)
4. [Stage 2 — Match % (ranking)](#4-stage-2--match--ranking)
5. [How each sub-score works (0.0–1.0)](#5-how-each-sub-score-works-00-10)
6. [Scoring rules & weights](#6-scoring-rules--weights)
7. [Final % formula](#7-final--formula)
8. [Examples](#8-examples)
9. [Edge cases](#9-edge-cases)
10. [Admin instructions (wording aligned with the UI)](#10-admin-instructions-wording-aligned-with-the-ui)
11. [What match % does not include](#11-what-match--does-not-include)

---

## 1. Overview

Matching is **viewer-centric**: when you open the Directory, **you** are the viewer; everyone else in the pool is a **candidate**.

```
Eligible members (pool)
        │
        ▼
Matching rules with hide (admin list, active only)
        │ fail → hidden (no card, no %)
        ▼ pass
Sub-scores (0.0 – 1.0 each) × scoring-rule weights
        │
        ▼
Weighted average × 100 → match % (rounded)
        │
        ▼
Sort by % (default) or distance
```

| What | Effect |
|------|--------|
| **Matching rule with hide** (active) | Person **removed** from your Directory |
| **Matching rule with weight** | Person **stays visible**; % goes up or down |
| **Prefer** (blue) | Affects **match %** only (Prefer overlap rule) |
| **Prefer not** (amber) | Affects **match %** only |
| **Essential** (green) | Hides people **only if** the `user_essential` matching rule is active |
| **Deal breaker / Never** (red) | Hides people **only if** the `user_never` matching rule is active |
| **No preference** (grey) | No filter, no score boost |

A single matching rule can **score**, **hide**, or **both**.

---

## 2. Who can appear at all

Before matching runs, `directory.php` loads candidates who satisfy **all** of:

| Requirement | Notes |
|-------------|--------|
| Not you | Cannot match yourself |
| Not an admin | `is_admin = 0` — admin accounts never appear in Directory, matching, or member-facing profile views |
| Active account | `deleted_at IS NULL` |
| Profile complete | `profile_tier >= 1`, suburb set |
| Recently active | Within `INACTIVE_HIDE_DAYS` (default 30) |
| Has not blocked you | SQL pool excludes rows where **they** blocked **you** (`blocks.blocker_id = candidate`) |
| Matchable member | `user_is_matchable_member()` also enforced in PHP when scoring/filtering |

People **you** blocked may still appear in the list with a blocked card state; they cannot receive new requests from you.

Distance (km) is calculated straight-line (Haversine) between suburbs for sorting and for the distance hide rule.

### Me trait data (scoring vs what members see)

| Context | Data source |
|---------|-------------|
| Match % and hide rules | `user_profile_values` (Me toggles), plus legacy fallback from `users.*` enum columns when a field has no rows (`profile_load_self_values_with_enum_fallback`) |
| Directory expand / public cards | `user_profile_values` **only** (`profile_public_self_map`) — legacy enum columns are never shown |

If a member clears all Me toggles but old enum columns still hold values, match % may still use those legacy values until the columns are cleared or overwritten. Public expand will show empty / placeholder text only.

---

## 3. Stage 1 — Hide rules (removed from Directory)

Function: `matching_passes_hard_filters()` → `matching_passes_hide_rules()` in `includes/matching.php`.

**Every** hide check is a row in **`profile_matching_rules`** with `hide_mode` other than `none`. Admin can turn rules off, edit them, add field-score or field-clash rows, or delete them. If no hide-capable rules are active, **no one is hidden by matching hide rules**.

If **Match % and profile matching** is off site-wide, this stage is skipped.

Seeded hide types (also migrated from the old `profile_hard_rules` table):

### Rule type: Gender & looking-for (`gender_looking_for`)

Hides people where gender and looking-for do not match **both ways**.

**Example:** You are a man looking for women — a woman looking for men appears; a woman looking for women does not.

```
youWantThem  = (your looking_for = "any") OR (your looking_for = their gender)
theyWantYou  = (their looking_for = "any") OR (their looking_for = your gender)
PASS if youWantThem AND theyWantYou
```

---

### Rule type: Max distance (`distance`)

Hides people farther away than **your** distance slider on Profile (`pref_distance_km`, default **50** km, range **5–5000**).

**Example:** Your max is 50 km and they are 120 km away → hidden.

- If distance cannot be calculated (missing coordinates), this rule **passes** (they stay visible).
- The Profile slider uses an **exponential** scale (fine steps nearby); the stored value is plain km.

---

### Rule type: Deal breaker / Never (`user_never`)

Hides anyone who has a trait you marked **Deal breaker** (red) on Profile.

**Example:** Deal breaker on “Regular smoker” → smokers disappear from your Directory.

- `prefer_not_say` is never treated as a Deal breaker target.

---

### Rule type: Essential / must-have (`user_essential`)

Hides anyone **missing** a trait you marked **Essential** (green) on Profile.

**Example:** Essential “Non-smoker” → only non-smokers appear in your Directory.

---

### Rule type: Field clash — option pairs (`field_pair_conflict`)

Hides pairs where one person has option A and the other has option B on the **same field** (works both ways).

**Default rule** `children_future_conflict`:

| Field | Pairs that clash |
|-------|------------------|
| `children_future` | `dont_want` ↔ `want` |

**Example:** You want children, they don’t want children → neither sees the other in the Directory (when this rule is active).

Admin adds more lines as `slug_a, slug_b` per row. Does not affect `open`, `unsure`, or `prefer_not_say` unless you add those pairs.

Field-score and interests rules can also hide using the same pair list when **Hide these option pairs** is ticked.

---

## 4. Stage 2 — Match % (ranking)

Function: `compute_match_score()` — runs **after** hide rules pass.

Each **scoring matching rule** (`weight > 0`) produces a sub-score from **0.0 to 1.0**, multiplied by its **weight**, then combined into one percentage. Hide-only rules (gender, distance, Essential, Never, field clash) do not count toward the 1.000 sum.

---

## 5. How each sub-score works (0.0–1.0)

### Age range (`age`)

Function: `matching_age_score()`

Compares **their age** to **your min–max age slider** on Profile.

| Their age vs your range | Sub-score |
|-------------------------|-----------|
| Inside range | **1.0** |
| Outside range | **0.3** |

**Important:** Age outside your range does **not** hide someone unless you tick **Hide people outside the viewer’s age range** on that rule. They still appear but rank lower.

**Example:** You want 30–45 and they are 42 → strong age score.

---

### Prefer overlap (`match_prefer_overlap`)

Function: `matching_prefer_overlap_score()`

Checks your **Prefer** and **Prefer not** buttons against their **Me** traits.

| Situation | Sub-score |
|-----------|-----------|
| No Prefer / Prefer not set | **0.5** (neutral) |
| All Prefer / Prefer not checks pass | **1.0** |
| None pass | **0.0** |
| Half pass | **0.5** |

**Example:** You Prefer “Fitness” — if they marked Fitness under Me, this part scores well. Prefer not “Smoker” — score is better if they did **not** mark Smoker.

Essential and Deal breaker do **not** affect this rule (they use the Essential / Never matching rules when those are active).

---

### Interests (`interests`)

Function: `matching_overlap_score()` with cap from profile field max selections (default **5**).

```
score = min(1.0, shared_interests / cap)
```

**Example:** You both picked Hiking and Music — more overlap = higher score.

Only uses special overlap logic when the rule key is exactly **`interests`**. Optional conflict pairs on this rule apply to the `interests` field only.

---

### Enum fields (compatibility rules)

Function: `matching_field_compat_best()` — best score across all your Me values × all their Me values for that field.

If either side has no Me data for a field → field skipped for that scoring rule.

Admin sets a **compatibility rule** per enum field (**Admin → Matching → Compatibility rules**):

#### Exact match / mismatch

Best for religion, diet, pets, etc.

| Comparison | Default score |
|------------|---------------|
| Same option | **1.0** (match score) |
| Different options | **0.4** (mismatch score) |
| Either “Prefer not to say” | **0.5** (sentinel score) |

#### Personality matrix

Best when opposites can still work (e.g. introvert + extrovert = 0.4, introvert + introvert = 1.0).

#### Behaviour ordinal

Best for stepped habits (none → social → regular).

| Comparison | Default score |
|------------|---------------|
| Same level | **1.0** |
| One step apart | **0.5** (adjacent) |
| Two+ steps apart | **0.0** (far) |
| Either “Prefer not to say” | **0.5** |

#### No rule configured

Fallback: same **1.0**, different **0.4**, prefer not to say **0.5**.

---

### Rule aggregation

For each scoring matching rule (except interests, which uses overlap directly):

```
rule_score = average of field sub-scores where both people had data
```

If no fields had data → that rule’s weight is **skipped** for this pair.

---

## 6. Scoring rules & weights

Scoring rows live in **`profile_matching_rules`** (`weight > 0`). Active scoring weights must sum to **1.000** (admin validates on save). Hide-only rules are exempt.

### Factory default weights (seed)

| Key | Label (admin) | Weight | Fields / notes |
|-----|---------------|--------|----------------|
| `age` | Age range | **0.080** | Uses age slider — no field list |
| `match_prefer_overlap` | Prefer overlap | **0.230** | All Prefer / Prefer not buttons |
| `lifestyle_alignment` | Lifestyle alignment | **0.180** | `activity_level`, `lifestyle_pattern`, `personality` |
| `interests` | Interests | **0.180** | `interests` (chip overlap) |
| `personality` | Personality | **0.090** | `personality` (often matrix rule) |
| `behavioural` | Behavioural | **0.140** | `smoking`, `alcohol` (often ordinal) |
| `advanced` | Advanced | **0.100** | education, religion, pets, etc. |

**Sum:** **1.000**

Inactive scoring rules or zero weight are ignored. Admin can add field-score or field-clash rules, edit weights, or delete rules (then rebalance scoring weights to 1.000).

---

## 7. Final % formula

```
weighted_sum = Σ (subscore × weight)   // only rules that contributed
total_weight = Σ (weight)              // same set
match %      = round((weighted_sum / total_weight) × 100)
```

**Rules:**

- Every active scoring rule with data contributes its weight (including **age**).
- `match_prefer_overlap` uses the same weighting maths as other scoring rules.
- Rule with `active = 0` or `weight ≤ 0` → skipped for scoring.
- Rule with no scoreable data → skipped.
- If `total_weight ≤ 0` → return **50** (neutral default).

---

## 8. Examples

Assume factory weights, all scoring rules active, all default hide rules active.

### A — Strong match (illustrative)

**You:** Age 25–40, Prefer Fitness + Non-smoker, Me: Fitness, Non-smoker, Moderate, Introvert.  
**Them:** Age 32, Me: Fitness, Non-smoker, Moderate, Introvert. Within distance. No hide-rule clash.

Rough result: high Prefer overlap, good lifestyle/personality alignment → **~75–85%** depending on interests and advanced fields.

### B — One missed Prefer

Same pair, but they lack Fitness (only Non-smoker matches):

- Prefer overlap drops (e.g. 1/2 = **0.5** instead of 1.0) → match % falls noticeably (often ~10–15 points).

### C — Essential hides them

You: Essential **Non-smoker**. Them: **Regular smoker**.

- If `user_essential` rule is **active** → **hidden** before scoring.
- If admin **disabled** that matching rule → they stay visible; score may still be low from behavioural / Prefer overlap.

### D — Children field clash

You: want children. Them: don’t want children.

- If `children_future_conflict` is **active** → **hidden**.
- Admin can delete or disable this rule to allow them to appear (with a lower % from other factors).

### E — Age outside range but visible

You: age range 25–40. Them: age 50.

- Not hidden (age hide is off by default).
- Age sub-score = **0.3** → lowers match % but they can still appear.

### F — All neutral

Every sub-score **0.5**, all weights contribute → **~50%**.

---

## 9. Edge cases

| Case | Behaviour |
|------|-----------|
| Missing Me data on a field | Field skipped in that rule’s average |
| Whole scoring rule has no data | Its weight excluded from denominator |
| No Prefer / Prefer not set | Prefer overlap = **0.5** |
| Distance unknown (null coords) | `distance` rule passes |
| Matching rule inactive | That check skipped entirely |
| All hide rules off | No catalog hiding; pool rules (blocks, etc.) still apply |
| Site matching toggle off | No %, no hide rules; sort options are **Recently active** and **Nearest** (not Best match) |
| Sort = **Nearest** | Order by km; % still shown on card (when matching is on) |
| Admin account | Never in pool, never scored, never matchable (`create_match()` throws if either party is admin) |
| Catalog / matching-rules tables missing | Legacy PHP defaults used |

---

## 10. Admin instructions (wording aligned with the UI)

**Admin → Matching** (`admin/profile_matching.php`)

### Page layout

1. **Match % feature** — site-wide on/off. Save the checkbox. When off, members still browse eligible people; settings below stay saved.
2. **Add matching item** — create a **Matching rule** or a **Compatibility rule**.
3. **Matching rules** — one editable list (score, hide, or both). Save the whole list with **Save matching rules**.
4. **Compatibility rules** — per-field exact / matrix / ordinal scores that feed match % only.
5. **Import / export** — **Export JSON** / **Import JSON** on this page (and on other admin sections) via `admin/import_export.php`. Section `matching` includes matching rules, compatibility rules, and the Match % toggle. Dashboard **Export all** / **Import all** uses the same `sandgroper-admin` format. Scoring weights in the file must still sum to 1.000.
6. **Reset** — restore fields, options, matching rules, and compatibility rules to factory defaults. User answers are not deleted.

### Matching rules — what to edit

- **Fields** (field-score rows) — tick which profile fields belong here. A new field on **Profile fields** does **not** score until you tick it on a scoring rule.
- **Key, Type, Label, Weight** (scoring rows), **Sort, Active, Delete**.
- Hide extras only when the type needs them (age-range checkbox, conflict pairs, or seeded hide help).
- Scoring weights must sum to **1.000**. Hide-only rules (weight 0) are exempt. The live total is **Scoring weights (active, above 0)**.
- **Active** off = ignored but kept. **Delete** removes the row.

Special keys / types (already seeded — do not add a second copy):

- **`match_prefer_overlap`** — no field list; scans all Prefer / Prefer not choices.
- **`age`** — no field list; uses age min–max slider; optional hide outside range.
- **`interests`** — chip overlap; optional conflict pairs on `interests` only.
- Seeded hide types: gender, distance, Essential, Never.

Addable types:

- **Field score** — pick fields, set a weight, optionally hide conflict pairs on those fields.
- **Field clash** — hide-only; one field + `slug_a, slug_b` lines.

### After you add or edit fields / options

On **Admin → Profile fields**, then return here:

| You changed… | Then do this |
|--------------|--------------|
| New field | Tick it on a field-score matching rule (or add a new field-score rule). Add a compatibility rule if it is an enum. Admin → Profile fields shows AI suggestions and lists rules that already use the field. |
| Deleted / deactivated field | Untick it from scoring rules. Remove clash pairs that used it. |
| New option slug | Add clash pairs only if that combination should hide people. Compatibility matrix/ordinal lists refresh from the field’s options. |
| Renamed option slug | Update clash-pair lines to the new slug. Old slugs in pairs stop matching. |

### Compatibility rules

Turns two profile answers into a score (0–1) for match %.

| Admin rule type | Use when |
|-----------------|----------|
| **Exact match / mismatch** | Same answer = high; different = lower; prefer not to say = neutral |
| **Personality matrix** | Grid for each combination (opposites can score mid-range) |
| **Behaviour ordinal** | Habits on a scale (none → social → regular) |

Does **not** control Essential / Deal breaker hiding — that is matching hide rules.

### Hide behaviour on matching rules

| Type | How it hides |
|------|----------------|
| **Gender & looking-for** | Mutual gender/intent (when active) |
| **Max distance** | Viewer’s km slider |
| **Deal breaker (Never)** | Viewer’s red Never buttons |
| **Essential (must-have)** | Viewer’s green Essential buttons |
| **Field clash** | Site-wide slug pairs on one field |
| **Field score / Interests** | Optional conflict pairs on fields in that rule |
| **Age** | Optional: hide outside the viewer’s age range |

Turn **Active** off or **Delete** to stop that check. Any one matching hide rule can remove a pair.

### Migrations (existing databases)

Run each file **once**, in order, skipping any already applied. If phpMyAdmin rejects a multi-statement file, run each statement separately.

Typical matching-related sequence on an older live DB:

1. `migration_profile_catalog.sql` — field catalog tables (if missing)
2. `migration_profile_matching_enabled.sql` — site toggle (`profile_matching_settings`)
3. `migration_profile_matching_rules.sql` — unified `profile_matching_rules` table (three statements: `CREATE TABLE`, then two `INSERT … ON DUPLICATE KEY UPDATE` from legacy score components and hard rules)
4. Optional follow-ups as needed: `migration_profile_hard_rules_defaults.sql`, `migration_profile_score_age_component.sql`, `migration_profile_match_summaries.sql` (Summary cache), `migration_ai_settings.sql` (admin-only Summary / field-suggestion toggles)

Fresh installs get `profile_matching_rules` and related tables from `schema.sql`.

---

## 11. What match % does not include

| Not in score | Where handled |
|--------------|---------------|
| Distance (km) | Matching rule `distance` (hide) + **Nearest** sort (order only) |
| Gender / looking-for | Matching rule `gender_looking_for` |
| Essential / Never | Matching rules `user_essential` / `user_never` |
| Profile completeness | Pool eligibility only |
| Last active / blocks | Pool eligibility only |
| Match requests / activity | Matches page / activity banner, not % |
| **Summary** button | Optional lazy text on Directory expand (click-only, rate-limited) — not used in scoring |
| **View profile** expand | Shows Me toggles only; loaded from `member_profile_expand.php` |

---

## Quick reference — default sub-scores

| Area | Good fit | Poor fit | Neutral / edge |
|------|----------|----------|----------------|
| Exact enum rule | 1.0 same | 0.4 different | 0.5 prefer not to say |
| Personality matrix | 1.0 same | 0.4 intro↔extro | 0.8 with ambivert |
| Behaviour ordinal | 1.0 same | 0.0 far apart | 0.5 adjacent |
| Interests | +0.2 per shared (max 1.0) | 0.0 none shared | — |
| Age | 1.0 in range | 0.3 outside | — |
| Prefer overlap | 1.0 all hit | 0.0 none | 0.5 no prefs set |

---

*Document version: matches codebase as of ASSET_VERSION 81. Implementation: `includes/matching.php`, `includes/profile_matching_rules.php`, `includes/profile_catalog.php`, `includes/profile_storage.php` (public Me map), `includes/functions.php` (admin exclusion), `admin/profile_matching.php`, `admin/import_export.php`.*
