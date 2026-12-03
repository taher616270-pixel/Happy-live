<?php

namespace Modules\PaymentGateways\Database\Seeders;

use Modules\PaymentGateways\Entities\PaymentCoin;
use App\Models\Setting;
use Illuminate\Database\Seeder;
use Storage;

class PaymentGatewaysSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    /**
     * A row that exists is never touched (its open or closed state, its picture and its title are the admin's); a row that does not exist
     * is made CLOSED, because a gateway opens only with its keys and an open coin package. Running this again after an update changes nothing.
     */
    public function run(): void
    {
        $validTypes = [
            'strip', 'opay', 'cash_free', 'paypal', 'google_pay', 'codapay', 'nowpayments',
        ];

        // a gateway outside the add-ons' list (its add-on is gone) is CLOSED, never deleted: packs and coin_logs of a running server point at its row
        PaymentCoin::whereNotIn('type', $validTypes)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '<>', 0))->update(['status' => 0]);

        $images = [
            'payments/stripe.png',
            'payments/opay.png',
            'payments/cashfree.png',
            'payments/paypal.png',
            'payments/googlepay.png',
            'payments/codapay.png',
        ];

        foreach ($images as $img) {
            // each gateway add-on carries its own logo (Resources/public/images/payments/<name>.png); a gateway that is not installed has none
            $localPath = glob(base_path('Modules/*/Resources/public/images/' . $img))[0] ?? '';
            $objectPath = 'images/' . $img;

            if ($localPath !== '' && file_exists($localPath)) {
                Storage::disk('public')->put($objectPath, file_get_contents($localPath), 'public');
            }
        }

        $duplicates = Setting::select('key')//, 'item_id', 'type')
            ->groupBy('key')//, 'item_id', 'type')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        info($duplicates);
        foreach ($duplicates as $key) {
            $settings = Setting::where('key', $key['key'])
//                ->where('item_id', $dup->item_id)
//                ->where('type', $dup->type)
                ->orderBy('id')
                ->get();

             $settings->each(function ($setting) {
                $setting->delete();
             });
        }


        //stripe
        $strip_id = PaymentCoin::firstOrCreate([
            'type' => 'strip',
            'package_type' => 'user',
        ], [
            'title' => 'strip',
            'photo' => 'images/payments/stripe.png',
            'status' => 0,
            'description' => 'strip  payment method'

        ]);

        $strip_fields = [
            'new_2' => [
                "name" => "stripe_secret_key",
                "type" => "input",
                "value" => config('services.stripe.secret_key') ?? ''

            ],
            'new_3' => [
                "name" => "stripe_success_url",
                "type" => "input",
                "value" => url('/api/payment/success')
            ],
            'new_4' => [
                "name" => "stripe_cancel_url",
                "type" => "input",
                "value" => url('/api/payment/cancel')
            ],
            'new_5' => [
                "name" => "stripe_currency",
                "type" => "input",
                "value" => 'usd'
            ],
            'new_6' => [
                "name" => "stripe_webhook_secret",
                "type" => "input",
                "value" => config('services.stripe.webhook_secret') ?? ''
            ],
            'new_7' => [
                "name" => "stripe_webhook_url",
                "type" => "input",
                "value" => url('/api/stripe-callback')
            ],
        ];


        foreach ($strip_fields as $key => $value) {
            Setting::firstOrCreate([
                'key' => $value['name'],
            ], [
                'item_id' => $strip_id->id,
                'type' => 'payment',
                'value' => $value['value'],'input_type' => $value['type']
            ]);
        }

        //opay
        $opay_id = PaymentCoin::firstOrCreate([
            'type' => 'opay',
            'package_type' => 'user',
        ], [
            'title' => 'opay',
            'photo' => 'images/payments/opay.png',
            'status' => 0,
            'description' => 'opay  payment method'

        ]);

        $opay_fields = [
            'new_2' => [
                "name" => "opay_currency",
                "type" => "input",
                "value" => "usd"

            ],
            'new_3' => [
                "name" => "opay_secret_key",
                "type" => "input",
                "value" => ''
            ],
            'new_4' => [
                "name" => "opay_public_key",
                "type" => "input",
                "value" => ''
            ],
            'new_5' => [
                "name" => "opay_merchant_id",
                "type" => "input",
                "value" => ''
            ],
            'new_6' => [
                "name" => "opay_country_code",
                "type" => "input",
                "value" => ''
            ],
            'new_7' => [
                "name" => "opay_base_url",
                "type" => "input",
                "value" => ''
            ],
            'new_8' => [
                "name" => "opay_webhook_url",
                "type" => "input",
                "value" => ''
            ],
        ];


        foreach ($opay_fields as $key => $value) {
            Setting::firstOrCreate([
                'key' => $value['name'],
            ], [
                'item_id' => $opay_id->id,
                'type' => 'payment',
                'value' => $value['value'],'input_type' => $value['type']
            ]);
        }

        //cashfree
        $cashfree_id = PaymentCoin::firstOrCreate([
            'type' => 'cash_free',
            'package_type' => 'user',
        ], [
            'title' => 'cashfree',
            'photo' => 'images/payments/cashfree.png',
            'status' => 0,
            'description' => 'cashfree  payment method'

        ]);

        $cashfree_fields = [
            'new_1' => [
                "name" => "cashfree_mode",
                "type" => "select",
                "value" => "test"

            ],
            'new_2' => [
                "name" => "cashfree_currency",
                "type" => "input",
                "value" => "usd"

            ],
            'new_3' => [
                "name" => "cashfree_app_id",
                "type" => "input",
                "value" => ''
            ],
            'new_4' => [
                "name" => "cashfree_secret_key",
                "type" => "input",
                "value" => ''
            ],
            'new_5' => [
                "name" => "cashfree_base_url",
                "type" => "input",
                "value" => ''
            ],
            'new_6' => [
                "name" => "cashfree_webhook_url",
                "type" => "input",
                "value" => ''
            ],
        ];


        foreach ($cashfree_fields as $key => $value) {
            Setting::firstOrCreate([
                'key' => $value['name'],
            ], [
                'item_id' => $cashfree_id->id,
                'type' => 'payment',
                'value' => $value['value'],'input_type' => $value['type']
            ]);
        }

        //paypal
        $paypal_id = PaymentCoin::firstOrCreate([
            'type' => 'paypal',
            'package_type' => 'user',
        ], [
            'title' => 'paypal',
            'photo' => 'images/payments/paypal.png',
            'status' => 0,
            'description' => 'paypal  payment method'

        ]);

        $paypal_fields = [
            'new_1' => [
                "name" => "paypal_base_url",
                "type" => "input",
                "value" => "https://api-m.sandbox.paypal.com"

            ],
            'new_2' => [
                "name" => "paypal_client_id",
                "type" => "input",
                "value" => config('services.paypal.client_id') ?? ''

            ],
            'new_3' => [
                "name" => "paypal_client_secret",
                "type" => "input",
                "value" => config('services.paypal.client_secret') ?? ''
            ],
            'new_4' => [
                "name" => "paypal_webhook_url",
                "type" => "input",
                "value" => ''
            ],
            'new_5' => [
                "name" => "paypal_webhook_id",
                "type" => "input",
                "value" => ''
            ],
        ];


        foreach ($paypal_fields as $key => $value) {
            Setting::firstOrCreate([
                'key' => $value['name'],
            ], [
                'item_id' => $paypal_id->id,
                'type' => 'payment',
                'value' => $value['value'],'input_type' => $value['type']
            ]);
        }
        // NowPayments: the row of the payment_nowpayments add-on, closed until its keys are saved in the panel
        PaymentCoin::firstOrCreate([
            'type' => 'nowpayments',
            'package_type' => 'user',
        ], [
            'title' => 'nowpayments',
            'status' => 0,
            'description' => 'nowpayments payment method',
        ]);

        // Google Pay
        $google_pay_id = PaymentCoin::firstOrCreate([
            'type' => 'google_pay',
            'package_type' => 'user',
        ], [
            'title' => 'google_pay',
            'photo' => 'images/payments/googlepay.png',
            'status' => 0,
            'description' => 'google pay  payment method'

        ]);

        $google_pay_fields = [
            'new_1' => [
                "name" => "google_pay_package_name",
                "type" => "input",
                "value" => ''
            ],
            'new_2' => [
                "name" => "google_pay_service_account",
                "type" => "input",
                "value" => ''
            ],
        ];

        foreach ($google_pay_fields as $key => $value) {
            Setting::firstOrCreate([
                'key' => $value['name'],
            ], [
                'item_id' => $google_pay_id->id,
                'type' => 'payment',
                'value' => $value['value'],
                'input_type' => $value['type']
            ]);
        }

        //codapay
        $codapay_id = PaymentCoin::firstOrCreate([
            'type' => 'codapay',
            'package_type' => 'user',
        ], [
            'title' => 'codapay',
            'photo' => 'images/payments/codapay.png',
            'status' => 0,
            'description' => 'codapay pay  payment method'

        ]);

        $codapay_fields = [
            'new_1' => [
                "name" => "codapay_base_url",
                "type" => "input",
                "value" => "https://sandbox.codapayments.com/airtime"
            ],
            'new_2' => [
                "name" => "codapay_api_key",
                "type" => "input",
                "value" => ''
            ],
            'new_3' => [
                "name" => "codapay_project_id",
                "type" => "input",
                "value" => ''
            ],
            'new_4' => [
                "name" => "codapay_webhook_url",
                "type" => "input",
                "value" => ''
            ],
        ];

        foreach ($codapay_fields as $key => $value) {
            Setting::firstOrCreate([
                'key' => $value['name'],
            ], [
                'item_id' => $codapay_id->id,
                'type' => 'payment',
                'value' => $value['value'],
                'input_type' => $value['type']
            ]);
        }

    }
}
