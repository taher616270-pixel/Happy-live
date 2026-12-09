<?php

namespace Modules\AgencyApp\Tests\Concerns;

/**
 * A characterization pin (agencies split plan, card 0): the whole output of a screen or an endpoint for a fixed world, kept in
 * Tests/Fixtures/pins/<name>.json, so a move or a split of the code behind it shows any change - one key, one figure, one order.
 *
 * What differs from run to run is replaced before the comparison: the row ids and the public ids of the world (passed in by the test,
 * replaced only where the value is exactly one of them) and the application's URL. A pin is recorded on purpose only:
 * AGENCIES_PIN_RECORD=1 writes the file and marks the test incomplete; a normal run compares and never writes.
 */
trait ComparesToAPin
{
    /**
     * @param  array<int|string, string>  $ids  value => placeholder (the world's ids and uids)
     */
    protected function assertMatchesPin(string $name, mixed $actual, array $ids = []): void
    {
        $path = dirname(__DIR__) . '/Fixtures/pins/' . $name . '.json';
        $json = json_encode($this->normalizeForPin($actual, $ids), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n";

        if (getenv('AGENCIES_PIN_RECORD') === '1') {
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }
            file_put_contents($path, $json);
            $this->markTestIncomplete("pin {$name} recorded: review it and commit it");
        }

        $this->assertFileExists($path, "pin {$name} was never recorded (AGENCIES_PIN_RECORD=1, then review the file)");
        $this->assertSame(str_replace("\r\n", "\n", (string) file_get_contents($path)), $json, "the output of {$name} changed: if the change is meant, record the pin again and say why in the commit");
    }

    /**
     * An id is replaced only under a key that names an id (id, uid, *_id, *Id, *_by_admin, *_by_app): a small id of a fresh database (1, 2) must not replace a type or
     * a status of the same value. A text that is one of the world's values (a uid, a name) is replaced wherever it is.
     *
     * @param  array<int|string, string>  $ids
     */
    private function normalizeForPin(mixed $value, array $ids, int|string|null $key = null): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $item) {
                $out[$k] = $this->normalizeForPin($item, $ids, $k);
            }

            return $out;
        }
        $idKey = is_string($key) && preg_match('/(^u?id$|_id$|Id$|^id_|_by_admin$|_by_app$)/', $key) === 1;
        if (($idKey && (is_int($value) || (is_string($value) && ctype_digit($value)))) || (is_string($value) && $value !== '' && ! ctype_digit($value))) {
            foreach ($ids as $id => $placeholder) {
                if ((string) $value === (string) $id) {
                    return $placeholder;
                }
            }
        }
        if (is_string($value)) {
            $url = rtrim((string) config('app.url'), '/');

            return $url === '' ? $value : str_replace($url, '{app_url}', $value);
        }

        return $value;
    }
}
