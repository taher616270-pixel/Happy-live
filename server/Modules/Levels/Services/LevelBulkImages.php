<?php

declare(strict_types=1);

namespace Modules\Levels\Services;

use App\Support\Uploads\UploadRejected;
use App\Support\Uploads\UploadScopes;
use App\Support\Uploads\Uploads;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Levels\Entities\LevelTier;

/**
 * The bulk creation of a ladder's levels with their images: many pictures at once, each to its own level, by the number in the file name or by the order of the
 * files. A level that exists gets the picture; a level that does not is created with the exp of a curve when the admin asked for one, and refused otherwise.
 * One bad file never stops the others: it comes back in the report with its reason.
 */
final class LevelBulkImages
{
    public const BY_NAME = 'name';

    public const BY_ORDER = 'order';

    public const MAX_LEVEL = 1000;

    public function __construct(private readonly LevelCurveService $curves) {}

    /**
     * @param  list<array{file: UploadedFile, position: int}>  $files  position: the place of the file in the whole selection (0-based), for the order mode
     * @param  array{levels_count: int, first_exp: int, last_exp: int}|null  $curve  the curve that gives the exp of a level that does not exist yet
     * @return list<array{name: string, level: ?int, result: string, reason: ?string}> result: updated | created | failed
     */
    public function apply(int $type, string $mode, int $startLevel, array $files, ?array $curve): array
    {
        $exps = $curve === null ? [] : $this->curves->generateToTarget($curve['levels_count'], $curve['first_exp'], $curve['last_exp']);
        $report = [];
        $seen = [];

        foreach ($files as $item) {
            $file = $item['file'];
            $name = $file->getClientOriginalName();
            $level = $mode === self::BY_ORDER ? $startLevel + $item['position'] : self::levelInName($name);

            if ($level === null || $level < 1 || $level > self::MAX_LEVEL) {
                $report[] = self::row($name, $level, 'failed', __('No level number in the file name'));
                continue;
            }
            if (isset($seen[$level])) {
                $report[] = self::row($name, $level, 'failed', __('Another file of this selection already holds this level'));
                continue;
            }
            $seen[$level] = true;

            try {
                $row = LevelTier::query()->where(['type' => $type, 'level' => $level])->first();
                if ($row === null && ! isset($exps[$level])) {
                    $report[] = self::row($name, $level, 'failed', __('This level does not exist and no curve was given to create it'));
                    continue;
                }

                $path = Uploads::store($file, UploadScopes::get('levels_badges'))->path;
                if ($row !== null) {
                    $row->img = $path;
                    $row->save();
                    $report[] = self::row($name, $level, 'updated');
                } else {
                    LevelTier::query()->create(['type' => $type, 'level' => $level, 'exp' => $exps[$level], 'img' => $path]);
                    $report[] = self::row($name, $level, 'created');
                }
            } catch (ValidationException $e) {
                $report[] = self::row($name, $level, 'failed', implode(' ', $e->validator->errors()->all()));
            } catch (UploadRejected $e) {
                $report[] = self::row($name, $level, 'failed', $e->getMessage());
            } catch (QueryException) {
                $report[] = self::row($name, $level, 'failed', __('This exp is already taken by another level of the ladder'));
            }
        }

        return $report;
    }

    private static function row(string $name, ?int $level, string $result, ?string $reason = null): array
    {
        return ['name' => $name, 'level' => $level, 'result' => $result, 'reason' => $reason];
    }

    /** the first number in a file name (without the extension): level-12.png, 12.webp, lv_012_gold.png are all level 12 */
    public static function levelInName(string $name): ?int
    {
        $stem = pathinfo($name, PATHINFO_FILENAME);

        return preg_match('/\d{1,4}/', $stem, $m) === 1 ? (int) $m[0] : null;
    }
}
