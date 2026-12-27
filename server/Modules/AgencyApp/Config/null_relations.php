<?php

// the relations this feature adds to models that do not know it (Model::resolveRelationUsing from its provider), as the base sees them while
// the feature is off: "nothing related". model => name => one|many. Read by App\Support\NullRelations\NullRelations.
return [
    'App\\Models\\Admin' => [
        'agencies' => 'many',
        'agency' => 'one',
    ],
    'Modules\\AgencyApp\\Entities\\AgencyWallet' => [
        'agency' => 'one',
    ],
    'Modules\\AgencyApp\\Entities\\AgencyWalletLog' => [
        'agency' => 'one',
        'relatedAgency' => 'one',
        'target' => 'one',
    ],
    'App\\Models\\User' => [
        'exchangeLogs' => 'many',
        'monthlyDiamondReceive' => 'many',
        'additionalInfo' => 'many',
        'agencies' => 'many',
        'agency' => 'one',
        'agencyAdmins' => 'one',
        'agencyJobs' => 'many',
        'agencyJoinRequest' => 'many',
        'agencyUserJob' => 'one',
        'giftLogs' => 'many',
        'hostAgency' => 'one',
        'lastSallary' => 'one',
        'latestJoin' => 'one',
        'latestTarget' => 'one',
        'latestUserSalary' => 'one',
        'liveTime' => 'many',
        'managedAgencies' => 'many',
        'moments' => 'many',
        'monthlyDiamondReceive' => 'many',
        'ownAgency' => 'one',
        'profile' => 'one',
        'reals' => 'many',
        'receiverLevel' => 'one',
        'sallariesByMonth' => 'many',
        'senderLevel' => 'one',
        'shippingAgency' => 'one',
        'targets' => 'many',
        'timeLog' => 'many',
        'totalUserSalary' => 'many',
        'userAgencyJoined' => 'many',
        'userSalary' => 'one',
        'userSallary' => 'one',
    ],
    'Modules\\AgencyApp\\Entities\\Agency' => [
        'AgencypaymentGateways' => 'many',
        'bd' => 'one',
        'giftLogs' => 'many',
        'paymentGateways' => 'many',
    ],
];
