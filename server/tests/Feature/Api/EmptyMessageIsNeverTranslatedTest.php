<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Helpers\Common;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A response with no message says "" and never the translator's answer to an empty key: on a server whose language file answers an empty
 * key with a whole array, (every empty-message response) went out with the language file as its `message`.
 */
final class EmptyMessageIsNeverTranslatedTest extends TestCase
{
    use DatabaseTransactions;

    private function emptyKeyAnswersAnArray(): void
    {
        // the shape that broke a base-only install: the translator holds something under the empty key
        $translator = app('translator');
        __('Probe Key');                               // loads the JSON group of the locale
        $property = new \ReflectionProperty($translator, 'loaded');
        $property->setAccessible(true);
        $loaded = $property->getValue($translator);
        $loaded['*']['*'][app()->getLocale()][''] = ['Probe Key' => 'Probe Value', 'selected' => 'Selected'];
        $loaded['*']['*'][app()->getLocale()]['Probe Key'] = 'Probe Value';
        $property->setValue($translator, $loaded);
        $this->assertIsArray(__(''), 'the broken shape is reproduced');
    }

    public function test_the_helper_answers_an_empty_message_with_an_empty_string(): void
    {
        $this->emptyKeyAnswersAnArray();

        foreach ([true, false] as $success) {
            $this->assertSame('', Common::apiResponse($success, '', [1])->getData(true)['message']);
            $this->assertSame('', Common::apiResponse($success, null, [1])->getData(true)['message']);
        }
        $this->assertSame('Probe Value', Common::apiResponse(true, 'Probe Key')->getData(true)['message'], 'a real message is still translated');
    }

}
