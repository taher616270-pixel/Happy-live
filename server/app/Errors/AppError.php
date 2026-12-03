<?php

declare(strict_types=1);

namespace App\Errors;

use LogicException;
use Exception;

/**
 * Throw this where an endpoint used to build `Common::apiResponse(false, 'some text', null, 422)` by hand:
 *
 *     throw AppError::of;
 *
 * The exception handler turns it into the one error body of the API (see ApiResponseService::error): success=false, ok=false, code,
 * message in the user's language, data, paginates, and `fields` when it carries per-field problems. The HTTP status is the code's own
 * unless the call site needs another (an old endpoint whose status the installed apps already read).
 *
 * A code nobody declared is a bug in the calling code: it throws LogicException where a developer would see it (testing, local) and
 * answers common.server_error, with the code in the log, in production.
 */
class AppError extends Exception
{
    /**
     * @param array<string, scalar>        $vars
     * @param array<string, list<string>>  $fields per-field messages (validation)
     */
    private function __construct(
        public readonly string $errorCode,
        public readonly array $vars = [],
        public readonly ?int $httpStatus = null,
        public readonly array $fields = [],
        public readonly mixed $data = null,
    ) {
        parent::__construct($errorCode);
    }

    /**
     * @param array<string, scalar>        $vars
     * @param array<string, list<string>>  $fields
     */
    public static function of(string $code, array $vars = [], ?int $status = null, array $fields = [], mixed $data = null): self
    {
        if (! ErrorCatalog::has($code)) {
            if (app()->environment(['local', 'testing'])) {
                throw new LogicException("AppError code '{$code}' is not declared: add it to ErrorCatalog::BASE, or to the feature's slots.errors.");
            }
            \Illuminate\Support\Facades\Log::error('Undeclared AppError code', ['code' => $code]);

            return new self('common.server_error');
        }

        return new self($code, $vars, $status, $fields, $data);
    }

    /** the 422 body for a failed validator: `common.validation`, its first message as the text, every field's messages in `fields` */
    public static function validation(\Illuminate\Contracts\Support\MessageProvider $errors): \Illuminate\Http\JsonResponse
    {
        $bag = $errors->getMessageBag();

        return \App\Services\Http\ApiResponseService::error('common.validation', [], 422, null, $bag->toArray(), $bag->first());
    }

    /** the body the handler would answer with, for a call site that returns instead of throws (inside a try/catch that would swallow the throw) */
    public function response(): \Illuminate\Http\JsonResponse
    {
        return \App\Services\Http\ApiResponseService::error($this->errorCode, $this->vars, $this->status(), $this->data, $this->fields);
    }

    public function status(): int
    {
        return $this->httpStatus ?? ErrorCatalog::status($this->errorCode);
    }
}
