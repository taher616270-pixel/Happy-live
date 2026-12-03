<?php

namespace Modules\Wallet\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Wallet\Entities\WalletField;
use Modules\Wallet\Entities\WalletTemplate;

class BankAccountTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $walletData = [
            'title' => [
                'ar' => 'بيانات بنكية',
                'en' => 'Bank Information',
            ],
            'type' => 'bank_account',
            'minimum' => 50.00,
            'transfer_fee' => 2.00,
        ];

        $template = WalletTemplate::updateOrCreate(
            ['title->en' => $walletData['title']['en']],
            $walletData
        );

        $fields = [
            [
                'title' => [
                    'ar' => 'اسم البنك',
                    'en' => 'Bank Name',
                ],
                'placeholder' => [
                    'ar' => 'مثال: البنك الأهلي المصري',
                    'en' => 'Example: National Bank of Egypt',
                ],
                'type' => 'text',
                'is_required' => 1,
                'order' => 1,
            ],
            [
                'title' => [
                    'ar' => 'رقم الحساب / IBAN',
                    'en' => 'Account Number / IBAN',
                ],
                'placeholder' => [
                    'ar' => 'أدخل رقم الحساب',
                    'en' => 'Enter account number',
                ],
                'type' => 'text',
                'is_required' => 1,
                'order' => 2,
            ],
            [
                'title' => [
                    'ar' => 'اسم صاحب الحساب',
                    'en' => 'Account Holder Name',
                ],
                'placeholder' => [
                    'ar' => 'الاسم كما هو في البنك',
                    'en' => 'Name as per bank record',
                ],
                'type' => 'text',
                'is_required' => 1,
                'order' => 3,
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
