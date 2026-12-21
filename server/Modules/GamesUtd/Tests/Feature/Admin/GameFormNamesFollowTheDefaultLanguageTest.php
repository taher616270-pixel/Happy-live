<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Admin;

use App\Models\Language;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\GamesUtd\Entities\AllGame;
use Modules\GamesUtd\Http\Controllers\Web\AllGameController;
use Modules\GamesUtd\Http\Resources\AllGameResource;
use Tests\TestCase;

/**
 * A game's name is ONE box in the panel's default language and the only required text; the other languages come from
 * the translation page. The old name_en column is a legacy mirror, not a second box.
 */
final class GameFormNamesFollowTheDefaultLanguageTest extends TestCase
{
    use DatabaseTransactions;

    private function defaultIs(string $code): void
    {
        DB::table('languages')->delete();
        foreach (['en', 'ar'] as $c) {
            DB::table('languages')->insert([
                'code' => $c, 'name' => $c, 'native_name' => $c, 'direction' => 'LTR',
                'is_enabled' => 1, 'is_default' => $c === $code ? 1 : 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Language::flushRegistry();
    }

    /** @return array<string, array<mixed>> column => its rules, from the real form the controller builds */
    private function fields(): array
    {
        $form = (new \ReflectionMethod(AllGameController::class, 'form'))->invoke(app(AllGameController::class));
        $out = [];
        foreach ($form->builder()->fields() as $field) {
            $out[$field->column()] = in_array($field->column(), ['name', 'name_en'], true) ? $field->getRules() : [];
        }

        return $out;
    }

    public function test_the_form_has_one_name_box_and_no_english_twin_box(): void
    {
        $fields = $this->fields();

        $this->assertArrayHasKey('name', $fields);
        $this->assertArrayNotHasKey('name_en', $fields, 'the English name is a translation, not a second required box');
    }

    public function test_the_one_name_is_required_and_whatever_the_default_language_is(): void
    {
        foreach (['ar', 'en'] as $default) {
            $this->defaultIs($default);
            $rules = $this->fields()['name'];

            $this->assertFalse(Validator::make(['name' => null], ['name' => $rules])->passes(), "an empty name is refused (default {$default})");
            $this->assertTrue(Validator::make(['name' => 'Ludo'], ['name' => $rules])->passes());
        }
    }

    public function test_a_game_is_saved_with_the_name_alone_and_the_api_answers_the_translation_of_the_readers_language(): void
    {
        $this->defaultIs('ar');
        $game = AllGame::create(['custom_id' => 'form-' . uniqid(), 'name' => 'لودو', 'type' => AllGame::TYPE_UTD_GAMES]);
        $key = \App\Support\I18n\ContentKeys::ensure('all_games', $game->id, 'name', 'لودو');
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'en', 'text' => 'Ludo', 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);

        app()->setLocale('en');
        $this->assertSame('Ludo', (new AllGameResource($game->fresh()))->toArray(request())['name']);
        app()->setLocale('ar');
        $this->assertSame('لودو', (new AllGameResource($game->fresh()))->toArray(request())['name']);
    }
}
