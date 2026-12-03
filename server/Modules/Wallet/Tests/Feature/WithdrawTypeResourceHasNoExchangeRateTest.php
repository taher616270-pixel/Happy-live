<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Http\Resources\WithdrawTypeResource;
use Tests\TestCase;

/**
 * The withdraw method the app reads (WithdrawTypeResource) never carries `exchange_rate`: one price rules every withdrawal (the coin price), and a rate printed per
 * method is a second price a client could read and trust. Held in both shapes the resource takes (a plain array, and an object that has toArray, like a model), with a
 * rate on the method AND on its fields, at the top and nested.
 */
final class WithdrawTypeResourceHasNoExchangeRateTest extends TestCase
{
    private function method(): array
    {
        return [
            'id' => 7, 'name' => 'Bank', 'name_en' => 'Bank', 'image' => null, 'min_value' => 5, 'exchange_rate' => 123.45, 'rate' => 9,
            'fields' => [['id' => 1, 'name' => 'IBAN', 'name_en' => 'IBAN', 'type' => 'text', 'validate' => null, 'exchange_rate' => 3]],
        ];
    }

    /** every key, at every depth */
    private function keys(mixed $value): array
    {
        $out = [];
        foreach ((array) $value as $k => $v) {
            $out[] = (string) $k;
            if (is_array($v) || is_object($v)) {
                $out = array_merge($out, $this->keys($v));
            }
        }

        return $out;
    }

    public function test_the_array_shape_carries_no_exchange_rate(): void
    {
        $out = (new WithdrawTypeResource($this->method()))->toArray(request());

        $this->assertSame(7, $out['id']);
        $this->assertSame(5, $out['min_value'], 'what a client needs is still there');
        $this->assertNotContains('exchange_rate', $this->keys(json_decode(json_encode($out), true)));
    }

    public function test_the_model_shape_carries_no_exchange_rate(): void
    {
        $model = new class ($this->method()) {
            public function __construct(private array $data)
            {
            }

            public function toArray(): array
            {
                return $this->data;
            }
        };

        $out = (new WithdrawTypeResource($model))->toArray(request());

        $this->assertNotContains('exchange_rate', $this->keys(json_decode(json_encode($out), true)));
        $this->assertSame(['id', 'name', 'image', 'min_value', 'fields', 'is_conected'], array_keys($out), 'the exact shape: a new key must be decided, not slipped in');
    }
}
