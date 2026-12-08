<?php

return [
    /*
    | Test-only: pause (ms) between checking availability and writing a hold, so
    | the two-process race test can prove the row lock works. Ignored outside
    | the testing environment.
    */
    'test_pause_ms' => (int) env('CRR_TEST_PAUSE_MS', 0),
];
