<?php

/**
 * What a process that has booted the wallet alone holds before anything else ran (see Modules\Wallet\Tests\Feature\BootRegistersTheWalletsOwnPotsTest): the
 * dollar pots of the registry, whether the wallet's name of the refusal of a spend catches a throw by the base's name (nothing named the wallet's name before the
 * catch, so only the provider could have loaded it), and the sentence of an empty message.
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$caught = false;
try {
    throw new App\Exceptions\NotInfMoneyException('x');
} catch (Modules\Wallet\Exceptions\NotInfMoneyException) {
    $caught = true;
}

echo json_encode([
    'kinds' => App\Support\Money\DollarPots::kinds(),
    'caught_by_the_wallet_name' => $caught,
    'empty_message' => (new App\Exceptions\NotInfMoneyException())->getMessage(),
]) . "\n";
