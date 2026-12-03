<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Contracts;

use Modules\PaymentGateways\Entities\Coin;
use Modules\Wallet\Entities\CoinLog;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * What one payment gateway (an add-on of payment_gateways) tells the feature about itself. The add-on registers one from its own
 * provider (`GatewayRegistry::register`), and the feature never names the add-on again: it asks the registry by the gateway's
 * `type` (the value of payment_coins.type that the app sends as the chosen way to pay).
 *
 * A driver keeps NO state: a worker serves thousands of requests (everything it needs it reads from the settings or the arguments).
 * Extend Support\GatewayDriver instead of implementing all of this: it has the defaults for a gateway that only settles.
 */
interface PaymentGatewayDriver
{
    /** payment_coins.type of this gateway ("strip", "codapay", "google_pay", ...) */
    public function type(): string;

    /** slug of the add-on (feature.json), also its app switch: a closed switch stops NEW purchases through this gateway, never a settlement */
    public function addon(): string;

    /** Whether the app may be shown this gateway right now (Stripe without a usable key would be offered and then fail on tap). */
    public function offered(): bool;

    /**
     * Start a purchase of $coin for $payer through POST coins/buyCoins; $order is the pending coin_logs row the core has written.
     * Return the API answer (the link to pay on, or a refusal), or null when the gateway starts its purchases elsewhere
     * (the store sheet of the phone, its own route): the core then answers "unsupported payment gateway", exactly as before.
     */
    public function begin(Request $request, Coin $coin, CoinLog $order, Model $payer): mixed;

    /**
     * Settings keys this gateway cannot be opened without (payment_coins.type is switched on only when all are stored).
     * Each is also a secret in GatewaySecrets::KEYS.
     *
     * @return list<string>
     */
    public function requiredSecrets(): array;

    /**
     * The posted settings reduced to what may be written (an alias renamed, an untouched box dropped) before the whole save is judged.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function normalizeSettings(array $data): array;

    /**
     * A message when the whole posted save must be refused because of this gateway's own settings (a test key on production), or null.
     *
     * @param  array<string, mixed>  $data
     */
    public function settingsRefusal(array $data): ?string;

    /**
     * The names of this gateway's non-secret settings that a purchase needs and that neither the saved page nor the stored rows give. The
     * panel refuses to switch the gateway on while this is not empty (the secrets are asked through requiredSecrets()).
     *
     * @param  array<string, mixed>  $posted
     * @return list<string>
     */
    public function missingSettings(array $posted): array;

    /** The model-level guard for every writer of the settings table, for this gateway's own rows. May restore the stored value or throw. */
    public function guardSaving(Setting $setting): void;

    /**
     * The runtime config this gateway reads, built from the settings rows (`$settings` is the shared settings array, key => value).
     * Returned as config keys for Config::set, once per boot, by the feature: the activation switch (`is_<type>_active`) and the
     * gateway's own group. Never put a secret that must stay out of the shared settings cache here; read it with `secretConfig()`.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function settingsToConfig(array $settings): array;

    /**
     * Config this gateway builds from SECRET rows read one by one (never through the shared settings cache), with its env defaults as the
     * fallback. Same use as settingsToConfig(), kept apart so a secret never rides the cache that feeds the public config.
     *
     * @return array<string, mixed>
     */
    public function secretConfig(): array;

    /** The value a deploy may still supply through .env for one of this gateway's required secrets, or null. */
    public function secretFromEnv(string $key): ?string;
}
