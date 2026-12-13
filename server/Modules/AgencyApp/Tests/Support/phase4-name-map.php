<?php

/*
 * Phase 4 (Level 2): money names in the database. The ONLY place these names live.
 * Read by: the phase-4 migrations, scripts/phase4-codemod.php and tests/Feature/Phase4/*.
 * Decisions: the phase 4 plan. Tier C (users.coin_balance, target_usd ...) is deliberately not here.
 */

return [
    // old table => new table
    'tables' => [
        'user_sallaries'             => 'user_target_earnings',
        'agency_sallaries'           => 'agency_target_earnings',
        'bd_salaries'                => 'bd_monthly_earnings',
        'bd_agency_host_sallaries'   => 'bd_agency_host_earnings',
        'room_salaries'              => 'room_target_earnings',
        'salary_trxs'                => 'earning_payout_transactions',
        'salary_month_closes'        => 'target_earning_month_closes',
        'salary_window_closes'       => 'target_earning_window_closes',
        'salary_unsettled_hosts'     => 'target_earning_unsettled_hosts',
        'salary_requests'            => 'earning_withdrawal_requests',
        'agent_salary_requests'      => 'agent_earning_withdrawal_requests',
        'pending_salary_requests'    => 'pending_earning_withdrawal_requests',
        'agency_transfer_salaries'   => 'agency_earning_transfers',
    ],

    // NEW table name => [old column => new column]
    'columns' => [
        'user_target_earnings'                => ['sallary' => 'earning_usd', 'agency_sallary' => 'agency_earning_usd', 'pending_dollar' => 'pending_earning_usd', 'dB' => 'bd_commission_usd', 'owner_pide' => 'owner_paid_usd'],
        'agency_target_earnings'              => ['sallary' => 'earning_usd'],
        'bd_monthly_earnings'                 => ['salary' => 'earning_usd'],
        // running total of the host's earnings under this BD (amount is the per-row delta and keeps its name)
        'bd_agency_host_earnings'             => ['salary' => 'cumulative_earning_usd'],
        'room_target_earnings'                => ['salary' => 'earning_usd'],
        'agency_earning_transfers'            => ['salary' => 'earning_usd'],
        'pending_earning_withdrawal_requests' => ['salary' => 'amount_usd'],
        'agent_earning_withdrawal_requests'   => ['salary_request_id' => 'withdrawal_request_id'],
        'unit_target_payouts'                 => ['user_sallary_id' => 'user_target_earning_id'],
        // salary_is_updated is a dirty bit raised by every received gift (GREATEST(..,1)) and cleared by the sweep
        'users'                               => ['salary_is_updated' => 'target_earning_needs_update', 'transfer_salary' => 'earnings_transfer_enabled'],
        'admin_users'                         => ['transfer_salary' => 'earnings_transfer_enabled'],
    ],

    // old short class name => new short class name (the file is renamed with it)
    'classes' => [
        'UserSallary'                    => 'UserTargetEarning',
        'AgencySallary'                  => 'AgencyTargetEarning',
        'BdSalary'                       => 'BdMonthlyEarning',
        'BdAgencyHostSallary'            => 'BdAgencyHostEarning',
        'RoomSalary'                     => 'RoomTargetEarning',
        'SalaryTrx'                      => 'EarningPayoutTransaction',
        'SalaryRequest'                  => 'EarningWithdrawalRequest',
        'AgentSalaryRequest'             => 'AgentEarningWithdrawalRequest',
        'PendingSalaryRequest'           => 'PendingEarningWithdrawalRequest',
        'AgencyTransferSalary'           => 'AgencyEarningTransfer',
        'SalaryCloseLedger'              => 'TargetEarningCloseLedger',
        'SalaryDistributionRatioMisconfigured' => 'TargetEarningDistributionRatioMisconfigured',
        'DiamondsConsumedDuringSalaryPass'     => 'DiamondsConsumedDuringEarningPass',
    ],

    // column tokens that mean ONE thing everywhere they appear as code (word-bounded). The codemod rewrites them
    // everywhere EXCEPT the manual dirs below. 'dB' is handled separately (quoted / ->dB only).
    'column_tokens' => [
        'agency_sallary'    => 'agency_earning_usd',
        'sallary'           => 'earning_usd',
        'pending_dollar'    => 'pending_earning_usd',
        'owner_pide'        => 'owner_paid_usd',
        'user_sallary_id'   => 'user_target_earning_id',
        'salary_is_updated' => 'target_earning_needs_update',
        'transfer_salary'   => 'earnings_transfer_enabled',
        'salary_request_id' => 'withdrawal_request_id',
    ],

    // Files where the same token is a JSON key the published APK reads (aliases, input fallbacks): column tokens are
    // NOT rewritten there; table/class renames still are. Batch C edits these by hand.
    'manual_column_paths' => [
        'app/Http/Resources/',
        'app/Http/Controllers/',
        'Modules/SalaryTransaction/Http/',
        'Modules/SalaryTransaction/Transformers/',
        'Modules/AgencyApp/',
        'Modules/UsersWallet/Helpers/WalletHelper.php',   // keeps `new ?? old` payload fallbacks
    ],

    // never rewritten (historical migrations are history; docs describe the old names on purpose)
    'exclude_paths' => [
        'vendor/', 'node_modules/', 'public/build/', 'storage/', 'docs/',
        'database/migrations/', 'Modules/*/Database/Migrations/',
        // local, gitignored table exports (database/seeders/data/_export/.gitignore): not code, they list the real table names
        'database/seeders/data/_export/',
        'database/phase4-name-map.php', 'scripts/phase4-codemod.php',
        'tests/Feature/Phase4/',
        // tests that run/assert a HISTORICAL migration on the legacy shape (tests/Concerns/RunsOnLegacyMoneyNames)
        'tests/Feature/MoneyStageMigrations/',
        'tests/Feature/Migrations/SalaryOpenRowAndWalletNameAreUniqueTest.php',
        'tests/Feature/Targets/RawDiamondReceivedBackfillMigrationTest.php',
        // API contract fixtures keep the old JSON keys on purpose (they are the aliases the APK reads)
        'tests/Fixtures/api-contract/',
    ],
    // ...except the phase-4 migrations themselves
    'include_paths' => [],

    // STORED VALUES the codemod must never rewrite: keys/values that live in the settings table, caches or queues of every
    // database. Each regex is masked before any replacement (the rest of the line is still rewritten) and restored after.
    // `transfer_salary` is BOTH a users/admin_users column (renamed) AND a stored settings key (never renamed).
    'protected_literals' => [
        '/settings\(\)->(?:get|set)\(\s*[\'"]transfer_salary[\'"]/',
        '/Common::(?:getConfig|setConfig)\(\s*[\'"]transfer_salary[\'"]/',
        '/[\'"]transfer_salary[\'"]\s*=>\s*[\'"][01][\'"]/',     // FeatureFlagsDefaultsSeeder: the default row of the settings key
    ],
    // settings keys that exist as rows in every database: a test fails if code stops using them or a new name appears
    'stored_settings_keys' => ['transfer_salary', 'transfer_salary_reliable_shipping_agency'],

    // THIRD class of trap: a token that is a mapped COLUMN on one model but an ACCESSOR on another.
    // `transfer_salary` is a boolean column on users/admin_users, but on Agency/ShippingAgency it is
    // SalaryTransferTrait::getTransferSalaryAttribute(): a dollar balance from agency_earning_transfers (the app's `salaryTransfer`).
    // token => path prefixes where it is NOT the column. The guard test checks the accessor still exists.
    'token_skip_paths' => [
        'transfer_salary' => ['Modules/AgencyApp/Transformers/Api/V1/AgencyResource.php', 'Modules/AgencyApp/', 'app/Http/Resources/Api/V1/Agency'],
    ],

    // a line carrying this marker is left alone (deliberate old-name fallback)
    'legacy_marker' => 'legacy-alias',

    // a stored procedure / routine that embeds old names: dropped by the migration, recreated lazily by code
    'dropped_routines' => ['_SP_calculate_users_salaries'],

    // Tier B (spelling). Applied by its own migration, only if tier A is green.
    'tier_b' => [
        'tables' => [
            'agency_manger_app_dash'    => 'agency_manager_app_dash',
            'agency_manger_deleteds'    => 'agency_manager_deleteds',
            'agency_manger_pulling_out' => 'agency_manager_pulling_out',
            'change_agency_mangers'     => 'change_agency_managers',
            'percentage_agency_manger'  => 'percentage_agency_manager',
        ],
        'columns' => [
            'agencies' => ['agency_manger_id' => 'agency_manager_id', 'agency_dash_manger_id' => 'agency_dash_manager_id'],
        ],
    ],

    // left alone on purpose (no model, no runtime code)
    'orphans' => ['request_take_salaries', 'owneragancybide'],
];
