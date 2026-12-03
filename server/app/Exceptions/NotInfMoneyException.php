<?php

namespace App\Exceptions;

use Exception;

/**
 * The one exception every conditional debit throws on a refused spend (a balance that cannot cover the amount). It is the base's, so the engine of the
 * withdrawal and any feature can catch it without naming the feature that owns the balance. The wallet's name of it (Modules\Wallet\Exceptions\NotInfMoneyException)
 * is an alias of this very class, not a subclass: a catch by either name catches a throw by the other.
 *
 * $required/$available are optional so every `throw new NotInfMoneyException('some message')` keeps compiling; the ones that can cheaply know the numbers
 * pass them, and the unified `required`/`available` fields of the client answer are made from them.
 *
 * An empty $message means the sentence every other balance refusal uses, so a catch that echoes getMessage() never answers an empty message. The feature that
 * owns the balances gives the translated sentence (`describeAnEmptyMessageWith`); with none, the plain one.
 */
class NotInfMoneyException extends Exception implements \App\Admin\Controllers\ToastsItsMessage
{
    public const DEFAULT_MESSAGE = 'Insufficient balance';

    /** @var (callable(): string)|null */
    private static $emptyMessage = null;

    public readonly ?int $required;

    public readonly ?int $available;

    public function __construct(string $message = '', ?int $required = null, ?int $available = null)
    {
        parent::__construct($message !== '' ? $message : (self::$emptyMessage ?? static fn (): string => self::DEFAULT_MESSAGE)());

        $this->required = $required;
        $this->available = $available;
    }

    /** @param  (callable(): string)|null  $sentence  the sentence of an empty message, translated by the feature that owns the balances (null: the plain one) */
    public static function describeAnEmptyMessageWith(?callable $sentence): void
    {
        self::$emptyMessage = $sentence;
    }
}
