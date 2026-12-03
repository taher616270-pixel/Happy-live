<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Illuminate\Http\JsonResponse;

/**
 * The panel's one way to tell the administrator something happened: a toast, whether the page was reached by a redirect (flash) or by
 * an ajax submit (JSON). Both carry the same four things - type (success|error|warning|info), the text, the stable error `code` when it
 * is an error that has one, and where to go next - and the panel's toast component (window.adminToast) reads them the same way.
 *
 * `admin_toast()` is the flash side, on top of the vendor's admin_toastr (no second mechanism); `json()` is the ajax side.
 */
final class Toast
{
    public const TYPES = ['success', 'error', 'warning', 'info'];

    /** flash for the next page; the code rides in the toastr options so the component can show it */
    public static function flash(string $message, string $type = 'success', ?string $code = null): void
    {
        admin_toastr($message, self::type($type), $code !== null ? ['code' => $code] : []);
    }

    /**
     * What an ajax submit answers with: `status` is the old boolean the panel's scripts already read, `redirect` is where a successful
     * save wants the browser to go (instead of a 302 the XHR would follow invisibly).
     */
    public static function json(string $message, string $type = 'success', ?string $code = null, ?string $redirect = null, ?int $status = null): JsonResponse
    {
        $type = self::type($type);
        $body = ['status' => $type !== 'error', 'type' => $type, 'code' => $code, 'message' => $message];
        if ($redirect !== null) {
            $body['redirect'] = $redirect;
        }

        return response()->json($body, $status ?? ($type === 'error' ? 422 : 200));
    }

    private static function type(string $type): string
    {
        return in_array($type, self::TYPES, true) ? $type : 'info';
    }
}
