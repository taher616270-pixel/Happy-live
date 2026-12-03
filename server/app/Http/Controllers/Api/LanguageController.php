<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Language;

class LanguageController extends Controller
{
    public function searchLanguage(Request $request)
    {
        $key = $request->q;
        $page = $request->get('page', 1);
        $perPage = 10;
        $language =  Language::selectRaw('name as name, code')
            ->where('is_enabled', true)
            ->where('name', 'like', '%' . $key . '%')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
        return response()->json($language);
    }
}
