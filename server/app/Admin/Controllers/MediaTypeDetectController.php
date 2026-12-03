<?php

namespace App\Admin\Controllers;

use App\Services\Media\MediaTypeDetector;
use Illuminate\Http\Request;

/**
 * AJAX endpoint behind admin auth: receives the file the admin just picked
 * (before form submit) and answers with the detected type so the form can
 * show "File format: …" and pre-select the type. Detection here is advisory —
 * the authoritative pass runs again server-side on save.
 */
class MediaTypeDetectController
{
    public function detect(Request $request)
    {
        $file = $request->file('file');

        if (!$file || !$file->isValid()) {
            return response()->json(['type' => null]);
        }

        $type = MediaTypeDetector::detect($file);

        return response()->json([
            'type' => $type,
            'label' => MediaTypeDetector::label($type),
        ]);
    }
}