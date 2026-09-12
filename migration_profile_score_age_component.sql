-- Add editable age score component (replaces hard-coded 0.08 in matching.php).
-- After running: open Admin → Profile matching and ensure all component weights sum to 1.000.
INSERT IGNORE INTO profile_score_components (component_key, label, weight, sort_order, active, field_keys)
VALUES ('age', 'Age range', 0.080, 0, 1, '[]');
