<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;

class RedisService
{

    public function get($key)
    {
        $data = Redis::get($key);
        return $data;

    }

    public function update($key, mixed $value)
    {
        Redis::set($key, ($value));
    }





    public function updateUnSerialize($key, mixed $value)
    {
        Redis::set($key, serialize($value));
    }

}
