<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Vip\Support\LevelPictures;
use Tests\TestCase;

/**
 * Adam's N4 (final review 11-05): the delete of a level removed whatever text sat in `img` and `background_img`. The panel's disk also holds
 * what other features keep there, so only a path the panel's own upload could have written (a plain path under the image or the file folder)
 * is a picture of the level. The rule is the store's (WarePictures), kept here because VIP stands without the store.
 */
final class LevelPicturesRuleTest extends TestCase
{
    // a class with no transaction around it is one that may commit: the base then snapshots and restores the database around the class
    use DatabaseTransactions;

    /** the whole list in one test: every test boots the application, and the list is a pure function of the path and the two folder names */
    public function test_a_plain_path_under_the_image_or_the_file_folder_is_an_upload(): void
    {
        foreach (['images/abc123.png', 'files/badge_9f2.svga', 'images/ovip/abc.png'] as $path) {
            $this->assertTrue(LevelPictures::isAnUpload($path), $path);
        }
    }

    public function test_anything_else_is_not_an_upload(): void
    {
        $paths = [
            'a folder of another feature' => 'chat/x.jpg',
            'a bare name' => '1.png',
            'climbing out of images/' => 'images/../chat/x.jpg',
            'a leading slash' => '/images/x.png',
            'a dot part' => 'images/./x.png',
            'a hidden name' => 'images/.htaccess',
            'an empty part' => 'images//x.png',
            'only the folder' => 'images/',
            'backslashes' => 'images/a\\..\\..\\chat\\x.jpg',
            'a control character' => "files/a\x01b.png",
            'a folder that only starts like images/' => 'images-old/x.png',
            'empty' => '',
        ];
        foreach ($paths as $why => $path) {
            $this->assertFalse(LevelPictures::isAnUpload($path), "{$why}: " . json_encode($path));
        }
    }

    public function test_the_uploads_among_two_columns_are_each_listed_once_and_the_rest_dropped(): void
    {
        $this->assertSame(['images/a.png'], LevelPictures::uploadsAmong(['images/a.png', 'images/a.png', null, '', 'chat/x.jpg', 7]));
        $this->assertSame(['files/b.svga', 'images/a.png'], LevelPictures::uploadsAmong(['files/b.svga', 'chat/x.jpg', 'images/a.png']));
    }
}
