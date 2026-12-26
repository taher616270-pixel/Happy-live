<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Admin\Controllers\AppFeatureController;
use App\Features\FeatureRegistry;
use App\Features\FirstPartyCatalogue;
use Tests\TestCase;

/**
 * The App Features page titled a feature's card with app_features.name / name_ar. Those are what the install wrote once (the switch slug, or an
 * old "Targets Feature") and nothing rewrites them, so many servers show a name that is not the feature's. The card now takes the feature's own
 * name (feature.json name.key, its lang files, in the reader's language), by its app switch; the row is read only when the feature has none.
 */
final class AppFeatureCardNameTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/card-name-' . bin2hex(random_bytes(5));
        foreach (['Jtcard' => ['jtcard', 'jtcard_switch', true], 'Jtbare' => ['jtbare', null, false]] as $dir => [$slug, $switch, $lang]) {
            mkdir($this->root . '/Modules/' . $dir, 0777, true);
            file_put_contents($this->root . '/Modules/' . $dir . '/feature.json', json_encode(array_filter([
                'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0', 'app_switch' => $switch,
                'name' => ['key' => $slug . '::feature.name'],
            ])));
            if ($lang) {
                foreach (['en' => 'Jt Cards', 'ar' => 'بطاقات جت'] as $locale => $name) {
                    mkdir($this->root . '/Modules/' . $dir . '/Resources/lang/' . $locale, 0777, true);
                    file_put_contents($this->root . '/Modules/' . $dir . '/Resources/lang/' . $locale . '/feature.php', "<?php\n\nreturn ['name' => '{$name}'];\n");
                }
                app('translator')->getLoader()->addNamespace($slug, $this->root . '/Modules/' . $dir . '/Resources/lang');
            }
        }
        file_put_contents($this->root . '/modules_statuses.json', json_encode(['Jtcard' => true, 'Jtbare' => true]));
    }

    protected function tearDown(): void
    {
        $this->rm($this->root);
        parent::tearDown();
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    /** @return array<string,string> */
    private function names(): array
    {
        $method = new \ReflectionMethod(AppFeatureController::class, 'namesBySwitch');
        $method->setAccessible(true);
        $controller = (new \ReflectionClass(AppFeatureController::class))->newInstanceWithoutConstructor();

        return $method->invoke($controller, new FeatureRegistry($this->root . '/Modules', $this->root . '/modules_statuses.json', null, [], FirstPartyCatalogue::none()));
    }

    public function test_the_card_name_is_the_feature_name_by_its_switch_in_the_reader_language(): void
    {
        app()->setLocale('en');
        $this->assertSame('Jt Cards', $this->names()['jtcard_switch'] ?? null);

        app()->setLocale('ar');
        $this->assertSame('بطاقات جت', $this->names()['jtcard_switch'] ?? null);
    }

    public function test_a_feature_whose_files_do_not_answer_its_key_is_left_to_the_stored_row(): void
    {
        app()->setLocale('en');
        $this->assertArrayNotHasKey('jtbare', $this->names());
    }

    public function test_the_card_shows_that_name_and_not_the_stored_row(): void
    {
        $feature = new \App\Models\AppFeature(['name' => 'Targets Feature', 'name_ar' => 'Targets', 'slug' => 'jtcard_switch', 'status' => 1]);
        $card = ['toggle' => 'feature', 'key' => 1, 'label' => null, 'name' => 'Jt Cards', 'icon' => null, 'slug' => 'jtcard_switch',
            'image_url' => null, 'feature' => $feature, 'enabled' => true, 'note' => null, 'services' => []];

        $html = view('admin.app_features_cards', ['cards' => [$card], 'installed' => [], 'marketCard' => null])->render();

        $this->assertStringContainsString('Jt Cards', $html);
        $this->assertStringNotContainsString('Targets Feature', $html);
    }
}
