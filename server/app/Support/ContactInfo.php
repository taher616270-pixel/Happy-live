<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\SettingsService;

/**
 * The ways to reach customer service that the admin writes in Settings > Brand > Contact information: an e-mail, a phone number and a WhatsApp number.
 * The one place that reads them (the ban answer, the settings answer, the landing page footer) and the one place that judges what the panel posts.
 * Each is optional; a blank is "not set" and is read as null.
 */
final class ContactInfo
{
    public const EMAIL = 'support_email';

    public const PHONE = 'support_phone';

    public const WHATSAPP = 'support_whatsapp';

    /** @var array<string, string> the name in the answers => the settings key */
    public const KEYS = ['email' => self::EMAIL, 'phone' => self::PHONE, 'whatsapp' => self::WHATSAPP];

    /**
     * plain ASCII, no `?`, `&`, `=`, `%` or `/` in it: e-mail:rfc alone accepts `a?bcc=x@y.com`, which a mailto: link turns into a hidden recipient
     */
    private const EMAIL_PATTERN = '/^[A-Za-z0-9._+-]{1,64}@[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)+$/D';

    /** an optional +, then digits with spaces, brackets and dashes between them: 6 to 25 characters */
    private const NUMBER_PATTERN = '/^\+?[0-9][0-9 ()\-]{5,24}$/D';

    /** @return array{email: ?string, phone: ?string, whatsapp: ?string} */
    public static function all(): array
    {
        return [
            'email' => self::email(),
            'phone' => self::phone(),
            'whatsapp' => self::whatsapp(),
        ];
    }

    public static function email(): ?string
    {
        return self::read(self::EMAIL);
    }

    public static function phone(): ?string
    {
        return self::read(self::PHONE);
    }

    public static function whatsapp(): ?string
    {
        return self::read(self::WHATSAPP);
    }

    /** the posted contact fields trimmed (a field that is not in the post is left out) */
    public static function normalize(array $data): array
    {
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $data) && is_string($data[$key])) {
                $data[$key] = trim($data[$key]);
            }
        }

        return $data;
    }

    /**
     * Whether a (trimmed, non blank) value is what its key says: the one rule the write judges by (refusal) and the read answers by, so a value that
     * got into `settings` another way (a seeder, a query, an old copy) is never handed to a button or a link.
     */
    public static function valid(string $key, string $value): bool
    {
        if ($key === self::EMAIL) {
            return preg_match(self::EMAIL_PATTERN, $value) === 1 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
        }

        return in_array($key, [self::PHONE, self::WHATSAPP], true) && preg_match(self::NUMBER_PATTERN, $value) === 1;
    }

    /** a message when a posted contact field is not an email address or a number; null when all are fine or blank */
    public static function refusal(array $data): ?string
    {
        $email = $data[self::EMAIL] ?? null;
        if (is_string($email) && $email !== '' && ! self::valid(self::EMAIL, $email)) {
            return __('The email address is not valid.');
        }
        foreach ([self::PHONE => 'The phone number is not valid. Use digits, with a + for the country code if you like.', self::WHATSAPP => 'The WhatsApp number is not valid. Use digits, with a + for the country code if you like.'] as $key => $message) {
            $number = $data[$key] ?? null;
            if (is_string($number) && $number !== '' && ! self::valid($key, $number)) {
                return __($message);
            }
        }
        foreach (self::KEYS as $key) {
            if (isset($data[$key]) && ! is_string($data[$key])) {
                return __('The contact information must be text.');
            }
        }

        return null;
    }

    private static function read(string $key): ?string
    {
        $value = SettingsService::getSettingValue($key);
        $value = is_string($value) ? trim($value) : '';

        return $value !== '' && self::valid($key, $value) ? $value : null;
    }
}
