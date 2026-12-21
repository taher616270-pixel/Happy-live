<?php

namespace Modules\GamesUtd\Tests\Feature\Admin;

use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Encore\Admin\Form;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Walks every create form of the panel and posts each mandatory field empty. */
class EveryCreateFormRefusesEmptyFieldsTest extends TestCase
{
    use ActsInThePanel;

    /**
     * The portal controllers build forms that pin the tenant, so the scan builds them as the root account of their
     * own portal and every other form as the platform admin.
     *
     * @return array<string, int> actor => admin_users id
     */
    private function actors(): array
    {
        $country = DB::table('countries')->insertGetId(['name' => 'country-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $actors = ['admin' => $this->login('admin')];
        $actors['country'] = $this->login('country', ['country_id' => $country]);
        $actors['region'] = $this->login('region', ['country_id' => 0]);
        // The BD portal's form pins the signed-in BD, so it is built as a BD.
        $actors['bd'] = $this->login('bd', ['country_id' => $country]);
        $region = DB::table('regions')->insertGetId(['name' => 'region-' . uniqid(), 'manager_id' => $actors['region'], 'created_at' => now(), 'updated_at' => now()]);
        DB::table('region_countries')->insert(['region_id' => $region, 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return $actors;
    }

    private function actAs(int $adminId): void
    {
        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::findOrFail($adminId));
    }

    /**
     * Every admin screen with a store route: its form is built as a create would, and an absent or blank input must
     * fail on every required field. A form the scan cannot build or validate fails the test by name.
     */
    #[\PHPUnit\Framework\Attributes\Group('needs:AdminPositions')]
    #[\PHPUnit\Framework\Attributes\Group('needs:Bd')]
    #[\PHPUnit\Framework\Attributes\Group('needs:AgencyApp')]
    #[\PHPUnit\Framework\Attributes\Group('needs:Gifts')]
    public function test_every_create_form_refuses_an_empty_input_on_its_mandatory_fields(): void
    {
        $this->requireFeatures('AdminPositions', 'Bd', 'AgencyApp', 'Gifts');
        $actors = $this->actors();

        $checked = 0;
        $withMandatory = 0;
        $unenforced = [];
        $skipped = [];
        $seen = [];
        $branchForms = 0;
        $branchesWithMandatory = 0;
        $branchUnenforced = [];
        $hiddenDemanded = [];

        foreach (Route::getRoutes() as $route) {
            $action = $route->getAction('controller');
            if (!in_array('POST', $route->methods(), true) || !is_string($action) || !str_ends_with($action, '@store')) {
                continue;
            }

            $class = ltrim(explode('@', $action)[0], '\\');
            if (isset($seen[$class]) || !class_exists($class) || !method_exists($class, 'form')) {
                continue;
            }
            $seen[$class] = true;
            $this->actAs(match (true) {
                // The country carousel pins the signed-in country.
                str_starts_with($class, 'Modules\\AdminPositions\\Country\\'), str_starts_with($class, 'Modules\\Banners\\Admin\\Controllers\\Country') => $actors['country'],
                str_starts_with($class, 'Modules\\AdminPositions\\Region\\') => $actors['region'],
                str_starts_with($class, 'App\\Bd\\'), str_starts_with($class, 'Modules\\Bd\\Http\\Controllers\\Portal\\') => $actors['bd'],
                default => $actors['admin'],
            });

            // The store request as the router hands it over: several forms read request()->route().
            $request = \Illuminate\Http\Request::create('/' . ltrim($route->uri(), '/'), 'POST', []);
            $route->bind($request);
            $request->setRouteResolver(fn () => $route);
            app()->instance('request', $request);

            try {
                $formMethod = new \ReflectionMethod($class, 'form');
                $formMethod->setAccessible(true);
                $form = $formMethod->invoke(app($class));
            } catch (\Throwable $e) {
                $skipped[$class] = get_class($e) . ': ' . $e->getMessage();
                continue;
            }

            if (!$form instanceof Form) {
                continue;
            }
            $checked++;

            try {
                $this->checkBranches($class, $form, $branchesWithMandatory, $branchUnenforced, $hiddenDemanded) && $branchForms++;
            } catch (\Throwable $e) {
                $skipped[$class] = 'branches: ' . get_class($e) . ': ' . $e->getMessage();
            }

            try {
                $mandatory = \App\Admin\Support\RequiredOnCreate::mandatoryColumns($form);
                if ($mandatory === []) {
                    continue;
                }
                $withMandatory++;

                // Blank as a browser sends it: null for a scalar input, [null] for a multi-value one.
                $blank = [];
                foreach (\App\Admin\Support\RequiredOnCreate::mandatoryFields($form) as $field) {
                    $multi = $field instanceof \Encore\Admin\Form\Field\MultipleSelect || $field instanceof \Encore\Admin\Form\Field\Tags;
                    \Illuminate\Support\Arr::set($blank, $field->column(), $multi ? [null] : null);
                }
                $inputs = ['absent' => [], 'blank' => $blank];
                $messages = array_map(fn (array $input) => $form->validationMessages($input), $inputs);
            } catch (\Throwable $e) {
                $skipped[$class] = get_class($e) . ': ' . $e->getMessage();
                continue;
            }
            foreach ($messages as $kind => $bag) {
                foreach ($mandatory as $column) {
                    if (!$bag || !$bag->has($column)) {
                        $unenforced[] = "{$class}::{$column} ({$kind})";
                    }
                }
            }
        }

        $this->assertGreaterThan(50, $checked, 'the scan must actually build the create forms');
        $this->assertGreaterThan(20, $withMandatory, 'and find forms with mandatory fields');
        $this->assertSame([], $unenforced, "mandatory on create but an empty POST passes:\n" . implode("\n", $unenforced));
        // The number of forms with when() branches depends on the installed features; this only proves that the scan
        // ran.
        $this->assertGreaterThanOrEqual(1, $branchForms, 'the scan must find the create forms with when() branches');
        $this->assertGreaterThanOrEqual(1, $branchesWithMandatory, 'and branches that carry mandatory fields');
        $this->assertSame([], $hiddenDemanded, "a create that picks one branch is refused on a field of a hidden branch (the browser disables those):\n" . implode("\n", $hiddenDemanded));
        $this->assertSame([], $branchUnenforced, "mandatory in the branch that was picked but a blank passes:\n" . implode("\n", $branchUnenforced));

        // A form the scan cannot build or validate fails by name instead of being passed over.
        $this->assertSame([], $skipped, 'forms the ratchet could not check');
    }

    /** A branch on an empty list never opens (`in`) or never closes (`notIn`): the scan still checks the others. */
    public function test_the_scan_checks_the_other_branches_of_a_form_with_an_empty_list(): void
    {
        $this->login('admin');
        app()->instance('request', \Illuminate\Http\Request::create('/admin/questions', 'POST'));

        $form = new Form(new class extends \Illuminate\Database\Eloquent\Model { protected $table = 'questions'; });
        $form->select('kind', 'kind')->options(['a' => 'a'])
            ->when('in', [], fn (Form $form) => $form->text('never', 'never')->rules('required'))
            ->when('in', ['a'], fn (Form $form) => $form->text('chosen', 'chosen')->rules('required'))
            ->when('notIn', [], fn (Form $form) => $form->text('always', 'always')->rules('required'));
        $form->multipleSelect('tags', 'tags')->options(['a' => 'a'])
            ->when('oneIn', [], fn (Form $form) => $form->text('never_of_tags', 'never_of_tags')->rules('required'))
            ->when('oneIn', ['a'], fn (Form $form) => $form->text('chosen_of_tags', 'chosen_of_tags')->rules('required'));

        $withMandatory = 0;
        $unenforced = [];
        $hiddenDemanded = [];
        $this->assertTrue($this->checkBranches('a form with an empty list', $form, $withMandatory, $unenforced, $hiddenDemanded));

        $this->assertSame(3, $withMandatory, 'the two chosen branches and the one that is always open');
        $this->assertSame([], $unenforced);
        $this->assertSame([], $hiddenDemanded);
    }

    /**
     * Every when() branch of a create form, picked one at a time the way the browser submits it: the parent carries a
     * value that opens the branch, and nothing of any other branch is sent. The required fields of the open branch
     * must fail blank; no field of a hidden branch may be demanded.
     *
     * The branches are read off the form's field list here, so the check does not trust the code it checks.
     *
     * @return bool whether the form has branches at all
     */
    private function checkBranches(string $class, Form $form, int &$withMandatory, array &$unenforced, array &$hiddenDemanded): bool
    {
        $groups = [];
        $outsideColumns = [];
        $open = [];
        // A group's parent is the nearest earlier field of its column in the SAME enclosing group, because one column
        // may be the parent in several branches.
        $parents = [];
        foreach ($form->fields() as $field) {
            if ($field instanceof \Encore\Admin\Form\Field\CascadeGroup) {
                $dependency = (fn () => $this->dependency)->call($field);
                $scope = $open === [] ? null : end($open);
                $condition = null;
                foreach (array_reverse($parents) as $parent) {
                    if ($parent['column'] === $dependency['column'] && $parent['scope'] === $scope
                        && isset($parent['conditions'][$dependency['index']])) {
                        $condition = $parent['conditions'][$dependency['index']];
                        break;
                    }
                }
                $this->assertNotNull($condition, "{$class}: no parent field found for the when() group on {$dependency['column']}");
                $key = count($groups);
                $groups[$key] = ['column' => $dependency['column'], 'condition' => $condition, 'columns' => []];
                $open[] = $key;
                continue;
            }
            if ($open !== [] && $field instanceof \Encore\Admin\Form\Field\Html
                && (fn () => $this->plain === true && $this->html === '</div>')->call($field)) {
                array_pop($open);
                continue;
            }
            if (!is_string($field->column()) || $field->column() === '') {
                continue;
            }
            $conditions = (fn () => $this->conditions ?? [])->call($field);
            if ($conditions !== []) {
                $parents[] = ['column' => $field->column(), 'scope' => $open === [] ? null : end($open), 'conditions' => $conditions];
            }
            if ($open === []) {
                $outsideColumns[$field->column()] = true;
            }
            foreach ($open as $key) {
                $groups[$key]['columns'][$field->column()] = true;
            }
        }
        if ($groups === []) {
            return false;
        }

        // Each branch is picked open and picked closed: a value that opens no branch must not demand the fields of
        // the closed one.
        $picks = [];
        foreach ($groups as $group) {
            $condition = $group['condition'];
            // An empty list (a select with no options on this server): no value opens `in`, no value closes `notIn`.
            $empty = $condition['value'] === [];
            if (!$empty || !in_array($condition['operator'], ['in', 'oneIn'], true)) {
                $picks[] = [$group['column'], $this->valueOpening($condition['operator'], $condition['value']), $group];
            }
            if (!$empty || !in_array($condition['operator'], ['notIn', 'oneNotIn'], true)) {
                $picks[] = [$group['column'], $this->valueClosing($condition['operator'], $condition['value']), null];
            }
        }

        foreach ($picks as [$parent, $value, $group]) {
            $input = [];
            \Illuminate\Support\Arr::set($input, $parent, $value);
            $label = $class . ' [' . json_encode($input) . ']';
            $bag = $form->validationMessages($input);

            $shown = [];
            foreach ($groups as $other) {
                $opened = $other['column'] === $parent
                    && $this->opens($other['condition'], $value);
                if ($opened) {
                    $shown += $other['columns'];
                }
            }

            if ($group !== null) {
                $mandatory = array_intersect(
                    \App\Admin\Support\RequiredOnCreate::mandatoryColumns($form, $input),
                    array_keys($group['columns'])
                );
                foreach ($mandatory as $column) {
                    if (!$bag || !$bag->has($column)) {
                        $unenforced[] = "{$label}::{$column}";
                    }
                }
                if ($mandatory !== []) {
                    $withMandatory++;
                }
            }

            // The picked parent was sent, so an error on it judges its own value.
            foreach ($groups as $other) {
                foreach (array_keys($other['columns']) as $column) {
                    if ($column !== $parent && !isset($shown[$column]) && !isset($outsideColumns[$column]) && $bag && $bag->has($column)) {
                        $hiddenDemanded[$label . '::' . $column] = "{$label}::{$column}";
                    }
                }
            }
        }

        $hiddenDemanded = array_values($hiddenDemanded);

        return true;
    }

    /** Whether a picked value opens a branch; an operator not modelled here counts as opening it. */
    private function opens(array $condition, $picked): bool
    {
        $value = $condition['value'];

        return match ($condition['operator']) {
            '=' => !is_array($picked) && $picked == $value,
            '!=' => !is_array($picked) && $picked != $value,
            'in' => !is_array($picked) && in_array($picked, $value),
            'notIn' => !is_array($picked) && !in_array($picked, $value),
            'oneIn' => $value !== [],
            default => true,
        };
    }

    private function valueClosing(string $operator, $value)
    {
        return match ($operator) {
            '!=' => $value,
            'notIn' => $value[0],
            'has', 'oneIn' => ['none-of-them'],
            'oneNotIn' => [$value[0]],
            default => 'none-of-them',
        };
    }

    private function valueOpening(string $operator, $value)
    {
        return match ($operator) {
            '=', '>=', '<=' => $value,
            'in' => $value[0],
            '!=', 'notIn' => 'none-of-them',
            '>' => is_numeric($value) ? (string) ($value + 1) : $value . 'z',
            '<' => is_numeric($value) ? (string) ($value - 1) : '',
            'has' => [$value],
            'oneIn' => [$value[0]],
            'oneNotIn' => ['none-of-them'],
        };
    }
}
