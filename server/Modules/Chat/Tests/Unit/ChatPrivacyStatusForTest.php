<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Unit;

use Modules\Chat\Support\ChatPrivacy;
use PHPUnit\Framework\TestCase;

final class ChatPrivacyStatusForTest extends TestCase
{
    private function message(string $status, int $readHidden, int $author): object
    {
        return (object) ['status' => $status, 'read_hidden' => $readHidden, 'user_id' => $author];
    }

    public function test_the_author_sees_received_when_the_reader_hid_his_reading(): void
    {
        $this->assertSame('received', ChatPrivacy::statusFor($this->message('seen', 1, 7), 7));
    }

    public function test_somebody_else_than_the_author_still_sees_seen(): void
    {
        $this->assertSame('seen', ChatPrivacy::statusFor($this->message('seen', 1, 7), 8));
    }

    public function test_no_viewer_sees_the_stored_status(): void
    {
        $this->assertSame('seen', ChatPrivacy::statusFor($this->message('seen', 1, 7), null));
    }

    public function test_a_reading_that_was_not_hidden_stays_seen_for_the_author(): void
    {
        $this->assertSame('seen', ChatPrivacy::statusFor($this->message('seen', 0, 7), 7));
    }

    public function test_a_status_other_than_seen_is_not_changed(): void
    {
        $this->assertSame('sent', ChatPrivacy::statusFor($this->message('sent', 1, 7), 7));
    }
}
