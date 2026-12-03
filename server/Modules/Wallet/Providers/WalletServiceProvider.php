<?php

namespace Modules\Wallet\Providers;

use App\Admin\Support\HandleActionRegistry;
use App\Admin\Support\PanelSlots;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Route;
use Modules\Wallet\Dashboard\FinanceCards;
use Illuminate\Support\ServiceProvider;
use App\Support\UserPayload;
use Modules\Wallet\Admin\ProfileLogsTab;
use Modules\Wallet\Entities\UserWallet;
use Modules\Wallet\Entities\WalletField;
use Modules\Wallet\Entities\WalletLog;
use Modules\Wallet\Entities\WalletTemplate;
use Modules\Wallet\Repositories\Eloquent\WalletRepository;
use Modules\Wallet\Repositories\WalletRepositoryInterface;
use Modules\Wallet\Support\UserSalarySurface;

/**
 * The wallet (owner decision 2026-10-23: not the base's): the coin ledger (user_coin_logs) and its company wallets, the coin record
 * of a user (GET api/coins-log), the dollar wallets and their log, the withdrawal requests and the exchange (the former UsersWallet
 * module). Every feature that moves coins requires it.
 */
class WalletServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // the reward types this feature owns: coins (the reward screens offer them, the grant pays them through the wallet)
        \App\Features\RewardTypes::register('coin', null);
        \App\Features\RewardTypes::register('coins', null);
        // the export package's settings (the file on disk overrides the package defaults key by key, as config/excel.php did)
        config(['excel' => array_replace_recursive(config('excel', []), require module_path('Wallet', 'Config/excel.php'))]);
        // the balance the app asks with enable-special on POST config/keys-values
        \App\Support\UserPayload::extend('config_values_special', 'wallet', fn (\App\Models\User $user): array => [
            'user_coins' => @(int) $user->coin_balance ?? 0,
            'user_coins_string' => @$user->coins_string ?? '0',
        ]);
        // the queues this feature's workers serve (/queue-control may restart them)
        \App\Admin\Support\PanelSlots::register('queue.name', 'log_user_coin', 'wallet', ['name' => 'log_user_coin']);
        \Modules\Wallet\Support\UserResourceParts::register();
        // the ledger of coin movements (the charges table): its model is asked for by key, and a user's rows in it are this relation
        \App\Support\FeatureModels::register('charge', \Modules\Wallet\Entities\Charge::class);
        \App\Models\User::resolveRelationUsing('charges', fn (\App\Models\User $user) => $user->hasMany(\Modules\Wallet\Entities\Charge::class));
        // the coin balance of the platform admin's user forms: read-only, drawn in the place the forms leave for the features
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\UserFormFields::PLACE, 'coin_balance', 'wallet', ['apply' => [\Modules\Wallet\Admin\Support\CoinBalanceFormField::class, 'apply'], 'screens' => ['users', 'shared-users'], 'order' => 14]);
        // the hidden oldCoinBalance of the user forms is not a column: it comes off the model before the UPDATE is built (forms opened earlier still post it)
        \App\Models\User::saving(function (\App\Models\User $user) {
            unset($user->oldCoinBalance);
        });
        // an admin adds coins only: a save of a user by a panel FORM never raises a diamond or dollar column (the second layer, after the screens' own 422)
        \Modules\Wallet\Support\AdminDiamondDollarGuard::register();
        \Modules\Wallet\Support\AdminDiamondDollarGuard::registerFormHook();
        // the balance column and the "has coins" filter of the user lists (UserGridColumns / UserGridScopes)
        \Modules\Wallet\Admin\Support\CoinBalanceUserList::register();
        // the feature's panel routes that are not registry screens (closures, aliases)
        $this->loadRoutesFrom(module_path('Wallet', 'Routes/admin.php'));

        self::registerFeatureRegistrations();
        \Modules\Wallet\Support\UserWalletSurface::register();
        // the finance section of the dashboards: a server without the wallet draws none and its URLs answer 404
        foreach ([
            [FinanceCards::ACTION, 'dashboard/finance/cards', 'handle', 60, 'browse-reports'],
            [FinanceCards::TABLES, 'dashboard/finance/tables', 'tables', 60, 'browse-reports'],
            [FinanceCards::CHART, 'dashboard/finance/chart', 'chart', 60, 'browse-reports'],
            [FinanceCards::WALLET_LOGS, 'dashboard/wallet-logs/ajax', 'walletLogs', 30, 'browse-core-wallet-transactions'],
        ] as [$action, $uri, $method, $ttl, $permission]) {
            PanelSlots::register('dashboard.card', $action, 'wallet', [
                'uri' => $uri,
                'handler' => [FinanceCards::class, $method],
                'ttl' => $ttl,
                'permission' => $permission,
            ]);
        }
        // the cards of the section's first row. The targets total and the value of the gifts are drawn only while the feature that
        // knows them is installed; a feature may add a card of its own with PanelSlots::register('finance.stat', ...) (see FEATURE.md)
        foreach ([
            ['total_balance', 'fa-wallet', 10, fn (): bool => FeatureCalls::has('earnings.target_totals')],
            ['pending_balance', 'fa-clock', 20, null],
            ['available_balance', 'fa-money-bill-wave', 30, null],
        ] as [$id, $icon, $order, $visible]) {
            PanelSlots::register('finance.stat', $id, 'wallet', array_filter([
                'label' => $id,
                'icon' => $icon,
                'order' => $order,
                'uri' => 'dashboard/finance/cards',
                'visible' => $visible,
            ], fn ($v) => $v !== null));
        }
        $this->loadViewsFrom(module_path('Wallet', 'Resources/views'), 'wallet');
        $this->loadTranslationsFrom(module_path('Wallet', 'Resources/lang'), 'wallet');
        // the panel draws a user's diamond with the picture the admin uploaded on the wallet's settings page
        \App\Admin\Support\DiamondIcon::register('user', \Modules\Wallet\Support\CoinImageMirror::DIAMOND_KEY);
        PanelSlots::register('dashboard.section', 'finance', 'wallet', [
            'view' => 'wallet::dashboard.finance_section',
            'order' => 20,
            // the finance section is the platform dashboard's: it asks for the money permission (its endpoints answer 403 without it) and the portals draw none
            'visible' => fn (): bool => request()->segment(1) === 'admin' && (\Encore\Admin\Facades\Admin::user()?->can('browse-reports') ?? false),
        ]);

        // the freeze switch, the coin price, the coin pictures and the conversion rates are the wallet's own page (admin/wallet-settings, in the wallet's menu section), not tabs of the general settings
        // the wallet's failed jobs are the only record of money (kept by the prune, a plain-increment replay is refused) and its two dispatch-claim tables are trimmed with the base's
        \Modules\Wallet\Support\WalletFailedJobRules::register();
        // what a deleted user holds (coins, user diamonds, dollar wallet) becomes the app's profit, recorded, at the delete (the base's port; feature.json declares account_settlers)
        $this->callAfterResolving(\App\Support\Account\AccountForfeiters::class, fn (\App\Support\Account\AccountForfeiters $forfeiters) => $forfeiters->register('wallet', 'user', fn (int $userId, string $actor = 'admin'): array => \Modules\Wallet\Services\Ledger\AccountForfeit::settle($userId, $actor)));
        // the ledger_accounts slot of feature.json and the removal check on a pool that still holds money
        \Modules\Wallet\Settlement\SettlementHooks::register();
        $this->commands([\Modules\Wallet\Console\LogAppProfitCoinsCommand::class]);
        \App\Console\Commands\PruneStaleData::retain('coin_log_dispatch_claims', 3);
        // the charge reports and the coin log of the portals' user profile
        // the coin picture (setting coin_image, a file field of the Wallet tab): the key is the wallet's, and a save mirrors the bytes to the paths the API reads
        \App\Support\SettingsGuard::register('wallet', new \App\Support\SecretSettingsRule([\Modules\Wallet\Support\CoinImageMirror::KEY, \Modules\Wallet\Support\CoinImageMirror::DIAMOND_KEY]));
        \App\Support\SettingsGuard::onSave('wallet', fn (array $data) => \Modules\Wallet\Support\CoinImageMirror::onSave($data));
        $this->loadMigrationsFrom(module_path('Wallet', 'Database/Migrations'));

        // TEMPORARY: the reasons of two features that have not registered their own yet (the reason is also the ledger type value here). They are
        // registered under THEIR slugs, so a switched-off feature's reason is refused. Each owner moves its line to its own provider
        // (PanelSlots::register('wallet.credit_reason', <reason>, <its slug>, ['type' => ...])), lists the type in its feature.json
        // (wallet_credit_types) and deletes its line here and in CoinCreditReasons::UNLISTED in the same commit.
        foreach (\Modules\Wallet\Support\CoinCreditReasons::UNLISTED as $reason => $owner) {
            \App\Admin\Support\PanelSlots::register(\Modules\Wallet\Support\CoinCreditReasons::PLACE, $reason, $owner, ['type' => $reason]);
        }
        \App\Support\FeatureCalls::register('wallet.credit_coins', 'wallet', fn (mixed $user, mixed $amount, mixed $reason, mixed $key = null, mixed $actorAdminId = null) => \Modules\Wallet\Services\Ledger\CreditCoinsCall::run($user, $amount, $reason, $key, $actorAdminId));
        // the shipped default coin is served from public/ by the application itself, so a prize that names it needs no copy on the media disk
        \App\Support\PublicAssetPaths::register('wallet', '~^images/coin\.png$~D');
        // the address of the coin picture for a page (the admin's image, else the shipped default): every page that draws a coin asks here
        \App\Support\FeatureCalls::register('wallet.coin_image_url', 'wallet', fn (): string => \Modules\Wallet\Support\CoinImageMirror::url());
        \App\Support\FeatureCalls::register('wallet.coin_rate', 'wallet', fn (): int => app(\App\Contracts\CoinRate::class)->current());
        // what a number of diamonds buys in coins at the user's own exchange price (reads only; the payer of the coins uses wallet.credit_coins with a key)
        \App\Support\FeatureCalls::register('wallet.diamond_quote', 'wallet', fn (mixed $diamonds) => \Modules\Wallet\Services\Diamonds\DiamondQuoteCall::run($diamonds));
        // a balance of an account that is being deleted becomes the app's profit: the feature zeroes its own balance in the transaction of the deletion and records it here (burn_forfeit, the wallet's own class)
        \App\Support\FeatureCalls::register('wallet.record_forfeit', 'wallet', fn (mixed $user, mixed $unit, mixed $amount, mixed $reason, mixed $key, mixed $usd = null) => \Modules\Wallet\Services\Ledger\ForfeitCall::run($user, $unit, $amount, $reason, $key, $usd, \Modules\Wallet\Services\Ledger\ForfeitCall::callerFeature()));
        \App\Support\FeatureCalls::register('wallet.forfeit_account', 'wallet', fn (mixed $userId) => \Modules\Wallet\Services\Ledger\AccountForfeit::forfeit((int) $userId));
        // a conversion of wallet dollars into coins (the feature that converts calls it with the payer, the dollars cut, the coins given, the price N and the percent it used): the dollar side of the ledger, the coins come through wallet.credit_coins with the same ref
        \App\Support\FeatureCalls::register('wallet.record_usd_to_coin', 'wallet', fn (mixed $payerKind, mixed $payerId, mixed $usd, mixed $coins, mixed $rateN, mixed $bp, mixed $destination, mixed $refType, mixed $refId, mixed $actorAdminId = null, mixed $receiver = null) => \Modules\Wallet\Services\Ledger\UsdToCoinLedger::record((string) $payerKind, (int) $payerId, (string) $usd, (int) $coins, (string) $rateN, (int) $bp, (string) $destination, (string) $refType, (string) $refId, $actorAdminId === null ? null : (int) $actorAdminId, $receiver === null ? null : (int) $receiver));
        // the ledger line of a withdrawal that was approved (the dollars leave the app for good): the engine of the withdrawal asks it through this call and never names the ledger. Same arguments as WithdrawalLedger::approved; the answer is the group id of the operations (null when the ledger is off, or its shadow write failed). Asked with FeatureCalls::require: a payout that was decided and not written is a loss, never a default
        \App\Support\FeatureCalls::register('wallet.record_withdrawal', 'wallet', fn (mixed $requestId, mixed $userId, mixed $kindKey, mixed $pricedByCoin, mixed $gross, mixed $payout, mixed $fee, mixed $net, mixed $rate, mixed $adminId = null) => \Modules\Wallet\Services\Ledger\WithdrawalLedger::approved((int) $requestId, (int) $userId, (string) $kindKey, (bool) $pricedByCoin, (string) $gross, (string) $payout, (string) $fee, (string) $net, (string) $rate, $adminId === null ? null : (int) $adminId));
        // the dollar pots of the wallet's own accounts (the registry is the base's: App\Support\Money\DollarPots); the pots of the other accounts are registered by the features that hold them
        \App\Support\Money\DollarPots::registrar(\Modules\Wallet\Support\WalletOwnPots::OWNER, [\Modules\Wallet\Support\WalletOwnPots::class, 'register']);
        // the wallet's names of three classes of the base are aliases of them (the same class): load them now, so a catch by the wallet's name catches a throw by the base's name in a process that never named it before
        foreach ([\Modules\Wallet\Exceptions\NotInfMoneyException::class, \Modules\Wallet\Support\DollarPots::class, \Modules\Wallet\Support\WithdrawalWindow::class] as $alias) {
            class_exists($alias);
        }
        \App\Exceptions\NotInfMoneyException::describeAnEmptyMessageWith(fn (): string => __('wallet::api_responses.insufficient_balance'));
        // a movement of a feature's own coin account (a prize pool) with no user in it: two legs that sum to zero, keyed, same modes as the rest of the ledger
        \App\Support\FeatureCalls::register('wallet.record_feature_movement', 'wallet', fn (mixed $feature, mixed $account, mixed $delta, mixed $class, mixed $counter, mixed $reason, mixed $key, mixed $actorAdminId = null, mixed $balanceAfter = null) => \Modules\Wallet\Services\Ledger\CoinLedger::recordFeature((string) $feature, (string) $account, (int) $delta, (string) $class, (string) $counter, (string) $reason, (string) $key, $actorAdminId === null ? null : (int) $actorAdminId, $balanceAfter === null ? null : (int) $balanceAfter));
        \App\Support\FeatureCalls::register('wallet.coin_balance', 'wallet', fn (mixed $user) => \Modules\Wallet\Services\Ledger\CoinBalanceCall::run($user));
        // whether the user ever got coins for real money (a paid gateway order or a shipping agency's charge): the my-store answer carries it as has_charged
        \App\Support\FeatureCalls::register('wallet.has_charged', 'wallet', fn (mixed $user): bool => \Modules\Wallet\Services\Ledger\HasChargedCall::run($user));
        \App\Support\FeatureCalls::register('wallet.charge_coins', 'wallet', fn (mixed $payer, mixed $amount, mixed $reason, mixed $key, mixed $itemName = null) => \Modules\Wallet\Services\Ledger\ChargeCoinsCall::run($payer, $amount, $reason, $key, $itemName));
        // the user diamond: the credit of the receivers who are not hosts (returns the ids it is about as ordinary users, a replayed key included, so the caller never takes a replay for a host), and the balance of one user
        \App\Support\FeatureCalls::register('user_diamonds.credit', 'wallet', function (mixed $userIds, mixed $diamonds, mixed $surface, mixed $key, mixed $fromUserId = null): array {
            $type = \Modules\Wallet\Enum\UserDiamondLogType::tryFrom((string) $surface) ?? throw new \InvalidArgumentException('unknown user diamond surface');
            $credited = \Modules\Wallet\Services\Diamonds\UserDiamondCredit::credit((array) $userIds, (int) $diamonds, $type, (string) $key, $fromUserId === null ? null : (int) $fromUserId);

            return array_keys($credited);
        });
        \App\Support\FeatureCalls::register('wallet.user_diamond_balance', 'wallet', fn (mixed $userId): int => (int) \Illuminate\Support\Facades\DB::table('users')->where('id', (int) $userId)->value('exchange_diamonds'));
        \App\Support\FeatureCalls::register('wallet.insufficient_response', 'wallet', fn (mixed $required, mixed $available) => \Modules\Wallet\Support\InsufficientBalance::response($required, $available));
        // the shipping agency's coin lines exist only where the payment gateways are installed
        foreach (self::coinOwnerClasses() as $coinOwner) {
            $coinOwner::resolveRelationUsing('coinLogs', fn ($o) => $o->morphMany(\Modules\Wallet\Entities\CoinLog::class, 'owner', 'user_type', 'user_id'));
        }
        self::registerUserStatistics();
        // the condition that opens the games for a user who has charged enough (only where the games are installed)
        \Modules\Wallet\Support\GamesRechargeCondition::register();
        PanelSlots::register('queue.name', 'wallet', 'wallet', ['name' => 'wallet']);
        // the first screen a country / region sub account lands on when its role grants the coin recharge (the portals' login)
        PanelSlots::register('portal.landing', 'coin-recharge', 'wallet', ['country' => ['charges', 15], 'region' => ['charges', 25]]);

        $this->bootDollars();

        if (! $this->app->routesAreCached()) {
            Route::prefix('api')
                ->middleware('api')
                ->group(module_path('Wallet', 'Routes/api.php'));
            // the withdrawal queue of the panel (the web routes of the dollar wallet)
            Route::middleware('web')
                ->group(module_path('Wallet', 'Routes/withdrawals.php'));
        }
    }

    /**
     * The dollar wallet (part of the wallet since 1.15.0, it was the add-on wallet_dollars): each user's dollar balance (users_wallets) and its
     * log (wallet_logs), the withdrawal requests and their panel screens, the withdrawal methods' templates and fields, transfers between
     * users (usd_transfers) and the api/wallets/* routes.
     */
    private function bootDollars(): void
    {
        UserSalarySurface::register();

        // the user's wallet row is this feature's: a base without it has no wallet (App\Support\NullRelations answers none)
        \App\Models\User::resolveRelationUsing('userWallet', fn (\App\Models\User $u) => $u->hasOne(UserWallet::class));
        \App\Support\UserInfoSections::relations('my_data', 'wallet', ['userWallet']);
        UserPayload::register('payable_balance', 'wallet', fn (int $userId) => wallet_available_by_user($userId));
        UserPayload::extend('my_data', 'wallet', fn (\App\Models\User $user): array => ['wallet' => $user->user_wallet_balance]);

        // the dollar balance in the stat strip of an app user's profile in the country, region and BD portals
        PanelSlots::register('profile.stat', 'balance', 'wallet', ['label' => 'Available dollars', 'order' => 10, 'value' => fn (\App\Models\User $u) => '$' . number_format((float) $u->salary, 2)]);
        // the panel's user profile (admin/users/{id}): the dollar ledger as a tab, and the dollar balance as a chip beside the coins
        \App\Admin\Support\ProfileTabs::register(ProfileLogsTab::KEY, 'wallet', 'wallet-transactions', fn (\App\Models\User $u, \Illuminate\Http\Request $r): string => ProfileLogsTab::render($u, $r), 'browse-core-wallet-transactions', 30);
        PanelSlots::register('profile.chip', 'balance', 'wallet', [
            'label' => 'Available dollars',
            'order' => 10,
            // the wallet's permission, not the profile's: an account that may browse users does not thereby read their money (the profile view asks before it
            // calls value(), so a refused account makes no wallet query at all)
            'visible' => fn (): bool => (\Encore\Admin\Facades\Admin::user()?->can('*') ?? false) || (\Encore\Admin\Facades\Admin::user()?->can('browse-core-wallet-transactions') ?? false),
            // a read: opening a profile must not create the wallet row of a user who has none
            'value' => fn (\App\Models\User $u): string => '$' . number_format((float) wallet_available_by_wallet(UserWallet::where('user_id', $u->id)->first()), 2),
        ]);

        // the dashboard's latest wallet rows (financeTables, ajaxWalletLogs): the wallet's finance cards ask, this feature answers
        FeatureCalls::register('wallet.recent_logs', 'wallet', function (array $operations, ?\Closure $userScope, int $limit) {
            $q = WalletLog::with('user.profile')->whereIn('operation', $operations);
            if ($userScope !== null) {
                $q->whereHas('user', $userScope);
            }

            return $q->latest()->orderByDesc('id')->take($limit)->get();
        });

        // one line of the dollar ledger (add or cut) for a feature that moves dollars without naming this feature (the payment gateways'
        // user-to-user and user-to-agency transfers): same rules and lock as UserWalletService::storeTransaction, which throws on a cut
        // the balance cannot cover; the caller gets no answer, the line is written
        FeatureCalls::register('dollar_wallet.store_transaction', 'wallet', function (int $userId, string $type, float $amount, ?string $group, ?string $description, $descriptionData, string $message): void {
            \Modules\Wallet\Services\UserWalletService::storeTransaction($userId, $type, $amount, $group, $description, $descriptionData, $message);
        });

        // the generic delete of the panel asks which permission a model's rows need
        HandleActionRegistry::register('wallet', [
            // the approve / reject buttons of the withdrawal queue (a row action posts to the panel's executor, which runs only listed classes)
            'actions' => [
                \Modules\Wallet\Admin\Actions\ApproveWithdrawalAction::class => ['models' => [\Modules\Wallet\Entities\UserWithdrawal::class], 'permissions' => ['edit-user-withdrawal']],
                \Modules\Wallet\Admin\Actions\RejectWithdrawalAction::class => ['models' => [\Modules\Wallet\Entities\UserWithdrawal::class], 'permissions' => ['edit-user-withdrawal']],
            ],
            'deletePermissions' => [
                UserWallet::class => 'users-Wallet',
                WalletField::class => 'wallet-fields',
                WalletLog::class => 'core-wallet-transactions',
                WalletTemplate::class => 'wallet-template',
            ],
            // a withdrawal request holds the user's money until approve or reject: the generic delete (`_handle_action_`) never removes it, a platform administrator included.
            // It stays platform-only too (the allow-list audit needs an owner for it); the REST delete refuses on its own (UserWithdrawalController::destroy)
            'platformOnlyModels' => [\Modules\Wallet\Entities\UserWithdrawal::class],
            'neverDeletableModels' => [\Modules\Wallet\Entities\UserWithdrawal::class],
        ]);
        // the dollar credit job is the only record of a payout that did not land: kept by the prune, replayed by hand only
        \App\Support\FailedJobs\FailedJobRules::keep(\Modules\Wallet\Jobs\UpdateUserWalletBalances::class,'still in failed_jobs - a wallet credit may be missing; replay with queue:retry <uuid> (idempotent on its operationId -> ledgerCredit\'s operation_key unique index), never credit by hand', 'wallet');
        // the same job failed while the dollar wallet was the add-on wallet_dollars (its class name then)
        \App\Support\FailedJobs\FailedJobRules::keep('Modules\\WalletDollars\\Jobs\\UpdateUserWalletBalances', 'still in failed_jobs - a wallet credit may be missing; replay with queue:retry <uuid> (idempotent on its operationId -> ledgerCredit\'s operation_key unique index), never credit by hand', 'wallet');
    }

    public function register(): void
    {
        // a job queued while the dollar wallet was the add-on wallet_dollars carries that class name: it must still unserialize
        if (! class_exists('Modules\\WalletDollars\\Jobs\\UpdateUserWalletBalances', false)) {
            class_alias(\Modules\Wallet\Jobs\UpdateUserWalletBalances::class, 'Modules\\WalletDollars\\Jobs\\UpdateUserWalletBalances');
        }
        $this->commands([\Modules\Wallet\Console\BackfillWalletLogRelatedType::class]);
        $this->app->bind(WalletRepositoryInterface::class, WalletRepository::class);
        // the coins reward kind is the wallet's: every coin a reward gives goes through wallet.credit_coins (a ledger line)
        $this->callAfterResolving(\App\Rewards\RewardKinds::class, fn (\App\Rewards\RewardKinds $kinds) => $kinds->register(new \Modules\Wallet\Services\Rewards\CoinsKind()));
        // PORT CoinRate: the one price of the coin (the base port answers CoinRateUnavailable without this feature)
        $this->app->bind(\App\Contracts\CoinRate::class, \Modules\Wallet\Support\CoinRate::class);
        // kill switches / mode switches with a guarded writer of their own: the generic settings savers must not touch them
        \App\Services\Settings\SensitiveKeyGuard::protect('wallet', ['stop_charge']);
        // key names that read as money: a panel setting named so is refused for any other feature's installer (the base names none)
        \App\Features\PanelSlotsApplier::registerSensitiveWords('wallet', ['rate', 'rates', 'price', 'prices', 'coin', 'coins', 'fee', 'fees', 'wage', 'wages', 'cost', 'costs', 'amount', 'amounts', 'balance', 'money', 'cash', 'usd', 'dollar', 'dollars', 'gold', 'gem', 'gems', 'bonus', 'reward', 'rewards', 'earn', 'earnings', 'charge', 'charges', 'payment', 'payments', 'wallet', 'percent', 'percentage'], ['commission', 'diamond', 'salary', 'withdraw', 'payout', 'currency', 'revenue']);
        // the wallet's own console commands (app/Console/Commands is the base's)
        $this->commands([\Modules\Wallet\Console\WalletSettleAndFreeze::class, \Modules\Wallet\Console\ReconcileDollars::class]);
        // a base without the invitation feature pays no commission on a recharge (the invitation provider binds the real one over this)
        $this->app->bindIf(\Modules\Wallet\Support\Recharge\RechargeCommission::class, \Modules\Wallet\Support\Recharge\NullRechargeCommission::class);
        // the features that book an app profit (gifts, games) register their table; none registered, nothing logged
        $this->app->singletonIf(\Modules\Wallet\Support\ProfitSources\ProfitSources::class);
        // the wallet's global helpers (the coin helpers)
        require_once module_path('Wallet', 'Support/helpers.php');
        // the coin balance methods of the user repository (debit that refuses below zero, credit) are the wallet's: every UserRepository the container hands out has them
        $this->app->bind(\App\Domain\Repositories\UserRepository::class, \Modules\Wallet\Repositories\UserCoinsRepository::class);
    }

    /**
     * @param list<string>|null $classes
     * @return list<string> the models that own coin lines and exist in this install (the shipping agency only where the payment gateways are)
     */
    public static function coinOwnerClasses(?array $classes = null): array
    {
        return array_values(array_filter($classes ?? [\App\Models\User::class, 'Modules\PaymentGateways\Entities\ShippingAgency'], 'class_exists'));
    }

    /** the user statistics screen's recharges and coin numbers (the panel's 'user.statistic.row' / 'user.statistic.card' slots) */
    private static function registerUserStatistics(): void
    {
        $rows = \App\Admin\Support\UserStatisticParts::ROW;
        $cards = \App\Admin\Support\UserStatisticParts::CARD;
        $recharges = fn (\App\Models\User $u): float => (float) ($u->charges?->where('amount', '>=', 0)->sum('amount') ?? 0);
        $coinsObtained = fn (\App\Models\User $u): float => (float) ($u->coinLogs?->sum('obtained_coins') ?? 0);
        PanelSlots::register($rows, 'charges.earned', 'wallet', ['side' => 'earned', 'key' => 'charges', 'label' => 'charges', 'value' => $recharges]);
        PanelSlots::register($rows, 'coin_logs.earned', 'wallet', ['side' => 'earned', 'key' => 'coin_logs', 'label' => 'coin_logs', 'value' => $coinsObtained]);
        PanelSlots::register($rows, 'charges.losed', 'wallet', ['side' => 'losed', 'key' => 'charges', 'label' => 'charges', 'quiet' => true, 'value' => fn (\App\Models\User $u) => $u->charges?->where('amount', '<', 0)->sum('amount') ?? 0]);
        $sections = \App\Admin\Support\UserStatisticParts::SECTION;
        PanelSlots::register($sections, 'earned', 'wallet', ['side' => 'earned', 'title' => 'Earnings Breakdown', 'icon' => 'fa fa-line-chart', 'total_label' => 'total earned', 'order' => 10]);
        PanelSlots::register($sections, 'losed', 'wallet', ['side' => 'losed', 'title' => 'Spending Breakdown', 'icon' => 'fa fa-shopping-cart', 'total_label' => 'total losed', 'order' => 20]);
        PanelSlots::register($cards, 'current_balance', 'wallet', ['label' => 'Current Balance', 'icon' => 'fa-coins', 'tone' => 'accent', 'order' => 10, 'value' => fn (\App\Models\User $u): int => (int) ($u->coin_balance ?? 0)]);
        PanelSlots::register($cards, 'total_recharges', 'wallet', ['label' => 'Total Recharges', 'icon' => 'fa-credit-card', 'tone' => 'success', 'order' => 20, 'value' => $recharges]);
        PanelSlots::register($cards, 'coins_obtained', 'wallet', ['label' => 'Coins Obtained', 'icon' => 'fa-database', 'tone' => 'info', 'order' => 30, 'value' => $coinsObtained]);
    }

    /** what the base needs to know about this feature by name: told to the base, not held by it */
    public static function registerFeatureRegistrations(): void
    {
        \App\Support\FeatureRegistrations::writeGate('wallet', 'coin-logs', ['charge system', ['create', 'delete', 'edit'], ['admin']]);
    }

}
