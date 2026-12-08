<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature and Browser tests boot Laravel and run against the MySQL test
| database (coastal_ride_testing), never SQLite: row locks, JSON columns and
| date maths must behave like production (spec I9).
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

pest()->extend(TestCase::class)->in('Unit');
