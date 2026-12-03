<?php

namespace App\Admin\Controllers;

use App\Http\Controllers\Controller;
use App\Jobs\ImportTranslationSheetJob;
use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\Language;
use App\Support\I18n\Sheet\SheetRejected;
use App\Support\I18n\Sheet\TranslationSheet;
use App\Support\I18n\TranslationRejected;
use App\Support\I18n\TranslationRows;
use App\Support\I18n\TranslationStats;
use App\Support\I18n\TranslationWriter;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * I18N-5: the translation screens - the texts of the app, of the panel and of the admin-written content, one language at a time, written by
 * hand; the spreadsheet door.
 *
 * Every action checks ITS OWN gate in the controller (abort 403, which an Ajax caller and a test both see as a response), never by
 * hiding a button: browse-translations to look, edit-translations to change a text, export-translations and
 * import-translations for the sheets.
 */
class TranslationController extends Controller
{
    private const PER_PAGE = 20;   // a page a phone can hold (50 rows with a textarea each was 10,880px tall at 390)

    /** the page sizes the pager offers (the pager is always there, so the list visibly is a page at a time) */
    public const PAGE_SIZES = [20, 50, 100];

    private const FILTERS = TranslationRows::FILTERS;

    public function home(Request $request, Content $content)
    {
        $this->allow('browse-translations');

        [$language, $scope, $filter] = $this->selection($request);
        $group = is_string($request->query('group')) ? $request->query('group') : '';
        $groups = $scope === 'content'
            ? DB::table('translation_keys')->where('kind', 2)->where('status', TranslationKey::STATUS_ACTIVE)->whereNotNull('context')->distinct()->orderBy('context')->pluck('context')->all()
            : [];
        $perPage = in_array((int) $request->query('per_page'), self::PAGE_SIZES, true) ? (int) $request->query('per_page') : self::PER_PAGE;
        $rows = $this->rows($language, $scope, $filter, is_string($request->query('q')) ? $request->query('q') : '', in_array($group, $groups, true) ? $group : '', $perPage);

        return $content->title(__('translations_screen.title'))->body(view('admin.translations.home', [
            'languages' => Language::query()->orderBy('sort_order')->orderBy('id')->get(['code', 'name', 'native_name']),
            'language' => $language, 'scope' => $scope, 'filter' => $filter, 'filters' => self::FILTERS, 'group' => in_array($group, $groups, true) ? $group : '', 'groups' => $groups, 'q' => is_string($request->query('q')) ? $request->query('q') : '',
            'rows' => $rows,
            'can' => $this->abilities(),
            'sourceLanguage' => \App\Support\I18n\TranslationText::SOURCE_LANGUAGE,
        ]));
    }

    public function saveValue(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $this->allow('edit-translations');
        $data = $request->validate(['key_id' => 'required|integer', 'language' => 'required|string|max:10', 'text' => 'present|nullable|string|max:20000', 'scope' => 'required|in:app,panel,content']);
        $data['text'] = (string) ($data['text'] ?? '');

        try {
            $value = TranslationWriter::save(TranslationKey::query()->findOrFail($data['key_id']), $data['language'], $data['text'], TranslationValue::ORIGIN_MANUAL, Admin::user()->id);
        } catch (TranslationRejected $e) {
            $message = __('translations_screen.refused', ['codes' => implode(', ', $e->codes)]);
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $message], 422);
            }

            return back()->withErrors(['text' => $message])->withInput();
        }
        \App\Support\I18n\TranslatableRegistry::writeThrough(TranslationKey::query()->findOrFail($data['key_id']), $data['language'], $value->text);
        TranslationStats::recompute();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => __('translations_screen.saved'), 'value_id' => $value->id]);
        }

        return back()->with('status', __('translations_screen.saved'));
    }

    public function export(Request $request)
    {
        $this->allow('export-translations');
        $data = $request->validate([
            'language' => 'required|string|max:10', 'scope' => 'required|in:all,app,panel,content', 'format' => 'required|in:xlsx,csv',
            'filter' => 'nullable|in:' . implode(',', self::FILTERS), 'q' => 'nullable|string|max:200', 'group' => 'nullable|string|max:255',
        ]);

        $path = tempnam(sys_get_temp_dir(), 'i18n');
        try {
            TranslationSheet::export($data['language'], $data['scope'], $data['format'], $path, (string) ($data['filter'] ?? 'all'), (string) ($data['q'] ?? ''), (string) ($data['group'] ?? ''));
        } catch (SheetRejected) {
            @unlink($path);
            abort(422);
        }

        // a file, never a page: the browser saves it (attachment) and the panel's page-by-page loading never sees its bytes
        $mime = $data['format'] === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8';

        return response()->download($path, "translations-{$data['language']}-{$data['scope']}.{$data['format']}", ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff'], 'attachment')->deleteFileAfterSend(true);
    }

    public function importForm(Request $request, Content $content)
    {
        $this->allow('import-translations');
        [$language, $scope] = $this->selection($request);

        return $content->title(__('translations_screen.import'))->body(view('admin.translations.import', [
            'language' => $language, 'languageName' => $this->languageName($language), 'scope' => $scope,
            'report' => null, 'reportName' => $request->query('report'),
        ]));
    }

    public function import(Request $request, Content $content)
    {
        $this->allow('import-translations');
        $data = $request->validate([
            'language' => 'required|string|max:10', 'scope' => 'required|in:all,app,panel,content', 'mode' => 'required|in:preview,apply',
            'sheet' => 'required|file|max:5120',
        ]);
        $upload = $request->file('sheet');

        try {
            // the kind of file is decided by its bytes, never by its name
            $head = (string) file_get_contents($upload->getRealPath(), false, null, 0, 4);
            $extension = str_starts_with($head, "PK\x03\x04") ? 'xlsx' : 'csv';

            if ($data['mode'] === 'preview') {
                $report = TranslationSheet::import($upload->getRealPath(), $data['language'], $data['scope'], true, Admin::user()->id);

                return $content->title(__('translations_screen.import'))->body(view('admin.translations.import', [
                    'language' => $data['language'], 'languageName' => $this->languageName($data['language']), 'scope' => $data['scope'], 'report' => $report, 'reportName' => null,
                ]));
            }

            // the check of the file's shape happens now, so a refused sheet is told to the person instead of sitting in a queue
            TranslationSheet::import($upload->getRealPath(), $data['language'], $data['scope'], true, Admin::user()->id);
            $name = Str::random(24);
            $upload->storeAs('i18n-sheets', "{$name}.{$extension}", 'local');
            ImportTranslationSheetJob::dispatch("i18n-sheets/{$name}.{$extension}", $data['language'], $data['scope'], Admin::user()->id);

            return redirect(admin_url('translations/import?' . http_build_query(['report' => $name . '.' . $extension, 'language' => $data['language'], 'scope' => $data['scope']])))->with('status', __('translations_screen.import_done'));
        } catch (\Throwable $e) {
            // only our own refusals have a message written to be read; anything else is logged and answered generically
            if (get_class($e) !== SheetRejected::class) {
                report($e);

                return back()->withErrors(['sheet' => __('translations_screen.refused', ['codes' => 'sheet'])]);
            }

            return back()->withErrors(['sheet' => $e->getMessage()]);
        }
    }

    public function report(string $name)
    {
        $this->allow('import-translations');
        abort_unless(preg_match('/^[A-Za-z0-9]{24}\.(xlsx|csv)$/', $name) === 1, 404);

        $path = "i18n-sheets/{$name}.report.json";
        $disk = app(\Illuminate\Contracts\Filesystem\Factory::class)->disk('local');
        abort_unless($disk->exists($path), 404);

        return response()->json(json_decode((string) $disk->get($path), true));
    }

    // -- internals ------------------------------------------------------------------------------------------------------

    private function languageName(string $code): string
    {
        $row = Language::query()->where('code', $code)->first(['name', 'native_name']);

        return $row ? trim($row->native_name ?: $row->name) : $code;
    }

    /** for the buttons a screen offers; the actions do not rely on it, they call allow() */
    private function may(string $slug): bool
    {
        $user = Admin::user();

        return $user !== null && ($user->can($slug) || $user->isAdministrator());
    }

    /** the gate of every action: its own named permission, or the platform administrator; refused with a 403 (never a hidden button) */
    private function allow(string $slug): void
    {
        abort_unless(Admin::user()->can($slug) || Admin::user()->isAdministrator(), 403);
    }

    /** @return array<string, bool> what the buttons on the screen may offer; the actions check again themselves */
    private function abilities(): array
    {
        return [
            'edit' => $this->may('edit-translations'), 'export' => $this->may('export-translations'), 'import' => $this->may('import-translations'),
        ];
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function selection(Request $request): array
    {
        $language = is_string($request->query('language')) ? $request->query('language') : '';
        if (preg_match(Language::CODE_PATTERN, $language) !== 1 || ! Language::query()->where('code', $language)->exists()) {
            $language = Language::query()->where('is_default', false)->where('is_enabled', true)->orderBy('sort_order')->orderBy('id')->value('code') ?? Language::defaultCode();
        }
        $scope = in_array($request->query('scope'), ['app', 'panel', 'content'], true) ? (string) $request->query('scope') : 'app';
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? (string) $request->query('filter') : 'all';

        return [$language, $scope, $filter];
    }

    private function rows(string $language, string $scope, string $filter, string $search, string $group = '', int $perPage = self::PER_PAGE)
    {
        $query = TranslationRows::query($language, $scope, $filter, $search, $group)
            ->select('k.id as key_id', 'k.key_text', 'k.source_text', 'k.sensitive', 'k.context', 'v.id as value_id', 'v.text', 'v.origin', 'v.reviewed', 'v.quarantined', 'v.source_hash', 'k.source_hash as key_hash')
            // what still needs a translation first, then in the order the keys were created
            ->when($language !== \App\Support\I18n\TranslationText::SOURCE_LANGUAGE, fn ($q) => $q->orderByRaw("(v.id IS NULL OR v.text = '') DESC"))
            ->orderBy('k.id');

        return $query->paginate($perPage)->withQueryString();
    }
}
