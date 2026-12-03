<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Unit\I18n;

use Modules\VoiceRooms\Services\RoomModeService;
use PHPUnit\Framework\TestCase;

/**
 * The Room Modes tab of the panel draws each mode as __(label) (RoomSettingsController::index): every label in RoomModeService::MODES must have
 * an Arabic text in the module's panel file, or the Arabic panel shows the raw English name.
 */
final class RoomModeLabelsArabicInPanelTest extends TestCase
{
    public function test_every_mode_label_has_an_arabic_text_in_the_panel_file(): void
    {
        $ar = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/Resources/lang/ar.json'), true);
        $this->assertIsArray($ar);

        $missing = [];
        foreach (RoomModeService::MODES as $id => $mode) {
            $text = $ar[$mode['label']] ?? null;
            if (! is_string($text) || $text === '' || $text === $mode['label'] || preg_match('/\p{Arabic}/u', $text) !== 1) {
                $missing[] = $id . ': ' . $mode['label'];
            }
        }

        $this->assertSame([], $missing, 'Modes with no Arabic panel text: ' . implode(', ', $missing));
    }

    public function test_the_fold_title_translates_a_stored_name_too_and_the_input_keeps_the_stored_value(): void
    {
        $view = (string) file_get_contents(dirname(__DIR__, 3) . '/Resources/views/admin/room_settings.blade.php');

        $this->assertStringContainsString('<x-panel.fold :title="__($mode[' . "'name'" . '] ?: $mode[' . "'title'" . '])">', $view);
        $this->assertStringContainsString('value="{{ $mode[' . "'name'" . '] }}"', $view);
    }
}
