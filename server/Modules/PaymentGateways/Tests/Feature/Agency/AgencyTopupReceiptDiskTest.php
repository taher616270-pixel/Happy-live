<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Agency;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateways\Entities\AgencyTopupRequest;
use Modules\PaymentGateways\Services\AgencyTopupService;
use Modules\PaymentGateways\Tests\Support\ChargeAgencyFixtures;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The receipt is read from the disk the signed upload wrote it to (Common::webDisk: the default disk when it serves a URL, else public), and the admin opens it
 * from that disk's URL. A service that named the public disk itself refused every receipt of a server whose files live elsewhere.
 */
final class AgencyTopupReceiptDiskTest extends RegressionTestCase
{
    use ChargeAgencyFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        // a server whose default disk is not `public` and serves its own URL
        config([
            'filesystems.default' => 'receipts_qa',
            'filesystems.disks.receipts_qa' => ['driver' => 'local', 'root' => storage_path('framework/testing/disks/receipts_qa'), 'url' => 'https://files.qa.test/media'],
        ]);
        Storage::fake('receipts_qa', ['url' => 'https://files.qa.test/media']);
        Storage::fake('public');
    }

    private function ask(\App\Models\User $owner, int $coinId, string $receipt): \Illuminate\Testing\TestResponse
    {
        return $this->actingToken($owner)->postJson('/api/agencies/topup/requests', ['coin_id' => $coinId, 'receipt' => $receipt]);
    }

    public function test_the_receipt_written_to_the_web_disk_is_read_from_it(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        Storage::disk('receipts_qa')->put('agency-topup/on-the-web-disk.png', $this->receiptBytes());

        $this->ask($owner, $coin->id, 'agency-topup/on-the-web-disk.png')->assertStatus(201);

        $this->assertSame(1, AgencyTopupRequest::count());
    }

    public function test_a_file_that_is_only_on_the_public_disk_is_not_a_receipt_when_the_web_disk_is_another(): void
    {
        [$owner] = $this->agencyOwner();
        [, $coin] = $this->transferMethod();
        Storage::disk('public')->put('agency-topup/only-on-public.png', $this->receiptBytes());

        $this->ask($owner, $coin->id, 'agency-topup/only-on-public.png')->assertStatus(422);

        $this->assertSame(0, AgencyTopupRequest::count());
    }

    public function test_the_admin_opens_the_receipt_from_the_url_of_the_disk_it_is_on(): void
    {
        $this->assertSame('https://files.qa.test/media/agency-topup/r.png', AgencyTopupService::receiptUrl('agency-topup/r.png'));
    }
}
