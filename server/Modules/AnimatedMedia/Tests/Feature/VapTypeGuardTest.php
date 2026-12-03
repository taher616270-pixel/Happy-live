<?php

namespace Modules\AnimatedMedia\Tests\Feature;

use App\Admin\Support\MediaTypeForm;
use Encore\Admin\Form;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

/** A new file whose bytes are a known other kind is refused when saved as "vap" (nuo 1729, snapy 1177/1178, nuo 1451). */
class VapTypeGuardTest extends TestCase
{
    private function save(string $fixture, string $posted): ?string
    {
        $path = __DIR__ . '/../fixtures/' . $fixture;
        $file = new UploadedFile($path, $fixture, null, null, true);

        $model = new class extends \Illuminate\Database\Eloquent\Model {};
        $form = Mockery::mock(Form::class);
        $form->shouldReceive('input')->with('img2')->andReturn($file);
        $form->shouldReceive('input')->with('image_type')->andReturn($posted);
        $form->shouldReceive('input')->with('image_type', Mockery::any())->andReturnNull();
        $form->shouldReceive('model')->andReturn($model);

        return MediaTypeForm::resolveOnSaving($form, 'img2', 'image_type');
    }

    public function test_a_plain_mp4_saved_as_vap_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->save('sample.mp4', 'vap');
    }

    public function test_an_svga_saved_as_vap_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->save('sample.svga', 'vap');
    }

    public function test_a_real_vap_saved_as_vap_passes(): void
    {
        $this->assertSame('vap', $this->save('sample.vap-in-avc1.mp4', 'vap'));
    }
}
