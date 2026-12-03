<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The gateways' logos are the gateways' own marks now (each add-on ships its logo in Resources/public/images/payments).
 * A server that already has the rows keeps the old default picture in the public disk; this puts the new one there, and only
 * where the picture is still the default: the row points at the default path AND the file there is still the old default file.
 * A row an admin pointed at another upload, or a file an admin replaced under the default path, is never touched.
 */
return new class extends Migration
{
    /** payment_coins.type => [file name, sha256 of the old default file] */
    private const LOGOS = [
        'strip' => ['stripe.png', '301fa90e6c94bae181ce34c6a07ee1bca382e01932ef107904b9262844cda6ce'],
        'paypal' => ['paypal.png', '7bcc4fb2e72fec4aa8d7745df1f7836bcd6536ff8101abf76904a850d1e5fffb'],
        'codapay' => ['codapay.png', '6144c71d38770c66c5e55952423362473478db4ff0c3d87b53c18011d901cc9a'],
        'opay' => ['opay.png', '4172a24288bd993a71c6da4b6c158fb6d99cb19c81aeeee801831deeed2fedee'],
        'cash_free' => ['cashfree.png', 'b9ade0cd8bb31edb7169bdda8e6e21babed1152924713512d171281c2384bec7'],
        'google_pay' => ['googlepay.png', '09c585861cb6ddb4907a34453eb298ef87cff217e9bb47bb7570e5c371af5124'],
        'nowpayments' => ['nowpayments.png', null],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('payment_coins') || ! Schema::hasColumn('payment_coins', 'photo')) {
            return;
        }

        $disk = Storage::disk('public');

        foreach (self::LOGOS as $type => [$file, $oldHash]) {
            $source = glob(base_path('Modules/*/Resources/public/images/payments/' . $file))[0] ?? null;
            if ($source === null || ! is_file($source)) {
                continue; // the gateway's add-on is not installed here: it brings its logo when it is
            }

            $path = 'images/payments/' . $file;
            $stored = $disk->exists($path) ? hash('sha256', (string) $disk->get($path)) : null;
            $isDefaultFile = $stored === null || $stored === $oldHash;

            // a gateway that never had a picture (oldHash null) is given the logo only where the default path is free or already holds that very logo:
            // a file an admin put there is his, and the row is not pointed at it
            if ($oldHash === null && $stored !== null && $stored !== hash_file('sha256', $source)) {
                continue;
            }

            $rows = DB::table('payment_coins')->where('type', $type)->get(['id', 'photo']);
            $ownsDefault = $rows->contains(fn ($r) => $r->photo === $path || ($oldHash === null && ($r->photo === null || $r->photo === '')));
            if (! $ownsDefault) {
                continue;
            }

            if ($isDefaultFile) {
                $disk->put($path, (string) file_get_contents($source), 'public');
            }

            if ($oldHash === null) {
                DB::table('payment_coins')->where('type', $type)->where(fn ($q) => $q->whereNull('photo')->orWhere('photo', ''))->update(['photo' => $path]);
            }
        }
    }

    /** The old pictures are not kept: the logos stay the gateways' own marks. */
    public function down(): void
    {
    }
};
