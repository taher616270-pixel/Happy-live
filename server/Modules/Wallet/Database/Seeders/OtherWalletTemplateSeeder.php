<?php

namespace Modules\Wallet\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Database\Eloquent\Model;
use Modules\Wallet\Entities\WalletField;
use Modules\Wallet\Entities\WalletTemplate;

class OtherWalletTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $wallets = [
            [
                'title' => [
                    'ar' => 'Instapay',
                    'en' => 'Instapay',
                ],
                'type' => 'digital_wallet',
                'minimum' => 50.00,
                'transfer_fee' => 0.00,
                'fields' => [
                    [
                        'title' => [
                            'ar' => 'Instapay ID',
                            'en' => 'Instapay ID',
                        ],
                        'placeholder' => [
                            'ar' => 'username@instapay',
                            'en' => 'username@instapay',
                        ],
                        'type' => 'text',
                        'is_required' => 1,
                        'order' => 1,
                    ],
                ],
            ],

            [
                'title' => [
                    'ar' => 'Binance',
                    'en' => 'Binance',
                ],
                'type' => 'digital_wallet',
                'minimum' => 50.00,
                'transfer_fee' => 0.00,
                'fields' => [
                    [
                        'title' => [
                            'ar' => 'عنوان المحفظة',
                            'en' => 'Wallet Address',
                        ],
                        'placeholder' => [
                            'ar' => 'أدخل عنوان المحفظة',
                            'en' => 'Enter wallet address',
                        ],
                        'type' => 'text',
                        'is_required' => 1,
                        'order' => 1,
                    ],
                    [
                        'title' => [
                            'ar' => 'الشبكة',
                            'en' => 'Network',
                        ],
                        'placeholder' => [
                            'ar' => 'مثال: BEP20 / ERC20',
                            'en' => 'Example: BEP20 / ERC20',
                        ],
                        'type' => 'text',
                        'is_required' => 1,
                        'order' => 2,
                    ],
                ],
            ],
        ];

        foreach ($wallets as $walletData) {
            $fields = $walletData['fields'];
            unset($walletData['fields']);

            $template = WalletTemplate::updateOrCreate(
                ['title->en' => $walletData['title']['en']],
                $walletData
            );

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
