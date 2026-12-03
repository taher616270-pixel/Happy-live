<?php

namespace Modules\Wallet\Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * Ratchet (L3a): the coin price has ONE writer, CoinRate::change (history, typed twice, a lock; its seeder is the other). A write of
 * `configs.one_usd_value_in_coins` from anywhere else, the wallet's own files included, makes the config row differ from the history, which is the price.
 * The forms covered: the model (updateOrCreate, firstOrCreate, create, a ->first() then ->save()), the query builder (insert, update, upsert, delete),
 * raw SQL, and the key held in a variable or a constant (a reader writes the literal in the call). No writer is left (the old settings page of the salary withdrawal stopped writing it in 1.2.42): the list is empty and stays so.
 */
class CoinPriceHasOneWriterTest extends TestCase
{
    private const BASELINE = [];

    /** the only files that may write it */
    private const OWN = ['Modules/Wallet/Support/CoinRate.php', 'Modules/Wallet/Database/Seeders/CoinRateConfigSeeder.php'];

    private const KEY = 'one_usd_value_in_coins';

    /** @return list<string> the regular expressions of one write each */
    private static function forms(): array
    {
        $key = '[\'"]one_usd_value_in_coins[\'"]';

        return [
            // the key, then a write on the same statement or the next ones (a ->first() then a ->save() included)
            '/' . $key . '[^;]{0,600}?(?:->\s*(?:update|updateOrInsert|upsert|delete|insert|save|forceFill|fill)\s*\(|::\s*(?:updateOrCreate|firstOrCreate|create|insert|upsert)\s*\()/s',
            // the row read by its key and saved a few statements later in the same block
            '/' . $key . '[^}]{0,400}?->\s*save\s*\(/s',
            // a write whose array carries the key: insert(['name' => 'one_usd...']), updateOrCreate(['name' => ...]), create([...])
            '/(?:updateOrCreate|firstOrCreate|updateOrInsert|upsert|insert|create)\s*\([^;]{0,600}?' . $key . '/s',
            // raw SQL
            '/(?:UPDATE|INSERT\s+INTO|REPLACE\s+INTO)\s+`?configs`?[^;]{0,300}one_usd_value_in_coins/is',
            '/one_usd_value_in_coins[^;]{0,300}(?:UPDATE|INSERT\s+INTO|REPLACE\s+INTO)\s/is',
            // the key held in a variable or a constant: only a writer needs to carry it around
            '/(?:\$\w+|const\s+\w+)\s*=\s*' . $key . '\s*;/',
        ];
    }

    private static function writes(string $code): bool
    {
        foreach (self::forms() as $form) {
            if (preg_match($form, $code) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function writers(string $root): array
    {
        $found = [];
        foreach (['app', 'Modules'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if (str_contains($path, '/Tests/') || str_contains($path, '/Migrations/') || str_contains($path, '/Replays/') || in_array($path, self::OWN, true)) {
                    continue;
                }
                $text = (string) file_get_contents($file->getPathname());
                if (str_contains($text, self::KEY) && self::writes($text)) {
                    $found[] = $path;
                }
            }
        }
        sort($found);

        return $found;
    }

    public function test_no_writer_of_the_price_beyond_the_listed_one_the_wallet_files_included(): void
    {
        $this->assertSame(self::BASELINE, $this->writers(dirname(__DIR__, 4)), 'a new writer of configs.one_usd_value_in_coins: change the price through CoinRate::change');
    }

    public function test_each_form_of_a_write_is_caught_and_a_read_is_not(): void
    {
        foreach ([
            'model update' => "\\App\\Models\\Config::query()\n    ->where('name', 'one_usd_value_in_coins')\n    ->update(['value' => \$x]);",
            'updateOrCreate' => "Config::updateOrCreate(['name' => 'one_usd_value_in_coins'], ['value' => 5]);",
            'firstOrCreate' => "Config::firstOrCreate(['name' => \"one_usd_value_in_coins\"], ['value' => 5]);",
            'builder insert' => "DB::table('configs')->insert(['name' => 'one_usd_value_in_coins', 'value' => '5']);",
            'builder updateOrInsert' => "DB::table('configs')->updateOrInsert(['name' => 'one_usd_value_in_coins'], ['value' => 5]);",
            'first then save' => "\$c = Config::where('name', 'one_usd_value_in_coins')->first();\n\$c->value = 5;\n\$c->save();",
            'raw update' => "DB::update(\"UPDATE configs SET value = ? WHERE name = 'one_usd_value_in_coins'\", [5]);",
            'raw insert' => "DB::insert(\"INSERT INTO configs (name, value) VALUES ('one_usd_value_in_coins', ?)\", [5]);",
            'key in a variable' => "\$name = 'one_usd_value_in_coins';\nConfig::where('name', \$name)->update(['value' => 5]);",
            'key in a constant' => "private const KEY = 'one_usd_value_in_coins';",
            'create' => "Config::create(['name' => 'one_usd_value_in_coins', 'value' => 5]);",
            'delete' => "Config::where('name', 'one_usd_value_in_coins')->delete();",
        ] as $form => $code) {
            $this->assertTrue(self::writes($code), $form . ' was not caught');
        }
        foreach ([
            "Config::where('name', 'one_usd_value_in_coins')->value('value');",
            "\$coins = Common::getConfig('one_usd_value_in_coins');",
            "\$c = Config::where('name', 'one_usd_value_in_coins')->first();\nreturn (float) \$c->value;",
        ] as $code) {
            $this->assertFalse(self::writes($code), 'a read was flagged: ' . $code);
        }
    }
}
