<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class UploadLinkController extends Controller
{
    /**
     * Hand the app a one-shot URL to upload a file to.
     *
     * Media lives on this deployment's own disk, so there is no bucket to
     * pre-sign against. The app gets a temporary SIGNED route on this server,
     * PUTs the raw bytes to it, and LocalUploadController writes them to the
     * 'public' disk under the same object name — served at /storage/<name>.
     */
    public function uploadLink(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|string|max:100',
            'size' => 'nullable|integer|min:0',
            // the receiver accepts [A-Za-z0-9_-./] only (LocalUploadController), so a longer or stranger folder was refused at the PUT anyway
            'folder' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+(\/[A-Za-z0-9_-]+)*\/?$/'],
        ]);

        $filename = $request->input('name');
        $filetype = $request->input('type');
        $folder = 'pre-sign';

        if (!empty($request->folder)) {
            $folder = $request->folder;
        }

        // The client's own filename can be any script (an Arabic phone sends
        // a trimmed clip named with the month spelled in Arabic); the receiver
        // only accepts ASCII, so it is normalised here rather than travelling
        // into the signed URL. See App\Support\UploadObjectName.
        $uniqueFilename = \App\Support\UploadObjectName::build($folder, (string) $filename, (string) $filetype);

        return response()->json([
            'upload_url' => \App\Helpers\LocalUpload::uploadUrl($uniqueFilename),
            'name'       => $uniqueFilename,
        ]);
    }
}
