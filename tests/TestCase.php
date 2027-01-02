<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Events\DatabaseRefreshed;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // A manual migrate:fresh followed by seeding invalidates RefreshDatabase's shared empty baseline.
        $this->app['events']->listen(DatabaseRefreshed::class, static function (): void {
            RefreshDatabaseState::$migrated = false;
        });
    }

    public function actingAs(Authenticatable $user, $guard = null)
    {
        // A different operator in a workflow uses a separate browser session.
        $current = $this->app['auth']->guard($guard)->user();
        if ($current && $current->getAuthIdentifier() !== $user->getAuthIdentifier()) {
            $this->flushSession();
        }

        return parent::actingAs($user, $guard);
    }
}
