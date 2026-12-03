<?php

namespace Modules\Wallet\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Wallet\Entities\WalletField;
use Modules\Wallet\Entities\WalletTemplate;

class DigitalWalletTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $wallets = [
            [
                'title' => [
                    'ar' => 'Vodafone Cash',
                    'en' => 'Vodafone Cash',
                ],
                'type' => 'digital_wallet',
                'minimum' => 50.00,
                'transfer_fee' => 0.00,
            ],
            [
                'title' => [
                    'ar' => 'Etisalat Cash',
                    'en' => 'Etisalat Cash',
                ],
                'type' => 'digital_wallet',
                'minimum' => 50.00,
                'transfer_fee' => 0.00,
            ],
            [
                'title' => [
                    'ar' => 'Orange Cash',
                    'en' => 'Orange Cash',
                ],
                'type' => 'digital_wallet',
                'minimum' => 50.00,
                'transfer_fee' => 0.00,
            ],
            [
                'title' => [
                    'ar' => 'WE Pay',
                    'en' => 'WE Pay',
                ],
                'type' => 'digital_wallet',
                'minimum' => 50.00,
                'transfer_fee' => 0.00,
            ],
        ];

        foreach ($wallets as $walletData) {
            $template = WalletTemplate::updateOrCreate(
                ['title->en' => $walletData['title']['en']],
                $walletData
            );

            $fields = [
                [
                    'title' => [
                        'ar' => 'رقم الهاتف',
                        'en' => 'Phone number',
                    ],
                    'placeholder' => [
                        'ar' => '01XXXXXXXXXX',
                        'en' => '01XXXXXXXXXX',
                    ],
                    'type' => 'text',
                    'is_required' => 1,
                    'order' => 1,
                ],
            ];

            foreach ($fields as $field) {
                WalletField::updateOrCreate(
                    [
                        'wallet_template_id' => $template->id,
                        'title->en' => $field['title']['en'],
                    ],
                    array_merge($field, ['wallet_template_id' => $template->id])
                );
            }
        }
    }
}
