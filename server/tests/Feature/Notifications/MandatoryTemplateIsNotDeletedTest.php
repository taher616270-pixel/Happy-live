<?php

namespace Tests\Feature\Notifications;

use App\Models\NotificationTemplate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The notifications screen's rows are removed by the generic Delete only with the 'delete-notification' permission (HandleActionPolicy), but a
 * mandatory template of the base - the mail every account gets about itself - is refused by the model whoever holds that permission. A
 * feature's rows go with the feature (NotificationTemplates::removeFeature deletes them through the model).
 */
class MandatoryTemplateIsNotDeletedTest extends TestCase
{
    use DatabaseTransactions;

    private function row(array $over): NotificationTemplate
    {
        $id = DB::table('notification_templates')->insertGetId($over + [
            'key' => 'qa_' . uniqid(), 'audience' => 'user', 'title' => 'T', 'body' => 'B', 'channels' => 'push',
            'enabled' => 1, 'mandatory' => 0, 'editable' => 1, 'sort' => 1, 'feature_slug' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return NotificationTemplate::query()->findOrFail($id);
    }

    public function test_a_mandatory_template_of_the_base_survives_a_delete(): void
    {
        $row = $this->row(['mandatory' => 1]);

        $this->assertFalse($row->delete());
        $this->assertTrue(DB::table('notification_templates')->where('id', $row->id)->exists());
    }

}
