<?php

namespace Modules\GamesUtd\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class GameProviderSetting extends Model
{
    use HasFactory;
    protected $guarded = [];

    /** Keeps the decrypted values for the length of one request. */
    protected $decryptedCache = [];

    public function setAppKeyAttribute($value)
    {
        if ($value) {
            $this->attributes['app_key'] = Crypt::encryptString($value);
            unset($this->decryptedCache['app_key']);
        }
    }

    public function getAppKeyAttribute($value)
    {
        return $this->decryptSecret('app_key', $value);
    }

    /**
     * The shape Crypt::encryptString writes: base64 of a JSON object that begins with {"iv": and holds iv, value and
     * mac. A plain key that merely starts with "eyJ" is not one.
     */
    private function looksLikeCryptPayload(string $value): bool
    {
        if (str_starts_with($value, 'eyJpdiI6')) {
            return true;
        }

        $json = base64_decode($value, true);
        $data = $json === false ? null : json_decode($json, true);

        return is_array($data) && isset($data['iv'], $data['value'], $data['mac']);
    }

    private function decryptSecret(string $key, $value)
    {
        if (!$value) {
            return null;
        }

        if (array_key_exists($key, $this->decryptedCache)) {
            return $this->decryptedCache[$key];
        }

        try {
            $decrypted = Crypt::decryptString($value);
        } catch (\Exception $e) {
            // A value that is not a Crypt payload is a key saved before encryption and is read as it is. A payload
            // that does not open (APP_KEY changed, text cut) gives null, never the ciphertext.
            $decrypted = $this->looksLikeCryptPayload((string) $value) ? null : $value;
            if ($decrypted === null) {
                \Illuminate\Support\Facades\Log::error('The saved key of the games provider cannot be read. Was APP_KEY changed? Save the key again.', \App\Support\FailureForLog::of($e));
            }
        }

        return $this->decryptedCache[$key] = $decrypted;
    }
}
