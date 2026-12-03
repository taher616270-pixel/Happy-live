<?php

declare(strict_types=1);

namespace Modules\WordFilter\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\WordFilter\Entities\SensitiveWord;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The flows over HTTP: the public list (`GET api/bad-words`, every language's words at once, ETag, 304 until an edit moves the stamp),
 * and the one panel screen: a tab per language showing that language's words only, the add form putting the typed lines into the
 * chosen list, and the edit form reading the saved word back.
 */
final class WordFilterHttpTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'wf-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'wf',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = $this->adminRoleId('wf-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['browse', 'create', 'edit', 'show', 'delete'] as $verb) {
            $slug = $verb . '-sensitive-word';
            $perm = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($id);
    }

    private function word(string $lang, string $term, bool $active = true): SensitiveWord
    {
        return SensitiveWord::create(['lang' => $lang, 'term' => $term, 'replacement' => '***', 'is_active' => $active]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DB::table('sensitive_words')->delete();
    }

    public function test_the_list_is_every_language_at_once_public_with_an_etag_and_a_304_until_it_changes(): void
    {
        $this->getJson('api/bad-words')->assertOk()->assertJsonPath('data', []);

        $this->word('en', 'zzbad');
        $this->word('ar', 'سيئة');
        $this->word('hi', 'बुरा');
        $first = $this->getJson('api/bad-words');
        $first->assertOk();
        $this->assertEqualsCanonicalizing(['zzbad', 'سيئة', 'बुरा'], $first->json('data'));
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->getJson('api/bad-words', ['If-None-Match' => $etag])->assertStatus(304);

        $this->word('en', 'another');
        $after = $this->getJson('api/bad-words', ['If-None-Match' => $etag]);
        $after->assertOk();
        $this->assertContains('another', $after->json('data'));
        $this->assertNotSame($etag, $after->headers->get('ETag'));
    }

    public function test_an_inactive_word_and_an_old_row_that_was_never_split_are_not_in_the_list(): void
    {
        $this->word('en', 'sleeping', false);
        DB::table('sensitive_words')->insert(['word' => json_encode(['en' => 'oldshape']), 'replacement' => '***', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->getJson('api/bad-words')->assertOk()->assertJsonPath('data', []);
    }

    public function test_a_tab_shows_the_words_of_its_language_only(): void
    {
        $admin = $this->admin();
        $this->word('en', 'englishonlyword');
        $this->word('ar', 'كلمةعربيةفقط');

        $en = $this->actingAs($admin, 'admin')->get('/admin/sensitive-words?lang=en')->assertOk()->getContent();
        $this->assertStringContainsString('englishonlyword', $en);
        $this->assertStringNotContainsString('كلمةعربيةفقط', $en);
        $this->assertStringContainsString('lang=ar', $en, 'a tab for the other language');

        $ar = $this->actingAs($admin, 'admin')->get('/admin/sensitive-words?lang=ar')->assertOk()->getContent();
        $this->assertStringContainsString('كلمةعربيةفقط', $ar);
        $this->assertStringNotContainsString('englishonlyword', $ar);
    }

    public function test_the_add_form_puts_one_word_per_line_into_the_chosen_list_only_and_skips_what_it_holds(): void
    {
        $admin = $this->admin();
        $this->word('en', 'alreadyhere');
        $this->word('ar', 'firstline');

        $this->actingAs($admin, 'admin')->get('/admin/sensitive-words/create?lang=en')->assertOk()->assertSee('name="terms"', false);

        $this->actingAs($admin, 'admin')->post('/admin/sensitive-words', [
            'lang' => 'en',
            'terms' => "firstline\r\n  second line  \n\nAlreadyHere\nfirstline\n",
        ])->assertRedirect(admin_url('sensitive-words') . '?lang=en');

        $this->assertSame(['alreadyhere', 'firstline', 'second line'], SensitiveWord::query()->where('lang', 'en')->orderBy('term')->pluck('term')->all());
        $this->assertSame(['firstline'], SensitiveWord::query()->where('lang', 'ar')->pluck('term')->all(), 'the Arabic list is untouched');
        $this->assertSame(['en' => 'second line'], SensitiveWord::query()->where('lang', 'en')->where('term', 'second line')->first()->word, 'a written row holds its own word');
        $this->getJson('api/bad-words')->assertJsonFragment(['second line']);
    }

    public function test_the_edit_form_reads_the_word_back_and_saves_it_into_its_own_list(): void
    {
        $admin = $this->admin();
        $row = $this->word('en', 'writtenword');

        $edit = $this->actingAs($admin, 'admin')->get('/admin/sensitive-words/' . $row->id . '/edit')->assertOk()->getContent();
        $this->assertStringContainsString('value="writtenword"', $edit, 'the edit form shows the word already saved');
        $this->actingAs($admin, 'admin')->get('/admin/sensitive-words/' . $row->id)->assertOk();

        $this->actingAs($admin, 'admin')->put('/admin/sensitive-words/' . $row->id, [
            'term' => ' rewritten ', 'replacement' => '###', 'is_active' => 'on',
        ])->assertRedirect(admin_url('sensitive-words') . '?lang=en');

        $row->refresh();
        $this->assertSame(['en', 'rewritten', '###'], [$row->lang, $row->term, $row->replacement]);
        $this->assertSame(['en' => 'rewritten'], $row->word, 'and keeps it with the word on every save');
    }
}
