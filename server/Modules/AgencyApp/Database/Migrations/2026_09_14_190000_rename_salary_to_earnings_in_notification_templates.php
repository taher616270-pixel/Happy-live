<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Salary" out of the three agency notification templates, "earnings" in.
 *
 * There is no salary in this product. A target is reached and earnings land on
 * it — in rooms, in agencies, everywhere. The three templates below are the
 * only notification_translations rows that still called that money a salary,
 * and one of them (`target`) is the exact sentence sent at the moment a target
 * is achieved, which is the moment the rule describes.
 *
 * WHY A MIGRATION AND NOT ONLY THE SEEDER
 * NotificationSeeder writes these rows with DB::table()->insert() and its two
 * truncate() calls are commented out, so editing the seeder changes nothing on
 * an install that already ran it — every live client. Re-running the seeder is
 * not an option either: notifications.key is UNIQUE at the database level, so
 * the very first insertGetId() aborts the whole seeder on a populated install.
 * The file edit therefore only reaches installs that seed from here.
 *
 * MEASURED BEFORE WRITING, 2026-09-14: all five live installs (the demo and four
 * clients) hold ZERO rows in `notifications` and zero in
 * `notification_translations`. NotificationSeeder is registered nowhere —
 * DatabaseSeeder does not call it and no deploy step does — so it has never
 * run in production and the templates are an empty table everywhere. That
 * makes this migration a no-op on every client TODAY, and that is the honest
 * reason it is still here: the panel (NotificationsTemplatesController /
 * SettingsController::store_notification_templates) can create these rows, and
 * the seeder can be wired up or run by hand on a fresh install, and either
 * route would otherwise put the old wording back into a database this
 * migration has already passed over.
 *
 * WHAT IT DOES NOT TOUCH
 * Only the `message` column, only on rows whose message is byte-for-byte the
 * shipped text, and only for the three keys named below. `{value}`, `{reason}`,
 * `{agency}` and `{salary}` are substitution keys read by CustomNotification —
 * NOT display text — so they are carried through untouched, `{salary}`
 * included. Nothing here parses or rewrites a number. `title` is left alone: on
 * these three rows it is either a translated word with no salary in it
 * (`target`) or empty (the two transfer rows).
 *
 * The equality guard is what makes this idempotent and what makes it safe: a
 * second run finds no row equal to the old text and updates nothing, and a row
 * an owner already edited from the panel is not equal either, so their wording
 * survives. That is deliberate — a blind REPLACE() over the table would have
 * rewritten panel-authored copy and any other key that happens to contain the
 * word.
 *
 * SCOPE OF LANGUAGES, MEASURED
 * The seeder only ever wrote four rows per notification: en, ar, hi and 'tu'.
 * Note 'tu', not 'tr' — the languages table (and the panel form, which builds
 * its fields from Language::enabledCodes()) uses 'tr', so those Turkish rows
 * are orphans the panel cannot display or edit. They are still translated here
 * because they are the rows that exist; correcting the code itself would move
 * rows between languages and belongs in its own change. `id` and `ur` have no
 * rows on these notifications at all, so there is nothing to rename for them.
 *
 * The runtime path is not this table. CustomNotification::target() and the
 * agency transfer paths read resources/lang/<code>/api.php, which was already
 * converted to earnings everywhere except ar's `target` line — that line still
 * holds an untranslated English sentence and is reported separately.
 */
return new class extends Migration
{
    /**
     * notification key => language => [shipped text, replacement].
     *
     * The replacements mirror resources/lang/<code>/api.php, the wording
     * already in production, so the panel template and the sent message read
     * the same. Arabic `target` is the one that had no converted counterpart
     * to mirror (its lang line is untranslated English), so it is written here
     * in the same phrasing as the other two Arabic rows.
     */
    private const RENAMES = [
        'target' => [
            'en' => [
                'Congrats! you achieve new target in {agency} your salary now is {salary}',
                'Congrats! you achieve new target in {agency} your earnings now is {salary}',
            ],
            'ar' => [
                'مبروك! لقد حققت هدفًا جديدًا في {agency} راتبك الآن هو {salary}',
                'مبروك! لقد حققت هدفًا جديدًا في {agency} أرباحك الآن هي {salary}',
            ],
            'hi' => [
                'बधाई हो! आपने {agency} में नया लक्ष्य हासिल कर लिया है, अब आपका वेतन {salary} है',
                'बधाई हो! आपने {agency} में नया लक्ष्य हासिल कर लिया है, अब आपकी कमाई {salary} है',
            ],
            'tu' => [
                'Tebrikler! {agency} şirketinde yeni bir hedefe ulaştınız. Maaşınız artık {salary}',
                'Tebrikler! {agency} şirketinde yeni bir hedefe ulaştınız. Kazancınız artık {salary}',
            ],
        ],

        'accept_request_sallary' => [
            'en' => [
                'Your salary transfer request with value {value}  has been accepted',
                'Your earnings transfer request with value {value}  has been accepted',
            ],
            'ar' => [
                ' تم قبول طلبك الخاص بتحويل الراتب والذي يبلغ قيمه {value} ',
                ' تم قبول طلبك الخاص بتحويل الأرباح والذي يبلغ قيمه {value} ',
            ],
            'hi' => [
                'आपका {value} मूल्य वाला वेतन स्थानांतरण अनुरोध स्वीकार कर लिया गया है',
                'आपका {value} मूल्य वाला कमाई स्थानांतरण अनुरोध स्वीकार कर लिया गया है',
            ],
            'tu' => [
                '{value} tutarındaki maaş transfer talebiniz kabul edildi',
                '{value} tutarındaki kazanç transfer talebiniz kabul edildi',
            ],
        ],

        'denied_request_sallary' => [
            'en' => [
                'Your request for salary transfer with value: {value} was rejected for reason: {reason}',
                'Your request for earnings transfer with value: {value} was rejected for reason: {reason}',
            ],
            'ar' => [
                'تم رفض طلبك الخاص بتحويل الراتب الذي يبلغ قيمته {value} وذالك لسبب {reason}',
                'تم رفض طلبك الخاص بتحويل الأرباح الذي يبلغ قيمته {value} وذالك لسبب {reason}',
            ],
            'hi' => [
                'आपका वेतन हस्तांतरण का अनुरोध, जिसका मूल्य {value} है, इस कारण से अस्वीकृत कर दिया गया है: {reason}',
                'आपका कमाई हस्तांतरण का अनुरोध, जिसका मूल्य {value} है, इस कारण से अस्वीकृत कर दिया गया है: {reason}',
            ],
            'tu' => [
                '{value} değerindeki maaş transferi talebiniz şu nedenle reddedildi: {reason}',
                '{value} değerindeki kazanç transferi talebiniz şu nedenle reddedildi: {reason}',
            ],
        ],
    ];

    public function up(): void
    {
        $this->restate(0, 1);
    }

    /**
     * Symmetric: the same equality guard, the two texts swapped. A row already
     * carrying the old wording, or edited since, is left where it is.
     */
    public function down(): void
    {
        $this->restate(1, 0);
    }

    private function restate(int $from, int $to): void
    {
        if (!Schema::hasTable('notifications') || !Schema::hasTable('notification_translations')) {
            return;
        }

        $touched = [];

        foreach (self::RENAMES as $key => $languages) {
            $notificationId = DB::table('notifications')->where('key', $key)->value('id');

            if (!$notificationId) {
                continue;
            }

            foreach ($languages as $language => $texts) {
                $changed = DB::table('notification_translations')
                    ->where('notification_id', $notificationId)
                    ->where('language', $language)
                    ->where('message', $texts[$from])
                    ->update(['message' => $texts[$to], 'updated_at' => now()]);

                if ($changed) {
                    $touched[$key] = true;
                }
            }
        }

        $this->rewarmCache(array_keys($touched));
    }

    /**
     * Notification::saved() keeps a Cache::put($key, translations) copy and the
     * seeder re-warms every key when it finishes. Nothing reads that copy today,
     * but leaving a stale one behind is how a future reader gets served the word
     * this migration exists to remove.
     */
    private function rewarmCache(array $keys): void
    {
        foreach ($keys as $key) {
            $notificationId = DB::table('notifications')->where('key', $key)->value('id');

            if (!$notificationId) {
                continue;
            }

            // hasMany with no ordering: MySQL hands a plain table scan back in id
            // order. Pinned explicitly so the cached copy is not at the mercy of
            // the storage engine.
            $translations = DB::table('notification_translations')
                ->where('notification_id', $notificationId)
                ->orderBy('id')
                ->get()
                ->map(static function ($row) {
                    $row = (array) $row;

                    // The ONE invisible thing the model added here: Eloquent casts
                    // both timestamps to Carbon, so toArray() serialises them as
                    // ISO-8601. DB::table returns the raw 'Y-m-d H:i:s' string. Left
                    // alone, the cached copy would differ in shape from the one
                    // Notification::saved() writes for the very same row.
                    foreach (['created_at', 'updated_at'] as $column) {
                        $row[$column] = isset($row[$column])
                            ? Carbon::parse($row[$column])->toJSON()
                            : null;
                    }

                    return $row;
                })
                ->all();

            Cache::forever($key, $translations);
        }
    }
};
