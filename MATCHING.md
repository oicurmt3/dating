# Sandgroper Date — Hard rules & preference highlights

How the **Directory** decides who you see and how your **My match** choices appear on cards.

**Code:** `includes/directory_prefs.php`, `includes/profile_hard_rules.php`, `includes/profile_catalog.php`  
**Admin:** **Admin → Hard rules** (`admin/profile_matching.php`)

Hard rules are **always on**. There is no match % and no “best match” sort.

---

## Overview

```
Eligible members (pool)
        │
        ▼
Hard rules (profile_hard_rules, active only)
        │ fail → hidden (no card)
        ▼ pass
Sort: Active (default) · New · Nearest · optional **Deal breaker** filter (profiles that hit your Never choices)
        │
        ▼
Card: tally chips (Essential / Prefer / Prefer not counts)
Expand: coloured Me-value chips for your match modes
```

| Layer | Behaviour |
|-------|-----------|
| **Hard rules** | Hide people from Directory (gender, age range, distance, Essential, Deal breaker, field clashes). |
| **Tally chips** | Green / blue / amber **numbers only** on each card (hidden when 0). Informational — does not sort. |
| **Expand chips** | Colour **their Me values**: green = Essential hit, blue = Prefer hit, amber = Prefer not hit. Plain if no My match set. |
| **Sort** | **Active** (`last_active`, default), **New** (`created_at`), **Nearest** (`distance_km`). |
| **Deal breaker filter** | Shows profiles that match at least one of your **Deal breaker** prefs (normally hidden by `user_never`). Other hard rules still apply; requests are disabled in this view. |

---

## Hard rule types

| Type | Effect |
|------|--------|
| `gender_looking_for` | Both-way gender / looking-for must align. |
| `age_range` | Hide when candidate age is outside viewer’s min–max age slider. |
| `distance` | Hide when straight-line distance exceeds viewer’s distance slider. |
| `user_essential` | Hide anyone missing a trait the viewer marked **Essential**. |
| `user_never` | Hide anyone who has a trait the viewer marked **Deal breaker**. |
| `field_pair_conflict` | Hide when one person has slug A and the other slug B on the same field (both ways). |

---


## Tally & expand chip rules

For each option slug on the candidate’s **Me** toggles, look up the viewer’s **My match** mode:

- `hard` + they have it → green (+1 tally)
- `prefer` + they have it → blue (+1 tally)
- `prefer_not` + they have it → amber (+1 tally)
- `never` → no chip (already hidden by hard rule)
- `ignore` / unset → plain chip, not counted

---

## Admin

- Add / edit / delete rows in `profile_hard_rules`.
- Import/export **matching** section in admin JSON uses `hard_rules` only (version 2).
- Factory defaults are seeded with `profile_hard_rules_default_seed()`.

Optional one-time sync if a live DB still had hide rows only in `profile_matching_rules`: run `migration_hard_rules_canonical.sql`.

---

## Deploy checklist

1. Upload changed PHP/CSS; hard refresh (bump `ASSET_VERSION`).
2. Verify `profile_hard_rules` is seeded in phpMyAdmin.
3. Smoke test: wrong gender hidden; Essential/Never hide; tally chips; expand chip colours; Active/New/Nearest sort; match requests still work.

Member-facing help: **[FAQ](faq.php)** (footer **FAQ**). Site overview: **[Why us](articles.php)**.
