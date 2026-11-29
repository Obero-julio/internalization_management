<?php
/**
 * Approval & requirements workflow helpers (applicant side).
 *
 *  1. Applicant submits the pre-registration            -> status "submitted"
 *  2. Admin reviews it                                   -> "under_review"
 *  3. Admin approves / rejects; applicant is notified    -> "approved" / "rejected"
 *  4. ONLY after approval the document stage opens
 *  5. Applicant sees that program's checklist and uploads each document to the right application
 */

if (!function_exists('wfNormalize')) {
    function wfNormalize($status): string
    {
        $s = strtolower(trim((string)$status));
        return $s === '' || $s === 'pending' ? 'submitted' : $s;
    }
}

/** Document submission is open only for an approved application. */
if (!function_exists('wfDocumentsUnlocked')) {
    function wfDocumentsUnlocked($status): bool
    {
        return wfNormalize($status) === 'approved';
    }
}

/** Statuses that have already passed approval (templates and uploaded files stay viewable). */
if (!function_exists('wfPassedApproval')) {
    function wfPassedApproval($status): bool
    {
        return in_array(wfNormalize($status), ['approved', 'traveling', 'completed'], true);
    }
}

if (!function_exists('wfStatusLabel')) {
    function wfStatusLabel($status): string
    {
        return match (wfNormalize($status)) {
            'submitted'    => 'Submitted',
            'under_review' => 'Under review',
            'approved'     => 'Approved',
            'rejected'     => 'Rejected',
            'traveling'    => 'Traveling',
            'completed'    => 'Completed',
            default        => ucwords(str_replace('_', ' ', (string)$status)),
        };
    }
}

/**
 * Build the four stepper stages.
 * $docs = ['done' => int, 'total' => int] (required documents only), optional.
 * Each stage: [key, title, caption, state(done|current|locked|error), icon]
 */
if (!function_exists('wfStages')) {
    function wfStages($status, ?array $docs = null): array
    {
        $s        = wfNormalize($status);
        $approved = wfPassedApproval($s);
        $rejected = $s === 'rejected';
        $inReview = $s === 'under_review';
        $total    = (int)($docs['total'] ?? 0);
        $done     = (int)($docs['done'] ?? 0);
        $docsDone = $approved && $total > 0 && $done >= $total;

        $stages = [];
        $stages[] = ['submit', 'Pre-registration', 'Application submitted', 'done', 'fa-paper-plane'];

        $stages[] = ['review', 'Admin review',
            ($approved || $rejected) ? 'Review completed' : ($inReview ? 'Being reviewed now' : 'Waiting for the administrator'),
            ($approved || $rejected) ? 'done' : 'current', 'fa-magnifying-glass'];

        if ($approved) {
            $stages[] = ['decision', 'Decision', 'Approved. You were notified', 'done', 'fa-circle-check'];
        } elseif ($rejected) {
            $stages[] = ['decision', 'Decision', 'Not approved. You were notified', 'error', 'fa-circle-xmark'];
        } else {
            $stages[] = ['decision', 'Decision', 'You will be notified', 'locked', 'fa-bell'];
        }

        if ($rejected) {
            $stages[] = ['docs', 'Documents', 'Not applicable', 'locked', 'fa-folder-open'];
        } elseif (!$approved) {
            $stages[] = ['docs', 'Documents', 'Opens after approval', 'locked', 'fa-lock'];
        } elseif ($docsDone) {
            $stages[] = ['docs', 'Documents', 'All required files uploaded', 'done', 'fa-folder-open'];
        } else {
            $cap = $total > 0 ? "{$done} of {$total} required uploaded" : 'Upload your requirements';
            $stages[] = ['docs', 'Documents', $cap, 'current', 'fa-file-arrow-up'];
        }
        return $stages;
    }
}

if (!function_exists('wfRenderStepper')) {
    function wfRenderStepper($status, ?array $docs = null): string
    {
        $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $html = '<ol class="wf-stepper" aria-label="Application progress">';
        foreach (wfStages($status, $docs) as $i => [$key, $title, $caption, $state, $icon]) {
            $aria = $state === 'current' ? ' aria-current="step"' : '';
            $glyph = $state === 'done' ? 'fa-check' : ($state === 'error' ? 'fa-xmark' : $icon);
            $html .= '<li class="wf-step wf-' . $e($state) . '"' . $aria . '>'
                  .  '<span class="wf-dot"><i class="fa-solid ' . $e($glyph) . '" aria-hidden="true"></i></span>'
                  .  '<span class="wf-text"><strong>' . ($i + 1) . '. ' . $e($title) . '</strong>'
                  .  '<small>' . $e($caption) . '</small></span></li>';
        }
        return $html . '</ol>';
    }
}

/** Plain-language banner for the current state: [tone, icon, headline, body] */
if (!function_exists('wfBanner')) {
    function wfBanner($status): array
    {
        return match (wfNormalize($status)) {
            'submitted'    => ['info',    'fa-hourglass-half', 'Your pre-registration was received',
                               'The administrator will review it. You will get a notification with the decision. Document upload opens only after approval.'],
            'under_review' => ['info',    'fa-magnifying-glass', 'Your application is being reviewed',
                               'No action needed right now. You will be notified once a decision is made. Document upload opens after approval.'],
            'approved'     => ['success', 'fa-circle-check', 'Approved. You can now submit your documents',
                               'Upload each required document below. Every file is saved against this application.'],
            'rejected'     => ['danger',  'fa-circle-xmark', 'This application was not approved',
                               'Document submission is not available for this application. Check your notifications for details from the Internationalization Office.'],
            'traveling', 'completed' => ['success', 'fa-circle-check', 'Documents stage finished',
                               'Your uploaded files remain available to view.'],
            default        => ['info', 'fa-circle-info', 'Application status', 'Check back soon.'],
        };
    }
}
