<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use Illuminate\Http\Request;
use Modules\AdvancedLogin\Services\GoogleLoginMethod;
use Tests\TestCase;

/**
 * The Google login rules name the fields the sign-in reads. `lat` and `long` were validated and then read by nobody, and the app does
 * not send them (GoogleSignInDataSource sends the token, the Google id, name, e-mail and image).
 */
final class GoogleLoginRulesTest extends TestCase
{
    public function test_the_rules_name_only_the_fields_the_sign_in_reads(): void
    {
        $rules = app(GoogleLoginMethod::class)->loginRules(Request::create('/api/auth/login', 'POST'));

        $this->assertArrayNotHasKey('lat', $rules, 'a field nobody reads is validated');
        $this->assertArrayNotHasKey('long', $rules, 'a field nobody reads is validated');
        foreach (['google_id', 'id_token', 'name', 'email', 'google_image'] as $field) {
            $this->assertArrayHasKey($field, $rules, "the sign-in reads '{$field}'");
        }
    }
}
