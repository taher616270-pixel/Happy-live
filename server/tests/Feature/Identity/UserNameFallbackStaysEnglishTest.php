<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Support\Identity\UserName;
use App\Support\Identity\UserNumber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** A person without a name is "user #<number>", English in every language (an owner decision); a real name is never replaced. */
final class UserNameFallbackStaysEnglishTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        app()->setLocale('en');
        parent::tearDown();
    }

    public function test_the_nameless_label_is_english_in_every_language(): void
    {
        $user = User::factory()->create(['name' => '']);
        $number = UserNumber::of($user);

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $this->assertSame('user #' . $number, UserName::of($user), $locale);
            $this->assertSame('user #7', UserName::orFallback(null, 7), $locale);
        }
    }

    public function test_a_real_name_is_never_replaced(): void
    {
        app()->setLocale('ar');

        $this->assertSame('Sama', UserName::orFallback('  Sama ', 7));
    }
}
