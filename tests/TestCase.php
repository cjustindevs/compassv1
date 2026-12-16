<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Another role's page: a signed-in visitor opening it is taken to their own dashboard with a notice;
        // forms, background requests and signed-out visitors still get the 403 (EnsureUserRole).
        if (! TestResponse::hasMacro('assertRoleBlocked')) {
            TestResponse::macro('assertRoleBlocked', function () {
                /** @var TestResponse $this */
                if ($this->getStatusCode() === 302) {
                    return $this->assertSessionHas('info', fn ($message) => is_string($message) && str_starts_with($message, 'That page is for '));
                }

                return $this->assertForbidden();
            });
        }
    }
}
