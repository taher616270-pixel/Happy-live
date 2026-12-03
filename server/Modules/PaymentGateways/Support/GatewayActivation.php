<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Services\GatewayRegistry;

/**
 * What a payment gateway needs before it may be open, in one place: its secret keys, its settings and at least one open coin package
 * (the product the user buys: an amount of coins at a price, for example 1000 coins for $1). Every path that opens a gateway asks here
 * (the edit form, the switch of the list, the settings save), and a package that goes away closes the gateway again (Coin's events).
 *
 * Only the users' gateways sell packages; the charging agents' gateways (package_type shipping_agency) need no package.
 */
final class GatewayActivation
{
    public const USERS = 'user';

    /** Packages of this gateway row that are sold: not deleted and not switched off (a row with no status was never switched off). */
    public static function openPackages(int $gatewayRowId): int
    {
        return Coin::query()
            ->where('payment_gateway_id', $gatewayRowId)
            ->open()
            ->count();
    }

    public static function needsPackages(PaymentCoin $row): bool
    {
        return (string) $row->package_type === self::USERS;
    }

    /** The users' row of a gateway type (the one the packages hang from), or null. */
    public static function usersRow(string $type): ?PaymentCoin
    {
        return PaymentCoin::where('type', $type)->where('package_type', self::USERS)->orderBy('id')->first();
    }

    /**
     * What is still missing for this row to be opened. Names only, never a value.
     *
     * @param  array<string, mixed>  $posted  the values that arrive in the same save
     * @return array{secrets: list<string>, settings: list<string>, packages: bool}
     */
    public static function missing(PaymentCoin $row, array $posted = []): array
    {
        $type = (string) $row->type;

        return [
            'secrets' => GatewaySecrets::missingFor($type, $posted),
            'settings' => app(GatewayRegistry::class)->find($type)?->missingSettings($posted) ?? [],
            'packages' => self::needsPackages($row) && self::openPackages((int) $row->id) === 0,
        ];
    }

    /** Whether anything is missing. */
    public static function incomplete(PaymentCoin $row, array $posted = []): bool
    {
        $missing = self::missing($row, $posted);

        return $missing['secrets'] !== [] || $missing['settings'] !== [] || $missing['packages'];
    }

    /** The name of a setting as the admin reads it: the translation of the key itself (each add-on names its own), the key only when nobody did. */
    public static function label(string $key): string
    {
        $text = __($key);

        return is_string($text) && $text !== '' ? $text : $key;
    }

    /** @param list<string> $keys */
    public static function labels(array $keys): string
    {
        return implode(', ', array_map(fn (string $key): string => self::label($key), $keys));
    }

    /**
     * The refusal text of an activation, or null when the gateway may be opened: ONE sentence that lists everything still missing (by
     * the names the admin knows, never the setting keys), then what to do about it.
     */
    public static function refusal(PaymentCoin $row, array $posted = []): ?string
    {
        $missing = self::missing($row, $posted);
        $items = [];

        if ($missing['secrets'] !== []) {
            $items[] = self::labels($missing['secrets']);
        }
        if ($missing['settings'] !== []) {
            $items[] = self::labels($missing['settings']);
        }
        if ($missing['packages']) {
            $items[] = __('paymentgateways::admin.missing_packages');
        }

        if ($items === []) {
            return null;
        }

        $text = __('gateway_activation_refused', ['items' => implode(', ', $items)]);
        if ($missing['secrets'] !== [] || $missing['settings'] !== []) {
            $text .= ' ' . __('gateway_complete_hint');
        }
        if ($missing['packages']) {
            $text .= ' ' . __('gateway_packages_hint');
        }

        return $text;
    }

    /**
     * What the admin still has to do to open this gateway, in the order it can be done: 1) the secret keys, 2) the settings, 3) an open coin package. Only the
     * steps that are still open are listed, each with the place that does it (the edit form of the row for keys and settings, the package screen for the
     * packages: the new package form when the gateway has no package at all, the list when its packages exist but are all switched off).
     *
     * @param  array<string, mixed>  $posted
     * @return list<array{key: string, label: string, url: string}>
     */
    public static function steps(PaymentCoin $row, array $posted = []): array
    {
        $missing = self::missing($row, $posted);
        $steps = [];

        if ($missing['secrets'] !== []) {
            $steps[] = ['key' => 'secrets', 'label' => __('paymentgateways::admin.missing_secrets'), 'url' => self::editUrl($row)];
        }
        if ($missing['settings'] !== []) {
            $steps[] = ['key' => 'settings', 'label' => __('paymentgateways::admin.missing_settings'), 'url' => self::editUrl($row)];
        }
        if ($missing['packages']) {
            $steps[] = ['key' => 'packages', 'label' => __('paymentgateways::admin.missing_packages'), 'url' => self::packagesStepUrl($row)];
        }

        return $steps;
    }

    /** Where the admin completes the data: the first step that is still open (the keys and settings on the edit form of the row, then the packages). */
    public static function completeUrl(PaymentCoin $row, array $posted = []): string
    {
        return self::steps($row, $posted)[0]['url'] ?? self::editUrl($row);
    }

    /** The place that fixes a missing package: the new package form when the gateway has none at all, the list when it has some that are switched off. */
    public static function packagesStepUrl(PaymentCoin $row): string
    {
        return Coin::query()->where('payment_gateway_id', $row->id)->exists() ? self::packagesUrl($row) : self::addPackageUrl($row);
    }

    /** The row's own resource on its screen (what the list's switch sends the new state to). */
    public static function rowUrl(PaymentCoin $row): string
    {
        $screen = (string) $row->package_type === self::USERS ? 'payment-coins' : 'shipping-agency-payment-coins';

        return url(config('admin.route.prefix') . '/' . $screen . '/' . $row->id);
    }

    public static function editUrl(PaymentCoin $row): string
    {
        return self::rowUrl($row) . '/edit';
    }

    /** The package list of a gateway row (the route is coins/{paymentGatwayId}: the gateway is in the path, not in a query). */
    public static function packagesUrl(PaymentCoin $row): string
    {
        return url(config('admin.route.prefix') . '/coins/' . $row->id);
    }

    public static function addPackageUrl(PaymentCoin $row): string
    {
        return self::packagesUrl($row) . '/create';
    }

    /** One package of a gateway row (what the switch of the package list sends its new state to). */
    public static function packageUrl(int $gatewayRowId, int $coinId): string
    {
        return url(config('admin.route.prefix') . '/coins/' . $gatewayRowId . '/' . $coinId);
    }

    /**
     * A package was saved, deleted or switched off: a users' gateway that is open and has no open package left is closed, so that
     * nothing is offered to the app that cannot be bought. Returns whether it closed one.
     */
    public static function closeIfEmpty(?int $gatewayRowId): bool
    {
        if ($gatewayRowId === null || $gatewayRowId <= 0) {
            return false;
        }

        // the row is locked while it is judged and closed: an activation that checked a moment before the last package went away, and writes
        // its status after, is counted again here (every activation path calls this once it has written) and closed, never left open on nothing
        $row = \Illuminate\Support\Facades\DB::transaction(function () use ($gatewayRowId) {
            $row = PaymentCoin::whereKey($gatewayRowId)->lockForUpdate()->first();

            if ($row === null || ! self::needsPackages($row) || (int) $row->status !== 1 || self::openPackages((int) $row->id) > 0) {
                return null;
            }

            $row->status = 0;
            $row->save();

            return $row;
        });

        if ($row === null) {
            return false;
        }

        try {
            // the panel shows it on its next page (the toast is the admin's, never the app's)
            admin_toastr(__('gateway_closed_no_products', ['gateway' => __('paymentgateways::admin.' . $row->title)]), 'warning');
        } catch (\Throwable) {
            // a console or queue call has no panel session: the row is closed all the same
        }

        return true;
    }
}
