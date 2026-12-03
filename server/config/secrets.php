<?php

return [
    /*
     * The key the secrets of the settings table are encrypted with: base64 of 32 bytes (`openssl rand -base64 32`), its own key and not
     * APP_KEY, so rotating one never touches the other. Required in production; elsewhere it is derived from APP_KEY (see SecretVault).
     */
    'key' => env('SECRETS_KEY'),

    /** the keys a secret written before a rotation was encrypted with, comma separated, newest first */
    'previous_keys' => env('SECRETS_PREVIOUS_KEYS'),

    /**
     * Phase 1 reads both forms (envelope and plain text) and writes plain text. The panel's saves write the envelope once this is on, and only after
     * every worker runs the code that reads it (a worker on the old code would take the envelope for the secret).
     */
    /** a local install or the tests may derive a key from APP_KEY; no server should (the rest of the project does not depend on it) */
    'derive_from_app_key' => (bool) env('SECRETS_DERIVE_FROM_APP_KEY', false),

    'encrypt_on_write' => (bool) env('SECRETS_ENCRYPT_ON_WRITE', false),
];
