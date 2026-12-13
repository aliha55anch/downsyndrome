<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function actingAs(\Illuminate\Contracts\Auth\Authenticatable $user, $guard = null)
    {
        $guardName = $guard ?? config('auth.defaults.guard');
        $previous = $this->app['auth']->guard($guardName)->user();
        // Tests switch actors without performing logout/login. Clear only the
        // previous actor's session hash, as a real logout would do.
        if ($previous && $previous->getAuthIdentifier() !== $user->getAuthIdentifier()) {
            $this->app['session']->forget('password_hash_'.$guardName);
        }
        return parent::actingAs($user, $guard);
    }
}
