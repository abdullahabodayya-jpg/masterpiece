<?php

return [
    // Real evidence handling requires a separate D-011 approval.
    'real_evidence' => env('FRAME_VERIFICATION_REAL_EVIDENCE', false),
];
