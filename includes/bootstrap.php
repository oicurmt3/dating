<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/perth_suburbs.php';
require_once __DIR__ . '/profile_schema.php';
require_once __DIR__ . '/profile_storage.php';
require_once __DIR__ . '/profile_teaser.php';
require_once __DIR__ . '/ai_settings.php';
require_once __DIR__ . '/deepseek.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/totp_ui.php';
require_once __DIR__ . '/messenger_swap.php';
require_once __DIR__ . '/report_reasons.php';
require_once __DIR__ . '/reports_submit.php';
require_once __DIR__ . '/messenger_swap_history.php';
require_once __DIR__ . '/user_messenger.php';
require_once __DIR__ . '/messenger_profile_fields.php';
require_once __DIR__ . '/directory_prefs.php';
require_once __DIR__ . '/profile_fields.php';
require_once __DIR__ . '/matching.php';
require_once __DIR__ . '/user_activity.php';
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/api_helpers.php';
require_once __DIR__ . '/identity.php';
require_once __DIR__ . '/step_up.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/auth_entry.php';
require_once __DIR__ . '/login_methods_panel.php';
require_once __DIR__ . '/swap_reveal_handles.php';
require_once __DIR__ . '/setup_admin.php';
require_once __DIR__ . '/layout.php';

init_session();
maintenance_tasks();
activity_banner_maybe_ack_on_leave();
