<?php

return [
    // How long after the deadline an in-flight autosave is still accepted.
    'grace_seconds' => (int) env('EXAMS_GRACE_SECONDS', 10),
];
