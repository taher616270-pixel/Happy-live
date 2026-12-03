<?php

namespace App\Support;

/**
 * One place that understands the "5,9" batch id laravel-admin sends on a
 * grid's bulk delete.
 *
 * Encore\Admin\Form::destroy() does explode(',', $id) and deletes every id with
 * no scope check of its own. A scope guard written as `where('id', $id)` sees
 * the whole string '5,9', and MySQL compares an integer column against it by
 * truncating to 5 - so a batch of {own},{foreign} passed the guard and the
 * foreign row was deleted with it. Every guard that sits in front of
 * destroy()/parent::destroy() must therefore run once per id.
 *
 * Two rules keep the guard and the vendor looking at the SAME rows:
 *  - an id is a plain positive integer (^[1-9][0-9]*$). Anything else
 *    (whitespace, "+5", "05", "5abc", "٥", control bytes) is a 404, because
 *    MySQL would coerce some of those to a real row the guard never looked at;
 *  - the vendor is handed normalize(), the de-duplicated canonical list - not
 *    the raw string - so "7,7" cannot soft-delete a row and then force-delete
 *    it on the second pass.
 */
final class BatchIds
{
    /**
     * The ids a destroy would act on: split on ',', empty parts dropped,
     * de-duplicated, each one a positive integer. Anything else aborts 404.
     *
     * @return list<string>
     */
    public static function split($id): array
    {
        // Portal scope plan, step 0: what an id is lives in Ids (one regex, 18-digit cap), not here.
        return array_map('strval', Ids::list($id));
    }

    /**
     * The canonical batch to hand the vendor: "7,7,9" -> "7,9". 404 when empty.
     */
    public static function normalize($id): string
    {
        return Ids::normalize($id);
    }

    /**
     * Run a multi-write destroy as one unit. Form::destroy() catches its own
     * exceptions and answers {status:false}, so a failure on the 2nd id of a
     * batch leaves the 1st already deleted; that response is treated as a
     * failure here and everything done inside $work is rolled back.
     */
    public static function atomically(callable $work)
    {
        \Illuminate\Support\Facades\DB::beginTransaction();

        try {
            $response = $work();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\DB::rollBack();

            throw $e;
        }

        $data = is_object($response) && method_exists($response, 'getData') ? (array) $response->getData(true) : [];

        if (($data['status'] ?? true) === false) {
            \Illuminate\Support\Facades\DB::rollBack();

            return $response;
        }

        \Illuminate\Support\Facades\DB::commit();

        return $response;
    }

    /**
     * Run $guard($singleId) for every id in the batch. Throws (the guard's own
     * abort / ModelNotFoundException) on the first id that is out of scope, so
     * nothing is written. 404 when there is no id at all.
     */
    public static function each($id, callable $guard): void
    {
        Ids::each($id, fn (int $one) => $guard((string) $one));
    }
}
