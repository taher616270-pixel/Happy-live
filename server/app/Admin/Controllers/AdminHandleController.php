<?php

namespace App\Admin\Controllers;

use App\Admin\Support\HandleActionPolicy;
use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Http\Request;

/**
 * The panel's shared executors, gated.
 *
 * Bound over the vendor class in AppServiceProvider::register(), so every route that
 * names Encore's HandleController - /admin - runs this one. The
 * scoped portal keeps its own subclass and list.
 *
 * Each decision is taken before the vendor instantiates a class or resolves a model,
 * on parameters that arrive from one source only and are read the way the vendor
 * reads them ($request->get()); see HandleActionPolicy.
 */
class AdminHandleController extends SafeHandleController
{
    public function handleAction(Request $request)
    {
        $actor = $this->actor();

        if (! HandleActionPolicy::hasOneSource($request, ['_action', '_model', '_key', '_input', 'id'])
            || ! HandleActionPolicy::allScalar($request, ['_action', '_model', '_key', 'id'])) {
            abort(403, trans('admin.deny'));
        }

        $action = str_replace('_', '\\', (string) $request->get('_action'));
        $model = (string) $request->get('_model') !== '' ? str_replace('_', '\\', (string) $request->get('_model')) : null;
        $row = fn () => $this->resolveActionInstance($request)->retrieveModel($request);

        if (HandleActionPolicy::refusal($actor, $action, $model, $row) !== null
            || HandleActionPolicy::rowActionWithoutKey($action, $request)) {
            abort(403, trans('admin.deny'));
        }

        return parent::handleAction($request);
    }

    /**
     * The vendor passes `args` to the Selectable constructor as ($multiple, $key), and
     * $key names the attribute printed in every row - args[1]=password printed the
     * hash. Screens send [$multiple] only (BelongsTo, BelongsToRelation; nothing uses
     * the ValuePicker), so that is all this accepts, and the key stays the class's own.
     */
    public function handleSelectable(Request $request)
    {
        $this->refuseWhatIsNotAName($request, ['selectable']);
        $class = str_replace('_', '\\', (string) $request->get('selectable'));
        $this->authorizeScreenClass($request, HandleActionPolicy::selectables(), ['selectable', 'args'], $class);

        $args = $request->get('args', []);

        if (! is_array($args) || ! in_array(array_keys($args), [[], [0]], true) || ($args !== [] && ! is_scalar($args[0]))) {
            abort(403, trans('admin.deny'));
        }

        return (new $class((bool) ($args[0] ?? false)))->render();
    }

    public function handleRenderable(Request $request)
    {
        $this->refuseWhatIsNotAName($request, ['renderable', 'key']);
        $this->authorizeScreenClass($request, HandleActionPolicy::renderables(), ['renderable', 'key'], str_replace('_', '\\', (string) $request->get('renderable')));

        return parent::handleRenderable($request);
    }

    public function handleForm(Request $request)
    {
        $this->refuseWhatIsNotAName($request, ['_form_']);
        $this->authorizeScreenClass($request, HandleActionPolicy::forms(), ['_form_'], (string) $request->get('_form_'));

        return parent::handleForm($request);
    }

    /**
     * `selectable[]=x` (and the same for renderable, key and _form_) reaches the controller as an array: casting it to the class name is a PHP warning,
     * which the framework raises as an exception, so the request used to end in a 500 before any guard had spoken. A parameter that is not a string or
     * a number is refused here the way handleAction() refuses it, read the way HandleActionPolicy::allScalar reads (get() and input()).
     *
     * @param list<string> $names
     */
    private function refuseWhatIsNotAName(Request $request, array $names): void
    {
        if (! HandleActionPolicy::allScalar($request, $names)) {
            abort(403, trans('admin.deny'));
        }
    }

    /**
     * @param array<class-string, list<string>> $allowList
     * @param list<string>                      $parameters every parameter the vendor endpoint reads
     */
    private function authorizeScreenClass(Request $request, array $allowList, array $parameters, string $class): void
    {
        if (! HandleActionPolicy::hasOneSource($request, $parameters)
            || HandleActionPolicy::refusalForScreenClass($this->actor(), $allowList, $class) !== null) {
            abort(403, trans('admin.deny'));
        }
    }

    private function actor(): Admin
    {
        $actor = AdminFacade::user();

        if (! $actor instanceof Admin) {
            abort(403, trans('admin.deny'));
        }

        return $actor;
    }
}
