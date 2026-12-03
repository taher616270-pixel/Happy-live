<?php

namespace Modules\Wallet\Database\Seeders;

use Modules\Wallet\Database\Seeders\OtherWalletTemplateSeeder;

use Modules\Wallet\Database\Seeders\DigitalWalletTemplateSeeder;

use Modules\Wallet\Database\Seeders\BankAccountTemplateSeeder;

use Illuminate\Database\Seeder;

class WalletDatabaseSeeder extends Seeder
{
    public function run()
    {
        $this->call([
            DigitalWalletTemplateSeeder::class,
            OtherWalletTemplateSeeder::class,
            BankAccountTemplateSeeder::class
        ]);
    }
}
