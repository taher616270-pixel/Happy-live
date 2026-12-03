<?php

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The logo of a gateway is the gateway's own mark, shipped by its add-on: present, a real 512x512 PNG with alpha, not the old
 * opaque picture (and Google Play is not the Google Pay mark). A server that already has the rows gets the new default only
 * where the picture is still the default one.
 */
class GatewayLogosTest extends TestCase
{
    use DatabaseTransactions;

    /** payment_coins.type => [add-on folder, file, sha256 of the shipped logo] */
    private const SHIPPED = [
        'strip' => ['PaymentStripe', 'stripe.png', 'b88a9d45f8b5f343f267115ec38cb16acfcbba7dfa4e36c723f4b7922419247f'],
        'paypal' => ['PaymentPayPal', 'paypal.png', 'c1b6848d5577a0a15ce8b9cdff52bb3f494288fb1d495dde0b49d48544d3d9b1'],
        'codapay' => ['PaymentCodapay', 'codapay.png', 'a69b17d532a5ae236976e1d6bca27826cec1949c715af4baf3028e8d68af932d'],
        'opay' => ['PaymentOpay', 'opay.png', '2f6022164d180e18ee9993851ecfc8d112a96e28fb42ef3b9a8b4a7b37452b65'],
        'cash_free' => ['PaymentCashFree', 'cashfree.png', '398d5ee5b05bf3153f3659ebf40a9bb5746110854670c6bbb79f820618e43620'],
        'google_pay' => ['PaymentGooglePlay', 'googlepay.png', '6ee680562e2f2b7b294e3cbbf05a362f1094e5ab13d4ec43604ddcf4decd9377'],
        'nowpayments' => ['PaymentNowPayments', 'nowpayments.png', 'a5d9f0ed9ebb29d93ede7a336c5b21b69110dac5475221c93d55616c4d1881d3'],
    ];

    private function migration(): object
    {
        return require base_path('Modules/PaymentGateways/Database/Migrations/2026_11_08_100000_payment_gateways_logos_come_from_the_gateways.php');
    }

    private function shipped(string $type): string
    {
        [$module, $file] = self::SHIPPED[$type];

        return base_path("Modules/{$module}/Resources/public/images/payments/{$file}");
    }

    private function old(string $file): string
    {
        return (string) file_get_contents(base_path('Modules/PaymentGateways/Tests/Fixtures/old-logos/' . $file));
    }

    public function test_every_gateway_addon_ships_its_own_logo_as_a_transparent_512_png(): void
    {
        foreach (self::SHIPPED as $type => [, $file, $sha]) {
            $path = $this->shipped($type);
            $this->assertFileExists($path, "{$type} ships no logo");
            $this->assertSame($sha, hash_file('sha256', $path), "{$type}: not the approved logo");
            [$w, $h, $imgType] = getimagesize($path);
            $this->assertSame([512, 512, IMAGETYPE_PNG], [$w, $h, $imgType], $type);
            $this->assertSame(6, ord(file_get_contents($path, false, null, 25, 1)), "{$type}: the PNG has no alpha channel");
        }
    }

    public function test_the_seeder_default_of_each_row_points_at_the_file_the_addon_ships(): void
    {
        $seeder = file_get_contents(base_path('Modules/PaymentGateways/Database/Seeders/PaymentGatewaysSeeder.php'));
        foreach (self::SHIPPED as $type => [, $file]) {
            if ($type === 'nowpayments') {
                continue; // its add-on creates its own row
            }
            $this->assertStringContainsString("'photo' => 'images/payments/{$file}'", $seeder, $type);
        }
        $nowRow = file_get_contents(base_path('Modules/PaymentNowPayments/Database/Migrations/2026_11_09_110000_payment_nowpayments_give_its_row_the_logo.php'));
        $this->assertStringContainsString('images/payments/nowpayments.png', $nowRow);
    }

    public function test_a_server_that_still_has_the_old_default_gets_the_new_one(): void
    {
        Storage::fake('public');
        foreach (self::SHIPPED as $type => [, $file]) {
            DB::table('payment_coins')->where('type', $type)->delete();
            if ($type === 'nowpayments') {
                $photo = null;
            } else {
                $photo = 'images/payments/' . $file;
                Storage::disk('public')->put($photo, $this->old($file));
            }
            DB::table('payment_coins')->insert(['type' => $type, 'package_type' => 'user', 'title' => $type, 'photo' => $photo, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->migration()->up();

        foreach (self::SHIPPED as $type => [, $file, $sha]) {
            $this->assertSame('images/payments/' . $file, DB::table('payment_coins')->where('type', $type)->value('photo'), $type);
            $this->assertSame($sha, hash('sha256', Storage::disk('public')->get('images/payments/' . $file)), "{$type}: the stored picture is not the new default");
        }

        $this->migration()->up(); // twice is harmless
        $this->assertSame(self::SHIPPED['strip'][2], hash('sha256', Storage::disk('public')->get('images/payments/stripe.png')));
    }

    public function test_a_picture_the_admin_set_is_never_touched(): void
    {
        Storage::fake('public');
        $custom = 'images/admin-upload-stripe.png';
        Storage::disk('public')->put($custom, 'ADMIN-PICTURE');
        Storage::disk('public')->put('images/payments/stripe.png', $this->old('stripe.png'));
        DB::table('payment_coins')->where('type', 'strip')->delete();
        DB::table('payment_coins')->insert(['type' => 'strip', 'package_type' => 'user', 'title' => 'strip', 'photo' => $custom, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        // the admin replaced the file under the default path itself
        Storage::disk('public')->put('images/payments/paypal.png', 'ADMIN-PAYPAL-IN-PLACE');
        DB::table('payment_coins')->where('type', 'paypal')->delete();
        DB::table('payment_coins')->insert(['type' => 'paypal', 'package_type' => 'user', 'title' => 'paypal', 'photo' => 'images/payments/paypal.png', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertSame($custom, DB::table('payment_coins')->where('type', 'strip')->value('photo'));
        $this->assertSame('ADMIN-PICTURE', Storage::disk('public')->get($custom));
        $this->assertSame($this->old('stripe.png'), Storage::disk('public')->get('images/payments/stripe.png'), 'a row pointing at an upload leaves the default file alone');
        $this->assertSame('ADMIN-PAYPAL-IN-PLACE', Storage::disk('public')->get('images/payments/paypal.png'));
    }

    public function test_a_file_the_admin_put_at_the_default_path_of_a_gateway_without_a_picture_is_not_overwritten_nor_claimed(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('images/payments/nowpayments.png', 'ADMIN-FILE-AT-THE-DEFAULT-PATH');
        DB::table('payment_coins')->where('type', 'nowpayments')->delete();
        DB::table('payment_coins')->insert(['type' => 'nowpayments', 'package_type' => 'user', 'title' => 'nowpayments', 'photo' => null, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertSame('ADMIN-FILE-AT-THE-DEFAULT-PATH', Storage::disk('public')->get('images/payments/nowpayments.png'), 'the admin file is still there');
        $this->assertNull(DB::table('payment_coins')->where('type', 'nowpayments')->value('photo'), 'the row is not pointed at a file that is not the logo');
    }

    private function nowPaymentsRowMigration(): object
    {
        return require base_path('Modules/PaymentNowPayments/Database/Migrations/2026_10_31_090000_payment_nowpayments_add_gateway_row.php');
    }

    private function nowPaymentsLogoMigration(): object
    {
        return require base_path('Modules/PaymentNowPayments/Database/Migrations/2026_11_09_110000_payment_nowpayments_give_its_row_the_logo.php');
    }

    public function test_the_published_nowpayments_row_migration_makes_a_row_with_no_picture_and_writes_no_file(): void
    {
        Storage::fake('public');
        DB::table('payment_coins')->where('type', 'nowpayments')->delete();

        $this->nowPaymentsRowMigration()->up();

        $this->assertNull(DB::table('payment_coins')->where('type', 'nowpayments')->value('photo'), 'the published migration is as it was');
        $this->assertFalse(Storage::disk('public')->exists('images/payments/nowpayments.png'));
    }

    public function test_the_logo_migration_gives_the_row_the_logo_on_a_free_path(): void
    {
        Storage::fake('public');
        DB::table('payment_coins')->where('type', 'nowpayments')->delete();
        $this->nowPaymentsRowMigration()->up();

        $this->nowPaymentsLogoMigration()->up();
        $this->nowPaymentsLogoMigration()->up(); // twice is harmless

        $this->assertSame('images/payments/nowpayments.png', DB::table('payment_coins')->where('type', 'nowpayments')->value('photo'));
        $this->assertSame(self::SHIPPED['nowpayments'][2], hash('sha256', Storage::disk('public')->get('images/payments/nowpayments.png')));
    }

    public function test_the_logo_migration_leaves_an_admin_file_at_the_default_path_alone_and_does_not_claim_it(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('images/payments/nowpayments.png', 'ADMIN-FILE-AT-THE-DEFAULT-PATH');
        DB::table('payment_coins')->where('type', 'nowpayments')->delete();
        $this->nowPaymentsRowMigration()->up();

        $this->nowPaymentsLogoMigration()->up();

        $this->assertSame('ADMIN-FILE-AT-THE-DEFAULT-PATH', Storage::disk('public')->get('images/payments/nowpayments.png'));
        $this->assertNull(DB::table('payment_coins')->where('type', 'nowpayments')->value('photo'));
    }

    public function test_the_logo_migration_never_touches_a_row_that_has_a_picture_of_its_own(): void
    {
        Storage::fake('public');
        DB::table('payment_coins')->where('type', 'nowpayments')->delete();
        DB::table('payment_coins')->insert(['type' => 'nowpayments', 'package_type' => 'user', 'title' => 'nowpayments', 'photo' => 'images/admin-own.png', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->nowPaymentsLogoMigration()->up();

        $this->assertSame('images/admin-own.png', DB::table('payment_coins')->where('type', 'nowpayments')->value('photo'));
        $this->assertFalse(Storage::disk('public')->exists('images/payments/nowpayments.png'));
    }

}
