<?php

it('runs the app on Central Time (Fort Walton Beach)', function () {
    expect(config('app.timezone'))->toBe('America/Chicago')
        ->and(now()->tzName)->toBe('America/Chicago');
});
