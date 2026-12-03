<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Google as the Google Pay gateway talks to it, faked at the Http facade: the OAuth token endpoint, purchases.products.get and :acknowledge. The service
 * account is a real throw-away RSA key (the verifier signs a real JWT with it), so what is tested is the code that signs and reads, not a stub of it. Any
 * other address is a stray request and fails the test (Http::preventStrayRequests): the gateway talks to Google and to nobody else.
 */
trait FakesGooglePlay
{
    private static ?string $fakeAccountJson = null;

    protected function googleAccountJson(): string
    {
        if (self::$fakeAccountJson === null) {
            $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
            $key = @openssl_pkey_new($options);
            if ($key === false) {
                // a machine without an openssl.cnf (a Windows php): a minimal one is enough to make a key
                $config = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qa-openssl-' . getmypid() . '.cnf';
                file_put_contents($config, "[req]\ndistinguished_name = dn\n[dn]\n");
                $options['config'] = $config;
                $key = openssl_pkey_new($options);
            }
            openssl_pkey_export($key, $pem, null, isset($options['config']) ? ['config' => $options['config']] : []);
            self::$fakeAccountJson = json_encode([
                'type' => 'service_account', 'project_id' => 'qa', 'private_key_id' => 'qa-key-id', 'private_key' => $pem,
                'client_email' => 'qa-verifier@qa.iam.gserviceaccount.com', 'client_id' => '1',
            ], JSON_THROW_ON_ERROR);
        }

        return self::$fakeAccountJson;
    }

    /** The gateway as the panel leaves it: a service account key, the package name, the binding switch as given. */
    protected function configureGoogle(array $extra = []): void
    {
        config(array_merge(['googlePay.service_account' => $this->googleAccountJson(), 'googlePay.package_name' => 'com.qa.app', 'googlePay.require_account_binding' => false], $extra));
        Cache::flush();
    }

    /**
     * @param  array<string, mixed>|null  $purchase  what purchases.products.get answers with (a ProductPurchase), or null for an error answer
     * @param  array<string, mixed>       $error     the body of the error answer when $purchase is null
     */
    protected function fakeGoogle(?array $purchase, int $status = 200, array $error = [], int $ackStatus = 204, array $token = ['access_token' => 'qa-access', 'expires_in' => 3600], int $tokenStatus = 200): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake([
            'oauth2.googleapis.com/token' => function () use ($token, $tokenStatus) {
                return Http::response($token, $tokenStatus);
            },
            'androidpublisher.googleapis.com/*:acknowledge' => function () use ($ackStatus) {
                return Http::response($ackStatus === 204 ? '' : ['error' => ['message' => 'ack refused']], $ackStatus);
            },
            'androidpublisher.googleapis.com/*' => function () use ($purchase, $status, $error) {
                return Http::response($purchase ?? ($error ?: ['error' => ['code' => $status, 'message' => 'Google said no']]), $status);
            },
        ]);
    }

    /**
     * every request that reached Google (or anyone), in order: [method, url, body]
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    protected function googleCalls(): array
    {
        return array_map(fn (array $pair) => [$pair[0]->method(), $pair[0]->url(), $pair[0]->body()], Http::recorded()->all());
    }

    /** the requests of one kind that reached Google */
    protected function googleCallsTo(string $needle): array
    {
        return array_values(array_filter($this->googleCalls(), fn (array $c) => str_contains($c[1], $needle)));
    }
}
