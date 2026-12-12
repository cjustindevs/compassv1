<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Login redesign (QA Dec 12): the same sign-in form in the new "Welcome back" card. */
class LoginPageDesignTest extends TestCase
{
    public function test_login_keeps_every_field_and_link_in_the_new_card(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringContainsString('class="compass-compact auth-page auth-login"', $html);
        $this->assertStringContainsString('class="auth-login-art" aria-hidden="true"', $html);
        $this->assertStringContainsString('Welcome back', $html);
        $this->assertStringContainsString('name="email"', $html);
        $this->assertStringContainsString('name="password"', $html);
        $this->assertStringContainsString('name="remember"', $html);
        $this->assertStringContainsString(route('password.request'), $html);
        $this->assertStringContainsString(route('register'), $html);
        $this->assertStringContainsString('class="auth-login-submit"', $html);
        $this->assertStringContainsString('<small>Pseudonymous accounts. Supervised peer support.</small>', $html);
        $this->assertStringNotContainsString('Sign in to your account', $html);
    }

    public function test_other_sign_in_pages_keep_their_layout(): void
    {
        $html = $this->get(route('password.request'))->assertOk()->getContent();
        $this->assertStringNotContainsString('auth-login', $html);
    }
}
