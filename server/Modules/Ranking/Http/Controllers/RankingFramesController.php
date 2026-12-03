<?php

namespace Modules\Ranking\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\AppIconFile;
use App\Support\AppIcons;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * The podium frames of the ranking page (Ranking > Podium frames): one row for each board, three places in it. The pictures are the app icons the feature
 * declares (`ranking.frame.<board>.<place>`, slots.app_icons); the picture is judged and kept by the base's own code (AppIcons::store: the ratio, the width,
 * the size), this screen only draws them and names the permission. A key that is not a frame of this feature is refused, so the screen cannot write another
 * icon.
 */
class RankingFramesController extends Controller
{
    public const PERMISSION = 'ranking.frames.manage';

    /** the icons this page writes: the frames and the backgrounds of the boards */
    public const PREFIXES = ['ranking.frame.', 'ranking.background.'];

    private static function mine(string $key): bool
    {
        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function authorizeFrames(): void
    {
        $admin = Admin::user();
        abort_unless($admin && ($admin->can('*') || $admin->can(self::PERMISSION)), 403);
    }

    /** @return list<array{row:string,title:string,icons:list<array<string,mixed>>}> */
    private function rows(): array
    {
        $rows = [];
        foreach (AppIcons::declared() as $key => $entry) {
            if (self::mine($key)) {
                $row = (string) ($entry['row'] ?? $key);
                $rows[$row]['row'] = $row;
                $rows[$row]['title'] = __($row);
                $rows[$row]['icons'][] = $entry;
            }
        }
        foreach ($rows as &$row) {
            usort($row['icons'], fn ($a, $b) => ($a['order'] ?? 100) <=> ($b['order'] ?? 100));
        }

        return array_values($rows);
    }

    public function index(Content $content)
    {
        $this->authorizeFrames();

        return $content
            ->title(__('Podium frames'))
            ->body(view('ranking::frames', ['rows' => $this->rows(), 'uploads' => AppIcons::uploads()]));
    }

    public function update(Request $request)
    {
        $this->authorizeFrames();
        $files = $request->file('icons');
        $files = is_array($files) ? array_filter($files, fn ($f) => $f instanceof UploadedFile && $f->isValid()) : [];

        $saved = 0;
        $refused = [];
        foreach ($files as $key => $file) {
            if (! self::mine((string) $key)) {
                continue;
            }
            try {
                AppIcons::store((string) $key, $file);
                $saved++;
            } catch (\InvalidArgumentException $e) {
                $refused[] = e(AppIcons::entry((string) $key)['label'] ?? (string) $key) . ': ' . self::reason($e->getMessage(), AppIcons::entry((string) $key));
            }
        }
        if ($files === []) {
            admin_toastr(__('Choose a picture for at least one icon'), 'error');
        } elseif ($saved > 0) {
            admin_toastr(__('Icons saved'), 'success');
        }
        if ($refused !== []) {
            admin_toastr(__('These pictures were not saved:') . ' ' . implode('; ', $refused), 'error');
        }

        return back();
    }

    public function reset(Request $request)
    {
        $this->authorizeFrames();
        $key = (string) $request->input('key');
        abort_unless(self::mine($key), 404);
        try {
            AppIcons::reset($key);
            admin_toastr(__('The icon went back to the picture bundled in the app'), 'success');
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        return back();
    }

    private static function reason(string $code, ?array $entry): string
    {
        $ratio = is_array($entry['ratio'] ?? null) ? $entry['ratio'] : null;

        return match ($code) {
            'too_large' => __('The file is larger than the limit'),
            'format' => __('This file type is not supported'),
            'animated' => __('An animated picture is not allowed'),
            'ratio' => __('The ratio is wrong: :ratio is required', ['ratio' => ($ratio[0] ?? '?') . ':' . ($ratio[1] ?? '?')]),
            'size' => __('The picture must be from :min to :max pixels wide', ['min' => $entry['min_width'] ?? AppIconFile::MIN_SIDE, 'max' => $entry['max_width'] ?? AppIconFile::MAX_SIDE]),
            default => __('The file could not be read'),
        };
    }
}
