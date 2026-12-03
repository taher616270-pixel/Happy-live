<?php

// the relations this feature adds to models that do not know it (Model::resolveRelationUsing from its provider), as the base sees them while
// the feature is off: "nothing related". model => name => one|many. Read by App\Support\NullRelations\NullRelations.
return [
    'Modules\\Profile\\PersonalData\\Entities\\Country' => [
        'chargeCountry' => 'many',
    ],
    'Modules\\PaymentGateways\\Entities\\ShippingAgency' => [
        'AgencypaymentGateways' => 'many',
        'coinLogs' => 'many',
        'paymentGateways' => 'many',
    ],
    'App\\Models\\User' => [
        'hasShippingAgencyV2' => 'one',
        'paymentGateways' => 'many',
        'shippingAgency' => 'one',
    ],
];
