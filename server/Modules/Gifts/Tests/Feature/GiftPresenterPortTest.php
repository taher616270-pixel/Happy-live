<?php

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use Modules\Gifts\Support\Gifts\GiftPresenter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Gifts\Entities\GiftLog;
use Modules\Gifts\Http\Resources\ReceiverGiftLogResource;
use Modules\Gifts\Http\Resources\SenderGiftLogResource;
use Modules\Gifts\Services\EloquentGiftPresenter;
use Tests\TestCase;

/**
 * The agencies, the salary filter, the emoji catalogue and the PK event show gift rows through Modules\Gifts\Support\Gifts\GiftPresenter and never
 * name a gift resource: with the gifts on they get exactly what the resources gave, without them they get empty lists.
 */
class GiftPresenterPortTest extends TestCase
{
    use DatabaseTransactions;

    private function row(User $user, string $relation): GiftLog
    {
        $log = new GiftLog();
        $log->setRelation($relation, $user);
        $log->setAttribute('exp', 70);

        return $log;
    }

    public function test_the_gifts_feature_answers_the_port_and_the_answer_is_what_the_resources_gave(): void
    {
        $this->assertInstanceOf(EloquentGiftPresenter::class, app(GiftPresenter::class));
        $star = User::factory()->create(['name' => 'presenter-star']);
        $hero = User::factory()->create(['name' => 'presenter-hero']);
        $presenter = app(GiftPresenter::class);

        $this->assertSame(
            json_encode(ReceiverGiftLogResource::collection([$this->row($star, 'receiver')])),
            json_encode($presenter->receivers([$this->row($star, 'receiver')])),
        );
        $this->assertSame(
            json_encode(SenderGiftLogResource::collection([$this->row($hero, 'sender')])),
            json_encode($presenter->senders([$this->row($hero, 'sender')])),
        );
        $this->assertStringContainsString('presenter-star', json_encode($presenter->receivers([$this->row($star, 'receiver')])));
    }

    public function test_no_other_feature_names_a_gift_resource(): void
    {
        $root = dirname(__DIR__, 4);
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/Modules", \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if ($file->getExtension() !== 'php' || str_contains($path, '/Modules/Gifts/') || str_contains($path, '/Modules/LuckyGifts/') || str_contains($path, '/Tests/') || str_contains($path, '/vendor/')) {
                continue;
            }
            if (str_contains((string) file_get_contents($path), 'Modules' . chr(92) . 'Gifts' . chr(92) . 'Http' . chr(92) . 'Resources' . chr(92))) {
                $hits[] = substr($path, strlen($root) + 1);
            }
        }

        $this->assertSame([], $hits);
    }
}
