<?php
declare(strict_types=1);

/** @return array<string, string> code => label */
function report_reason_options(): array
{
    return [
        'harassment' => 'Harassment or abuse',
        'fake' => 'Fake or misleading profile',
        'spam' => 'Spam or scams',
        'inappropriate' => 'Inappropriate content',
        'underage' => 'Underage or child safety concern',
        'stalking' => 'Unwanted contact or stalking',
        'impersonation' => 'Impersonation',
        'dishonest_swap' => 'Dishonest username sharing',
        'other' => 'Other',
    ];
}

/** @return list<string> */
function report_reason_codes(): array
{
    return array_keys(report_reason_options());
}

function report_reason_valid(string $code): bool
{
    return isset(report_reason_options()[$code]);
}

function report_reason_label(string $code): string
{
    return report_reason_options()[$code] ?? $code;
}
