<?php

namespace App\Support;

use App\Models\Setting;

/**
 * PORT-P9 - what a FEATURE says about the settings table, so the settings savers and the Setting model never name it.
 * Register it from the feature's own provider: SettingsGuard::register('rules', new FeatureSettingsRule()).
 *
 * Every method is a pure question about the posted payload or the row: none may write, and none may keep state
 * (the worker lives for thousands of requests). A base with no rule registered keeps every key and refuses nothing.
 */
interface SettingsGuardRule
{
    /**
     * The posted settings reduced to what may be written (an alias renamed, an untouched box dropped).
     * Called before refusal() and activationRefusals(), on every saver, with the whole payload.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function normalize(array $data): array;

    /**
     * A message when this payload must be refused outright: the caller shows it and writes NOTHING.
     * Receives the normalized payload. Null = nothing to refuse.
     *
     * @param  array<string, mixed>  $data
     */
    public function refusal(array $data): ?string;

    /**
     * Switches this payload turns on while what they need is missing, or in a spelling the store reads differently.
     * Each entry names the posted field and the message; `toast` says whether the panel also shows the message as an
     * error toast (a malformed switch is only a field error). Receives the normalized payload. Never carries a value.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{field: string, message: string, toast: bool}>
     */
    public function activationRefusals(array $data): array;

    /**
     * Whether this key is one the feature owns (a secret, a switch): only the feature's own settings page may write it, so a
     * generic settings writer that belongs to something else strips it from what it saves.
     */
    public function ownsKey(string $key): bool;

    /** Whether a blank write to this key means "unchanged" (a secret box left untouched), so the write is dropped. */
    public function keepsStoredOnBlank(string $key, mixed $value): bool;

    /**
     * The model-level guard for every writer (panel savers, seeders, tinker). May restore the stored value or throw to
     * refuse the write.
     */
    public function saving(Setting $setting): void;
}
