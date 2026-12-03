<?php

namespace App\Services\Http;

use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

/**
 * Extracted from App\Helpers\Common.
 * Moved verbatim.
 * Common::apiResponse/paginationData/getPaginates/paginate are
 * now one-line delegators to this class.
 */
class ApiResponseService
{
    /**
     * The message of a response in the user's language. An empty message stays "" and is never put through the translator: the
     * translator answers an empty key with whatever sits under it (a whole language file on a server that holds one), and that
     * went out as the `message` of every response that has none.
     */
    private static function text($message): string
    {
        if ($message === null || $message === '') {
            return '';
        }
        $translated = __($message);

        return is_string($translated) ? $translated : (string) $message;
    }

    /**
     * THE error body of the API: the four keys every installed app already reads (success, message, data, paginates), plus what a
     * code adds - `ok` (always false), `code` (stable, for the app's logic) and `fields` (per-field messages, only when there are any).
     * Nothing already there changes: a client that never heard of `code` behaves as before.
     *
     * @param array<string, scalar>        $vars
     * @param array<string, list<string>>  $fields
     * @param string|null                  $message text that is not catalogued (a validator's first message, an exception that carries
     *                                              its own words); the catalogued message is used when it is null
     */
    public static function error(string $code, array $vars = [], ?int $status = null, mixed $data = null, array $fields = [], ?string $message = null)
    {
        $body = [
            'success'   => false,
            'message'   => $message !== null && $message !== '' ? __($message, $vars) : \App\Errors\ErrorCatalog::message($code, $vars),
            'data'      => $data,
            'paginates' => null,
            'ok'        => false,
            'code'      => $code,
        ];
        if ($fields !== []) {
            $body['fields'] = $fields;
        }

        return response()->json($body, $status ?? \App\Errors\ErrorCatalog::status($code));
    }

    public static function apiResponse(bool $success, $message, $data = null, $statusCode = null, $paginates = null, $paginationKey = null)
    {
        if ($statusCode === null) {
            $statusCode = $success ? 200 : 422;
        }
        $resourceData = null;
        $paginationData = null;

        // Check if data is a collection directly or a paginated resource
        if ($paginationKey === null) {
            if ($data instanceof \Illuminate\Http\Resources\Json\AnonymousResourceCollection) {
                $resourceData = $data->resource;

                if (
                    $resourceData instanceof LengthAwarePaginator ||
                    $resourceData instanceof Paginator ||
                    $resourceData instanceof CursorPaginator
                ) {
                    $paginationData = self::paginationData($resourceData);
                    $data = $resourceData->getCollection();
                }
            } elseif (
                $resourceData instanceof LengthAwarePaginator ||
                $resourceData instanceof Paginator ||
                $resourceData instanceof CursorPaginator
            ) {
                $paginationData = self::paginationData($data);
                $data = $data->getCollection();
            }
        }
        // Check if data contains the pagination key and it's paginated
        elseif (isset($data[$paginationKey])) {
            $dataForPagination = $data[$paginationKey];

            if ($dataForPagination instanceof \Illuminate\Http\Resources\Json\AnonymousResourceCollection) {
                $resourceData = $dataForPagination->resource;

                if (
                    $resourceData instanceof LengthAwarePaginator ||
                    $resourceData instanceof Paginator ||
                    $resourceData instanceof CursorPaginator
                ) {
                    $paginationData = self::paginationData($resourceData);
                    $data[$paginationKey] = $dataForPagination->getCollection();
                }
            } elseif (
                $resourceData instanceof LengthAwarePaginator ||
                $resourceData instanceof Paginator ||
                $resourceData instanceof CursorPaginator
            ) {
                $paginationData = self::paginationData($dataForPagination);
                $data[$paginationKey] = $dataForPagination->getCollection();
            }
        }
        if ($paginates) {

            foreach ($paginates as $paginationKey => $paginationCollection) {
                if (
                    $paginationCollection instanceof LengthAwarePaginator ||
                    $paginationCollection instanceof Paginator ||
                    $paginationCollection instanceof CursorPaginator
                ) {

                    $paginationData = self::paginationData($paginationCollection);
                    $data[$paginationKey] = $paginationCollection->getCollection();
                }
            }
        }


        return response()->json(
            [
                'success'   => $success,
                'message'   => self::text($message),
                'data'      => $data,
                'paginates' => $paginationData,
            ],
            $statusCode
        );
    }

    // Pagination data formatting function remains unchanged
    public static function paginationData($data): ?array
    {
        if ($data instanceof LengthAwarePaginator) {
            return [
                'meta' => [
                    'current_page'  => $data->currentPage(),
                    'from'          => $data->firstItem(),
                    'last_page'     => $data->lastPage(),
                    'path'          => $data->path(),
                    'per_page'      => $data->perPage(),
                    'to'            => $data->lastItem(),
                    'total'         => $data->total(),
                ],
                'links' => [
                    'first' => $data->url(1),
                    'last'  => $data->url($data->lastPage()),
                    'prev'  => $data->previousPageUrl(),
                    'next'  => $data->nextPageUrl(),
                ]
            ];
        }

        if ($data instanceof Paginator) {
            return [
                'meta' => [
                    'current_page'  => $data->currentPage(),
                    'from'          => $data->firstItem(),
                    'path'          => $data->path(),
                    'per_page'      => $data->perPage(),
                    'to'            => $data->lastItem(),
                    'last_page'     => null,
                    'total'         => null,
                ],
                'links' => [
                    'first' => null,
                    'last'  => null,
                    'prev'  => $data->previousPageUrl(),
                    'next'  => $data->nextPageUrl(),
                ]
            ];
        }

        if ($data instanceof CursorPaginator) {
            return [
                'meta' => [
                    'per_page'      => $data->perPage(),
                    'path'          => $data->path(),
                    'next_cursor'   => optional($data->nextCursor())->encode(),
                    'prev_cursor'   => optional($data->previousCursor())->encode(),
                ],
                'links' => [
                    'prev'  => $data->previousPageUrl(),
                    'next'  => $data->nextPageUrl(),
                ]
            ];
        }

        return null;
    }

    public static function getPaginates($collection)
    {
        $isLengthAware = $collection instanceof LengthAwarePaginator;

        return [
            'per_page' => $collection->perPage(),
            'path' => $collection->path(),
            'total' =>  $isLengthAware ? $collection->total() : null,
            'current_page' => $collection->currentPage(),
            'next_page_url' => $collection->nextPageUrl(),
            'previous_page_url' => $collection->previousPageUrl(),
            'last_page' =>  $isLengthAware ? $collection->lastPage() : null,
            'has_more_pages' => $collection->hasMorePages(),
            'from' => $collection->firstItem(),
            'to' => $collection->lastItem(),
        ];
    }

    public static function paginate($req, $data)
    {
        if ($req->pp) {
            return static::getPaginates($data);
        }
        return null;
    }
}
