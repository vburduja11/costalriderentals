<?php

return [

    /*
    | Staff multi-factor login (spec I8). Always required in production.
    | Set ADMIN_MFA_REQUIRED=false in a local .env to skip it while developing.
    */
    'admin_mfa_required' => (bool) env('ADMIN_MFA_REQUIRED', true),

];
