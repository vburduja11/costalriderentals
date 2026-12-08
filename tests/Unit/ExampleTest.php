<?php

it('stores dates in UTC and displays them in Central Time', function () {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(config('app.display_timezone'))->toBe('America/Chicago');
});
