<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Simulate a completed login. Use be() to test a session awaiting confirmation. */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $now = now()->timestamp;

        return parent::actingAs($user, $guard)->withSession([
            'identity.confirmation' => [
                'user' => $user->getAuthIdentifier(),
                'at' => $now,
                'activity' => $now,
            ],
        ]);
    }
}
