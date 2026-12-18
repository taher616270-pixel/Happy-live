<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Features\ReleaseSignature;
use Illuminate\Console\Command;

/**
 * The server owner's own signing pair, for changes to modules we released (feature:catalogue <slug> --sign-local): the private key goes to the
 * file given (outside the checkout, never overwritten, readable by its owner only), the public key to app/Features/signing-local.pub (commit it
 * with your source). Our base never ships a local key. Replacing an existing pair (--replace) makes every signature.local.json of the old key
 * stop verifying: sign each of those features again (feature:catalogue <slug> --sign-local) before the next deploy, or those modules stop loading.
 * Reads and writes files only; it never touches the database and never prints the private key.
 */
class FeatureLocalKey extends Command
{
    protected $signature = 'feature:local-key {secret : the file the private key is written to, outside this checkout} {--replace : replace an existing app/Features/signing-local.pub}';

    protected $description = 'Create the server owner signing pair for local changes to released modules (private key to the file given, public key to app/Features/signing-local.pub)';

    public function handle(): int
    {
        $secretFile = (string) $this->argument('secret');
        $pubFile = ReleaseSignature::localKeyPath();
        $dir = realpath(dirname($secretFile));
        if ($dir === false || ! is_dir($dir)) {
            $this->error('The folder of ' . $secretFile . ' does not exist.');

            return self::FAILURE;
        }
        $base = rtrim(str_replace('\\', '/', (string) realpath(base_path())), '/');
        if (str_starts_with(str_replace('\\', '/', $dir) . '/', $base . '/')) {
            $this->error('The private key may not live inside this checkout (it would end up in git or in a deploy): give a path outside ' . $base . '.');

            return self::FAILURE;
        }
        if (is_file($pubFile) && ! $this->option('replace')) {
            $this->error('app/Features/' . ReleaseSignature::LOCAL_KEY_FILE . ' already exists. Pass --replace to make a new pair (every local signature of the old key then has to be signed again).');

            return self::FAILURE;
        }
        $kp = sodium_crypto_sign_keypair();
        $old = umask(0077);
        $fh = @fopen($secretFile, 'x');   // never over an existing file: that may be the only copy of a key
        umask($old);
        if ($fh === false) {
            $this->error($secretFile . ' already exists or cannot be created: nothing was written.');

            return self::FAILURE;
        }
        fwrite($fh, base64_encode(sodium_crypto_sign_secretkey($kp)) . "\n");
        fclose($fh);
        @chmod($secretFile, 0600);
        $public = sodium_crypto_sign_publickey($kp);
        file_put_contents($pubFile, base64_encode($public) . "\n");
        sodium_memzero($kp);
        $this->info('Local signing pair created, key id ' . ReleaseSignature::keyId($public) . '. Public key: app/Features/' . ReleaseSignature::LOCAL_KEY_FILE . ' (commit it). Private key: ' . $secretFile . ' (keep it off the server, back it up; set FEATURE_LOCAL_SIGNING_KEY to it when you sign).');

        return self::SUCCESS;
    }
}
