<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Lang;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use Modules\PaymentGateways\Services\GatewayRegistry;
use Tests\TestCase;

/**
 * The "Payment" tab of the settings draws one card per installed gateway and heads it with `paymentgateways::admin.<title of its row>`. A company
 * writes its name one way in every language (owner, 11-02): on an Arabic panel the card of Stripe says Stripe, not an Arabic spelling of it.
 *
 * GatewayTextsKeepProductNamesTest holds the language files. This reads the page the panel user sees, so a title key that was missed, or a row
 * whose title the files do not have, shows up here too.
 *
 * The page is drawn with a translator that reads the language FILES only: on an install the text lives in the database (DbBackedLoader lays it over
 * the files, and `php artisan i18n:sync` rewrites the values that are still the file's), so what the test database happens to hold would otherwise
 * decide the result. PAYMENT_MODULES_SRC points at another `Modules` folder (the red-on-the-parent runs read the files of the parent commit).
 */
final class GatewayCardTitlesAreTheCompanyNamesTest extends TestCase
{
    use DatabaseTransactions;

    /** the rows of payment_coins as the seeder makes them: type, title and the name the company writes */
    private const GATEWAYS = [
        ['strip', 'strip', 'Stripe'],
        ['opay', 'opay', 'OPay'],
        ['cash_free', 'cashfree', 'Cashfree'],
        ['paypal', 'paypal', 'PayPal'],
        ['nowpayments', 'nowpayments', 'NowPayments'],
        ['google_pay', 'google_pay', 'Google Pay'],
        ['codapay', 'codapay', 'Codapay'],
    ];

    /** the translation namespace of each gateway module */
    private const NAMESPACES = [
        'paymentgateways' => 'PaymentGateways', 'paymentstripe' => 'PaymentStripe', 'paymentpaypal' => 'PaymentPayPal', 'paymentopay' => 'PaymentOpay',
        'paymentcashfree' => 'PaymentCashFree', 'paymentnowpayments' => 'PaymentNowPayments', 'paymentcodapay' => 'PaymentCodapay', 'paymentgoogleplay' => 'PaymentGooglePlay',
    ];

    /** @return list<array{0:string, 1:string, 2:string}> the gateways whose add-on is installed here */
    private function installed(): array
    {
        $registry = app(GatewayRegistry::class);
        $installed = array_values(array_filter(self::GATEWAYS, fn (array $g): bool => $registry->find($g[0]) !== null));
        if ($installed === []) {
            $this->markTestSkipped('no payment gateway add-on is installed');
        }

        return $installed;
    }

    /** the translator of the language files alone, the modules' folders from PAYMENT_MODULES_SRC when it is set */
    private function useTheFilesOnly(string $locale): void
    {
        $src = getenv('PAYMENT_MODULES_SRC');
        $modules = rtrim(str_replace('\\', '/', is_string($src) && $src !== '' ? $src : base_path('Modules')), '/');

        $loader = new FileLoader($this->app['files'], [$this->app->langPath()]);
        $loader->addJsonPath($this->app->langPath());
        foreach (self::NAMESPACES as $namespace => $module) {
            $loader->addNamespace($namespace, "{$modules}/{$module}/Resources/lang");
            $loader->addJsonPath("{$modules}/{$module}/Resources/lang");
        }
        $translator = new Translator($loader, $locale);
        $translator->setFallback((string) config('app.fallback_locale'));

        $this->app->instance('translator', $translator);
        Lang::clearResolvedInstance('translator');
    }

    /**
     * @param list<array{0:string, 1:string, 2:string}> $gateways
     * @return list<string> the headings of the cards the settings tab draws for these rows, in the language of the panel
     */
    private function headings(string $locale, array $gateways): array
    {
        $this->useTheFilesOnly($locale);
        $rows = collect($gateways)->values()->map(fn (array $g, int $i): object => (object) ['id' => $i + 1, 'type' => $g[0], 'title' => $g[1], 'photo' => null, 'status' => 1]);
        // the company's name heads the card of the gateway on its edit form (the card's subtitle); a row with no installed gateway has no card
        $html = '';
        foreach ($rows as $row) {
            if (app(\Modules\PaymentGateways\Services\GatewayRegistry::class)->find($row->type) === null) {
                continue;
            }
            $html .= view('payment_gateways::edit.gateway_settings', [
                'row' => $row, 'settings' => [], 'formView' => null, 'missing' => ['secrets' => [], 'settings' => [], 'packages' => false],
                'errors' => new \Illuminate\Support\ViewErrorBag(),
            ])->render();
        }
        preg_match_all('~<span class="pnl-card__desc">(.*?)</span>~su', $html, $found);

        return array_map(fn (string $t): string => trim(html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8')), $found[1]);
    }

    /** one test, one boot of the application: the page is drawn three times (an app that boots for each of three tests costs a minute and a half) */
    public function test_every_installed_gateway_is_headed_with_the_name_its_company_writes_in_arabic_and_in_english(): void
    {
        $installed = $this->installed();
        $names = array_column($installed, 2);

        $this->assertSame($names, $this->headings('ar', $installed), 'the Arabic panel');
        $this->assertSame($names, $this->headings('en', $installed), 'the English panel');
        $this->assertSame($names, $this->headings('ar', [...$installed, ['no_such_gateway', 'strip', 'Stripe']]), 'a row with no installed gateway has no card');
    }
}
