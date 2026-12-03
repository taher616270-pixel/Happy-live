<?php

namespace Modules\Moment\Tests\Feature\Admin;

use Encore\Admin\Grid\Column;
use Modules\Moment\Entities\ReportMoment;
use Modules\Moment\Http\Controllers\web\ReportMomentController;
use Tests\TestCase;

/**
 * The moment-report `type` is free text sent by any app user
 * (Modules/Moment/Http/Controllers/ReportController). Translating it for the
 * moderator (voice-room/meow-live-app#101) must not turn it into markup:
 * laravel-admin prints grid display() output as raw HTML, so
 * `<img src=x onerror=...>` would run in the admin session. And a value that
 * names a lang group (`validation`, `auth`) makes __() return an array.
 * No database is touched.
 */
class MomentReportTypeIsEscapedTest extends TestCase
{
    private const PAYLOAD = '<img src=x onerror=alert(1)>';

    /** Renders the column exactly as the grid does: display callback, then fill. */
    private function renderCell($type): string
    {
        Column::setOriginalGridModels(collect([(new ReportMoment())->forceFill(['type' => $type])]));
        $column = new Column('type', 'Type');
        $column->display(fn ($value) => ReportMomentController::categoryCell($value));

        return (string) $column->fill([['type' => $type]])[0]['type'];
    }

    public function test_markup_in_the_type_is_escaped_in_the_grid_cell(): void
    {
        $html = $this->renderCell(self::PAYLOAD);

        $this->assertStringNotContainsString('<img', $html);
        $this->assertSame(e(self::PAYLOAD), $html);
    }

    public function test_a_type_naming_a_lang_group_renders_as_itself(): void
    {
        foreach (['validation', 'auth'] as $group) {
            $this->assertSame($group, $this->renderCell($group));
            $this->assertSame($group, ReportMomentController::categoryText($group));
        }
    }

    public function test_the_stored_arabic_category_reads_in_the_moderators_language(): void
    {
        app()->setLocale('en');
        $this->assertSame('Violence', $this->renderCell('عنف'));
        app()->setLocale('ar');
        $this->assertSame('عنف', $this->renderCell('عنف'));
        app()->setLocale(config('app.locale'));
    }

    public function test_the_grid_and_the_detail_view_go_through_the_guard(): void
    {
        $source = file_get_contents(base_path('Modules/Moment/Http/Controllers/web/ReportMomentController.php'));
        $this->assertStringContainsString("->display(fn (\$type) => self::categoryCell(\$type))", $source);
        $this->assertStringContainsString("->as(fn (\$type) => self::categoryText(\$type))", $source);
    }
}
