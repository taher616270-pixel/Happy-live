<?php

declare(strict_types=1);

namespace App\Admin\Rules;

use App\Admin\Support\PanelUserLookup;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The server's side of <x-panel.user-picker>: the field holds `users.id`, and it is accepted only when the UID typed beside it names that very user.
 * An id posted by hand (no UID, a wrong one, a UID of someone else) is refused, so the only way to name a user is the one the form offers.
 *
 *   'owner_id' => ['required', new PanelUser()]          // the typed UID is read from `owner_id_uid`
 *   'owner_id' => ['required', new PanelUser('owner')]   // ... or from the field you name
 *
 * After validation the user is the validated value: `(int) $request->validated('owner_id')`.
 */
final class PanelUser implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private readonly ?string $uidField = null) {}

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public static function uidFieldOf(string $name): string
    {
        return $name . '_uid';
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $typed = $this->data[$this->uidField ?? self::uidFieldOf($attribute)] ?? null;
        $user = is_scalar($typed) ? PanelUserLookup::find($typed) : null;
        $sent = is_scalar($value) && ctype_digit((string) $value) ? (int) $value : 0;

        if (! $user || $sent < 1 || (int) $user->getKey() !== $sent) {
            $fail('validation.panel_user')->translate();
        }
    }
}
