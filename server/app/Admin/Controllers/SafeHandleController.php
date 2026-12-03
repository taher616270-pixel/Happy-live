<?php

namespace App\Admin\Controllers;

use Encore\Admin\Actions\GridAction;
use Encore\Admin\Actions\Response;
use Encore\Admin\Actions\RowAction;
use Encore\Admin\Controllers\HandleController as BaseHandleController;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The executor every panel's `_handle_action_` runs, with one change from the vendor.
 *
 * The vendor turns any Exception thrown by an action into a toast carrying getMessage()
 * (Response::withException), so a database error reached the operator verbatim -
 * `Array to string conversion (Connection: mysql, SQL: insert into ...)` - and an
 * Error (TypeError, null dereference) skipped the catch altogether. Here the message
 * crosses to the client only for the exceptions an action throws on purpose:
 *   - ValidationException (its field messages), as the vendor already did;
 *   - exactly \Exception or \RuntimeException, which is how the actions refuse in words
 *     the operator is meant to read (`new \Exception(__('admin.deny'))`) - never a
 *     subclass: QueryException extends RuntimeException in PHP, and so do other
 *     exceptions whose text is library internals;
 *   - one that opts in by implementing ToastsItsMessage.
 * Everything else, and any such message that still carries SQL or connection text, is
 * report()ed and answered with a generic toast.
 *
 * The flow below is the vendor's handleAction(), unchanged but for the catch.
 */
class SafeHandleController extends BaseHandleController
{
    /** Text that only a log should carry: database, connection, file system, stack and secret fragments. */
    private const INTERNALS = '/SQLSTATE|\bSQL:|Connection:|Connection refused|\.php\b|\/var\/www|vendor\/|Stack trace|Bearer\s|App\\\\/i';

    public function handleAction(Request $request)
    {
        $action = $this->resolveActionInstance($request);

        $model = null;
        $arguments = [];

        if ($action instanceof GridAction) {
            $model = $action->retrieveModel($request);
            $arguments[] = $model;
        }

        if (! $action->passesAuthorization($model)) {
            return $action->failedAuthorization();
        }

        if ($action instanceof RowAction) {
            $action->setRow($model);
        }

        try {
            $response = $action->validate($request)->handle(
                ...$this->resolveActionArgs($request, ...$arguments)
            );
        } catch (Throwable $exception) {
            return $this->toast($exception)->send();
        }

        if ($response instanceof Response) {
            return $response->send();
        }
    }

    protected function toast(Throwable $exception): Response
    {
        // laravel-admin's toastr prints the message as HTML, and a message an action builds
        // can carry what the operator typed: every message that crosses is escaped here.
        if ($exception instanceof ValidationException) {
            return Response::withException(new \Exception(e(collect($exception->errors())->flatten()->implode("\n"))));
        }

        if ($this->messageIsMeantForTheOperator($exception)) {
            return Response::withException(new \Exception(e($exception->getMessage())));
        }

        app(ExceptionHandler::class)->report($exception);

        return Response::withException(new \Exception(e(__('api_responses.something_went_wrong'))));
    }

    private function messageIsMeantForTheOperator(Throwable $exception): bool
    {
        if ($exception instanceof QueryException) {
            return false;
        }

        // abort(403, '...') inside handle(): a message written for the client. 5xx is not.
        $meant = in_array(get_class($exception), [\Exception::class, \RuntimeException::class], true)
            || $exception instanceof ToastsItsMessage
            || ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500);

        return $meant && ! preg_match(self::INTERNALS, $exception->getMessage());
    }
}
