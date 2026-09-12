# Sandgroper Date — Complete Matching Logic Reference

This document describes **exactly** how the Directory builds its member list, filters candidates, and assigns each **match %** (0–100). It reflects the implementation in:

- `includes/matching.php` — filter, score, sort
- `includes/profile_schema.php` — field helpers, hard-rule evaluation
- `includes/profile_catalog.php` — default weights, compatibility rules, hard rules
- `admin/profile_matching.php` — admin-editable configuration

**Defaults** below come from `profile_catalog_legacy_*()` factory seed data. After `migration_profile_catalog.sql`, admins can change weights and rule scores under **Admin → Profile matching**. The **formulas do not change** — only the numbers plugged into them.

---

## Table of contents

1. [Overview](#1-overview)
2. [Who enters the candidate pool](#2-who-enters-the-candidate-pool)
3. [Stage 1 — Hard filters (visibility)](#3-stage-1--hard-filters-visibility)
4. [Stage 2 — Match score (ranking)](#4-stage-2--match-score-ranking)
5. [Sub-scores: how 0.0–1.0 is assigned](#5-sub-scores-how-00-10-is-assigned)
6. [Score components and weights](#6-score-components-and-weights)
7. [Rationale for every default number](#7-rationale-for-every-default-number)
8. [Final percentage formula](#8-final-percentage-formula)
9. [Worked examples](#9-worked-examples)
10. [Edge cases](#10-edge-cases)
11. [Admin configuration](#11-admin-configuration)
12. [What match % does not include](#12-what-match--does-not-include)

---

## 1. Overview

Matching is **viewer-centric**: when you open the Directory, **you** are the viewer and every other eligible member is a **candidate**.

```
All active WA members (pool)
        │
        ▼
Hard filters  ──fail──►  Hidden (no card, no %)
        │ pass
        ▼
Compute sub-scores (0.0 – 1.0 each)
        │
        ▼
Weighted average × 100 → match % (integer, rounded)
        │
        ▼
Sort by % (default) or distance
```

| Mechanism | Effect on Directory |
|-----------|---------------------|
| **Hard filter** | Candidate **removed** entirely |
| **Sub-score** | Candidate **stays visible**; % rises or falls |
| **Prefer** (match button) | **Score only** — Prefer overlap component |
| **Essential** (`hard` mode) | **Hard filter** — candidate must have trait |
| **Never** | **Hard filter** — candidate must not have trait |
| **Ignore** | No filter, no score boost |

---

## 2. Who enters the candidate pool

Before matching runs, `directory.php` loads candidates who satisfy **all** of:

| Requirement | Default / source | Reason |
|-------------|------------------|--------|
| Not the viewer | — | Cannot match yourself |
| `deleted_at IS NULL` | — | Account active |
| `suburb != ""` | — | Location required |
| `profile_tier >= 1` | — | Profile setup complete |
| `last_active` within 30 days | `INACTIVE_HIDE_DAYS` | Hide stale profiles |
| No block either way | `blocks` table | Blocked users invisible |

Distance uses straight-line km (Haversine) between suburb coordinates.

---

## 3. Stage 1 — Hard filters (visibility)

Function: `matching_passes_hard_filters()` in `includes/matching.php`.

Evaluated **in order**. Any failure → candidate **excluded** (no match %).

### 3.1 Gender and looking-for (built-in)

```
userWantsOther = (your looking_for = "any") OR (your looking_for = their gender)
otherWantsUser = (their looking_for = "any") OR (their looking_for = your gender)
PASS if userWantsOther AND otherWantsUser
```

**Why:** Mutual intent — only show people who can reciprocate.

---

### 3.2 Catalog hard filter rules (admin)

Function: `profile_children_conflict()` evaluates **all active** rows in `profile_hard_rules`.

**Default rule:**

| Rule key | Field | Conflict pairs |
|----------|-------|----------------|
| `children_future_conflict` | `children_future` | `dont_want` ↔ `want` |

**Logic:** If viewer has slug A and candidate has slug B (either direction) → **conflict** → hidden.

**Why binary hide, not a score penalty:** Wanting children vs not wanting is treated as a fundamental life incompatibility. Admin can add more global pairs without users setting Essential.

**Not triggered by:** `open`, `unsure`, `prefer_not_say` (default rule only lists `dont_want`/`want`).

---

### 3.3 Distance (built-in)

```
PASS if distance_km IS NULL OR distance_km <= pref_distance_km
```

| Setting | Default |
|---------|---------|
| `pref_distance_km` | **50** km (range **5–5000** on Profile) |

**UI:** The distance slider on Profile uses an **exponential** scale (fine steps nearby, larger jumps at long range). The stored value is always plain km.

**Why hard filter:** Practical meeting constraint chosen by the user.

---

### 3.4 User **Never** preferences

For each option where **you** set match mode `never`:

- Candidate has that slug on **Me** → **hidden**
- `prefer_not_say` is never a Never target (skipped)

**Evaluated before Essential.**

**Why:** Explicit personal deal-breaker.

---

### 3.5 User **Essential** preferences

For each option where **you** set match mode `hard` (UI label **Essential**):

- Candidate **must** have that slug on **Me**
- Missing → **hidden**

**Why:** Non-negotiable requirements without penalising every minor difference in scoring.

---

## 4. Stage 2 — Match score (ranking)

Function: `compute_match_score()` — runs only after hard filters pass.

Each piece produces a **sub-score** from **0.0 to 1.0**, multiplied by a **weight**, then combined.

---

## 5. Sub-scores: how 0.0–1.0 is assigned

### 5.1 Age score (fixed, outside catalog)

Function: `matching_age_score()`  
Weight: **0.08** (hard-coded, not in `profile_score_components`)

| Candidate age vs your slider | Sub-score |
|------------------------------|-----------|
| Inside `pref_age_min` – `pref_age_max` | **1.0** |
| Outside range | **0.3** |

Defaults: min **18**, max **99**.

**Why 0.3 outside range:** Age is **not** a hard filter — someone outside your slider can still appear but ranks lower. The 0.3 sub-score applies a strong but not total penalty on the 8% age slice.

**Why weight 0.08:** Age matters but should not dominate trait-based compatibility.

---

### 5.2 Prefer overlap (user-driven)

Function: `matching_prefer_overlap_score()`

```
prefer_score = hits / total
```

| Situation | Sub-score |
|-----------|-----------|
| You set zero **Prefer** options | **0.5** (neutral) |
| Every Prefer option matches candidate Me | **1.0** |
| No Prefer options match | **0.0** |
| Half match | **0.5** |

**Why 0.5 when empty:** Users who leave all match buttons on Ignore are not penalised; ranking comes from other components.

---

### 5.3 Interests overlap

Function: `matching_overlap_score()` with cap = **5** (max interests selections)

```
interests_score = min(1.0, shared_count / 5)
```

| Shared interests | Sub-score |
|------------------|-----------|
| 0 | **0.0** |
| 1 | **0.2** |
| 2 | **0.4** |
| 3 | **0.6** |
| 4 | **0.8** |
| 5+ | **1.0** |

**Why divide by 5:** Normalises against the maximum interests someone can list, so shared hobbies move the score predictably.

---

### 5.4 Enum field compatibility (catalog rules)

Function: `matching_field_compat_best()` compares all viewer **Me** values × all candidate **Me** values per field and keeps the **best** score.

If either side has **no** Me values for that field → field skipped (`null`).

#### A. Exact rule (most enum fields)

Fields: `children_current`, `children_future`, `activity_level`, `lifestyle_pattern`, `education`, `occupation_category`, `religion`, `politics`, `diet`, `pets`, `communication_style`, `transport`

| Comparison | Default sub-score |
|------------|-------------------|
| Same option | **1.0** |
| Different options | **0.4** |
| Either `prefer_not_say` | **0.5** |

#### B. Personality matrix (`personality`)

| Pair | Sub-score |
|------|-----------|
| introvert ↔ introvert | **1.0** |
| extrovert ↔ extrovert | **1.0** |
| ambivert ↔ ambivert | **1.0** |
| introvert ↔ ambivert | **0.8** |
| ambivert ↔ introvert | **0.8** |
| extrovert ↔ ambivert | **0.8** |
| ambivert ↔ extrovert | **0.8** |
| introvert ↔ extrovert | **0.4** |
| extrovert ↔ introvert | **0.4** |
| Either `prefer_not_say` | **0.5** |
| Unlisted matrix pair | **0.4** |

#### C. Behaviour ordinal (`smoking`, `alcohol`)

Order: `none` (0) → `social` (1) → `regular` (2)

| Comparison | Sub-score |
|------------|-----------|
| Same level | **1.0** |
| Adjacent (e.g. none ↔ social) | **0.5** |
| Far (none ↔ regular) | **0.0** |
| Either `prefer_not_say` | **0.5** |
| Unknown slug | **0.5** |

#### D. Fallback (no rule row for field)

| Comparison | Sub-score |
|------------|-----------|
| Same | **1.0** |
| Different | **0.4** |
| `prefer_not_say` involved | **0.5** |

---

### 5.5 Component aggregation

For each score component (except interests):

```
component_score = mean(field sub-scores where both sides had data)
```

If **no** fields in the component have pairwise data → component omitted (its weight excluded from denominator).

**Interests** uses the overlap formula in §5.3 directly (not the enum rule system).

**Personality note:** The `personality` field is scored inside **lifestyle_alignment** (with activity + lifestyle) **and** again in the standalone **personality** component — deliberate extra weight on social fit.

---

## 6. Score components and weights

### Intended weight budget

| Source | Target sum |
|--------|------------|
| Catalog components (`profile_score_components`) | **0.92** |
| Age (fixed in code) | **0.08** |
| **Total** | **1.00** |

Admin save validates catalog weights sum to **0.92** (`profile_catalog_weights_valid()`).

### Factory default component weights (seed data)

| Component key | Label | Weight | Fields |
|---------------|-------|--------|--------|
| `match_prefer_overlap` | Prefer overlap | **0.250** | *(all user Prefer buttons)* |
| `lifestyle_alignment` | Lifestyle alignment | **0.200** | `activity_level`, `lifestyle_pattern`, `personality` |
| `interests` | Interests | **0.200** | `interests` |
| `personality` | Personality | **0.100** | `personality` |
| `behavioural` | Behavioural | **0.150** | `smoking`, `alcohol` |
| `advanced` | Advanced | **0.100** | `education`, `occupation_category`, `religion`, `politics`, `diet`, `pets`, `communication_style`, `transport` |

**Seed sum:** 0.250 + 0.200 + 0.200 + 0.100 + 0.150 + 0.100 = **1.000** (factory seed is 0.08 over the 0.92 admin target; adjust in Admin → Profile matching before saving if validation fails).

**Effective total weight** when all components active:

```
0.08 (age) + sum(active catalog weights)
```

Inactive components or zero weight are skipped entirely.

---

## 7. Rationale for every default number

### Weight design

| Value | Role | Why this magnitude |
|-------|------|-------------------|
| **0.25** Prefer overlap | Largest catalog weight | Direct statement of what the user wants in a partner |
| **0.20** Lifestyle alignment | Second tier | Day-to-day living compatibility (activity, social rhythm, personality) |
| **0.20** Interests | Second tier | Shared hobbies are strong connection predictors |
| **0.15** Behavioural | Third tier | Smoking/alcohol affect lifestyle but are partly covered by Essential/Never |
| **0.10** Personality (standalone) | Fourth tier | Extra emphasis on introvert/extrovert fit beyond lifestyle bundle |
| **0.10** Advanced | Fourth tier | Education, religion, etc. matter but are often optional profile detail |
| **0.08** Age | Fixed | Important filter-adjacent signal without overpowering traits |

### Sub-score design

| Value | Meaning | Why |
|-------|---------|-----|
| **1.0** | Perfect alignment on that slice | Full credit |
| **0.8** | Strong but not identical (personality bridges) | Ambivert pairs well with both extremes |
| **0.5** | Neutral / adjacent / unknown / prefer-not-to-say | Does not strongly help or hurt |
| **0.4** | Mismatch but not disqualifying | Keeps Directory rankings spread among viable candidates |
| **0.3** | Age outside range | Visible but deprioritised |
| **0.0** | No overlap (interests) or far behavioural gap | Maximum penalty within scoring (still visible unless Essential/Never) |

### Hard filter vs score

| Situation | Mechanism |
|-----------|-----------|
| Must not date smokers | **Never** on `regular` / **Essential** on `none` |
| Global kids conflict | **Hard rule** (automatic) |
| Different religion, still curious | **Exact mismatch 0.4** lowers % but does not hide |
| Non-smoker vs social smoker | **Ordinal 0.5** — moderate score hit |

---

## 8. Final percentage formula

```
weighted_sum = Σ (subscore_i × weight_i)
total_weight = Σ (weight_i)    // only for components that contributed
match %      = round((weighted_sum / total_weight) × 100)
```

**Rules:**

- Age always contributes weight **0.08**
- `match_prefer_overlap` processed separately (same math as other components)
- Other catalog components iterated in `sort_order`
- Component with `active = 0` or `weight ≤ 0` → skipped
- Component with no scoreable field data → skipped
- If `total_weight ≤ 0` → return **50** (neutral default)

**Rounding:** PHP `round()` to nearest integer — 84.6% → **85%**, 84.4% → **84%**.

---

## 9. Worked examples

Assume factory default weights, all components active, total catalog weight = **1.00**, age = **0.08**, **total_weight = 1.08**.

### Example A — Strong match (illustrative)

**You:** Age pref 25–40, Prefer Fitness + Non-smoker, Me: Fitness, Travel, Non-smoker, Moderate activity, Introvert.

**Candidate:** Age 32, Me: Fitness, Music, Non-smoker, Moderate activity, Introvert. 30 km away. No hard-filter conflicts.

| Piece | Sub-score | Weight | Contribution |
|-------|-----------|--------|--------------|
| Age | 1.0 | 0.08 | 0.080 |
| Prefer overlap | 2/2 = 1.0 | 0.25 | 0.250 |
| Lifestyle alignment | mean(1.0 activity, ?, 1.0 personality) — assume lifestyle homebody vs balanced = 0.4 → mean(1.0, 0.4, 1.0) = **0.80** | 0.20 | 0.160 |
| Interests | 1 shared / 5 = **0.2** | 0.20 | 0.040 |
| Personality | 1.0 | 0.10 | 0.100 |
| Behavioural | smoking 1.0, alcohol assume 0.5 → **0.75** | 0.15 | 0.113 |
| Advanced | assume sparse data, one field 1.0 → **1.0** | 0.10 | 0.100 |

```
weighted_sum = 0.080 + 0.250 + 0.160 + 0.040 + 0.100 + 0.113 + 0.100 = 0.843
match % = round(0.843 / 1.08 × 100) = round(78.06) = 78%
```

### Example B — Prefer drives the score

Same pair, but candidate lacks Fitness (only hits Non-smoker):

- Prefer overlap: **1/2 = 0.5** instead of 1.0 → contribution drops by **0.125**
- New % ≈ **66%** (roughly −12 points from one missed Prefer)

### Example C — Essential hides candidate

You: Essential **Non-smoker**. Candidate: **Regular smoker**.

- **Hard filter fails** before scoring → **no card, no %**

### Example D — Children hard rule

You: `children_future = want`. Candidate: `children_future = dont_want`.

- **Catalog hard rule fails** → hidden (even without Essential set)

### Example E — All sub-scores neutral

Every component = **0.5**, total_weight = 1.08:

```
match % = round(0.5 × 100) = 50%
```

### Example F — Perfect theoretical maximum

Every sub-score = **1.0**:

```
match % = round(1.0 × 100) = 100%
```

---

## 10. Edge cases

| Case | Behaviour |
|------|-----------|
| Either user missing Me values for a field | Field skipped in component average |
| Entire component has no data | Component weight excluded from denominator |
| User has no Prefer options | Prefer sub-score = **0.5** |
| Candidate outside age range | Still visible; age sub-score = **0.3** |
| Distance unknown (null coords) | Distance hard filter passes |
| `prefer_not_say` on either side | Usually **0.5** on that field comparison |
| Inactive catalog component | Ignored |
| Catalog tables missing | Legacy PHP defaults used |
| Sort = **Nearest** | Order by km only; % still shown on card |

---

## 11. Admin configuration

**Admin → Profile matching** controls:

### Score components

- Label, weight, sort order, active flag
- Which fields belong to each component (checkbox list)
- Weights must sum to **0.92** (age keeps **0.08**)

### Compatibility rules (per enum field)

| Rule type | Use when |
|-----------|----------|
| **Exact** | Same/mismatch/sentinel scores |
| **Personality matrix** | Full grid of pairwise scores |
| **Behaviour ordinal** | Ordered scale (none / social / regular) |

### Hard filter rules

- Global symmetric conflicts (field + slug pairs)
- Active flag per rule

**Changing admin numbers changes the % candidates receive** — but does not change hard-filter logic structure (except new hard-rule pairs).

---

## 12. What match % does not include

| Not in score | Where handled |
|--------------|---------------|
| Distance (km) | Hard filter only; **Nearest** sort uses km separately |
| Profile tier | Pool eligibility only |
| Last active recency | Pool eligibility only (30-day window) |
| Blocks | Pool exclusion |
| Incoming requests / messages | Activity banner, not % |
| Directory card **View profile** label | Static; expand loads traits only |
| Lazy **Summary** button | Optional AI/PHP paragraph on expand click — not part of match % |
| AI / DeepSeek | Summary feature only (not used in scoring or filtering) |

---

## Quick reference: default sub-score table

| Rule | Match | Mismatch | Sentinel | Special |
|------|-------|----------|----------|---------|
| Exact | 1.0 | 0.4 | 0.5 | — |
| Personality same | 1.0 | — | 0.5 | — |
| Personality intro↔extro | — | 0.4 | — | — |
| Personality with ambivert | — | — | — | 0.8 |
| Behaviour same | 1.0 | — | 0.5 | — |
| Behaviour adjacent | — | — | — | 0.5 |
| Behaviour far | — | 0.0 | — | — |
| Interests (per shared) | — | — | — | +0.2 per shared (max 1.0) |
| Age in range | 1.0 | — | — | — |
| Age out of range | — | — | — | 0.3 |
| Prefer (each option) | 1.0 hit / 0.0 miss | — | — | 0.5 if no Prefer set |

---

*Document version: matches codebase as of ASSET_VERSION 51. Implementation files: `includes/matching.php`, `includes/profile_catalog.php`, `includes/profile_schema.php`.*
