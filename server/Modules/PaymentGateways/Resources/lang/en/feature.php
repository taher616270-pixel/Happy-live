<?php

return [
    'name' => 'Payment gateways',
    'description' => 'Users buy coins through payment gateways. The owner sets up the coin packs of each gateway; a confirmed payment adds the coins to the wallet exactly once. Each gateway (Stripe, Google Pay, OPay, Cashfree and more) is a separate add-on.',
    'permissions' => [
        'add_coins_charge_agency' => 'Charge a charge agency directly from the panel',
        'deliver_held_orders' => 'Deliver paid orders held because the balance was full',
        'browse_refunds' => 'See the log of refunds taken by the bank',
        'agency_topup_approve' => 'Approve or reject the top-up requests of charging agencies',
        'agency_withdraw_approve' => 'Approve or reject the withdraw requests of charging agencies',
    ],
];
