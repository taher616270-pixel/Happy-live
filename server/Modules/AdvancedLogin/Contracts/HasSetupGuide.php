<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Contracts;

/**
 * A sign-in method that tells the panel how the buyer sets it up. The method's tab in Third Party Settings draws the guide
 * (advanced_login::settings.method_guide) and the one "Test connection" button asks testConnection(). Sign-in methods of other
 * add-ons implement it too; none of it is the base's.
 */
interface HasSetupGuide
{
    /**
     * @return array{
     *     tab: string,
     *     title: string,
     *     url: string,
     *     url_label: string,
     *     steps: list<array{0: string, 1: string}>,
     *     copy: list<array{label: string, value: string, hint?: string}>
     *     test_fields?: array<string, string>
     * } tab = the settings.third_party slot key (the page opens it with ?svc=tp-<tab>); copy = values the buyer pastes into the provider's console;
     *   test_fields = hidden fields the test button posts (a method with two services names the one it tests)
     */
    public function setupGuide(?string $variant = null): array;

    /**
     * Asks, with the saved keys, whether they work. It sends nothing to a user and returns no key, only a verdict.
     *
     * @return array{ok: bool, message: string}
     */
    public function testConnection(?string $variant = null): array;
}
