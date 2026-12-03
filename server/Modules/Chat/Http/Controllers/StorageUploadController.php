<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class StorageUploadController extends Controller
{
    public function chatVideo(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'type' => 'required|string',
            'folder' => 'nullable|string'
        ]);

        $filename = $request->input('name');
        $filetype = $request->input('type');
        $folder = $request->folder ?? 'pre-sign';

        $uniqueFilename = \App\Support\UploadObjectName::build($folder, (string) $filename, (string) $filetype);

        if ($request->user()) {
            \Modules\Chat\Support\ChatUploads::record((int) $request->user()->id, $uniqueFilename);
        }

        return response()->json([
            'upload_url' => \App\Helpers\LocalUpload::uploadUrl($uniqueFilename),
            'delete_url' => \App\Helpers\LocalUpload::deleteUrl($uniqueFilename),
            'name'       => $uniqueFilename,
        ]);
    }
}
