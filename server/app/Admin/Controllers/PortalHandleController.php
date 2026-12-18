<?php

namespace App\Admin\Controllers;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\PortalHandleActions;
use Illuminate\Http\Request;

/**
 * A portal's own _handle_action_ endpoint.
 *
 * The vendor executor runs whatever `_action` names, on whatever row `_model`
 * + `_key` name -- all from the request. A portal account could run any
 * action in the codebase on any Eloquent row: the administrator role, a
 * platform admin, an app user, another portal's account.
 *
 * So a portal runs only the actions its own screens render, each on the one
 * model its grid is built on, and refuses everything else before the vendor
 * resolves a model. Each allowed action still scopes the row itself in
 * authorize()/retrieveModel().
 *
 * Adding a button to a portal grid means adding its action to that portal's
 * allowedActions(); a button another feature draws inside the portal is
 * listed by that feature in PortalHandleActions instead.
 */
abstract class PortalHandleController extends SafeHandleController
{
    public function handleAction(Request $request)
    {
        // The vendor reads these with get(), query string first.
        if (! HandleActionPolicy::hasOneSource($request, ['_action', '_model', '_key', '_input'])
            || ! HandleActionPolicy::allScalar($request, ['_action', '_model', '_key', 'id'])) {
            $this->refuse($request, 'malformed request');
        }

        $allowed = $this->allowedActions();
        // what another feature's screen draws inside this portal (the feature lists it in PortalHandleActions; the portal's own list wins)
        if (($portal = $this->portalKey()) !== null) {
            $allowed += PortalHandleActions::for($portal);
        }
        $action = str_replace('_', '\\', (string) $request->get('_action'));

        if (! array_key_exists($action, $allowed)) {
            $this->refuse($request, 'action not allowed on this portal');
        }

        $model = $allowed[$action];

        if ($model !== null && str_replace('_', '\\', (string) $request->get('_model')) !== $model) {
            $this->refuse($request, 'model does not match the grid');
        }

        // A portal list carries no permission slug: the action's own authorize() is the only gate (the vendor answers true for a class that has none),
        // and the scoping of the row stays its job. Read when asked, never at boot.
        if (! HandleActionPolicy::authorizesItself($action)) {
            $this->refuse($request, 'portal action without its own authorize()');
        }

        // A row action with no `_key` reaches handle(Model) as false: a TypeError and a 500.
        if (HandleActionPolicy::rowActionWithoutKey($action, $request)) {
            $this->refuse($request, 'row action without a key');
        }

        return parent::handleAction($request);
    }

    /**
     * Every refusal of a portal action is logged: a manager told "permission denied" used to leave nothing behind, so
     * a field report could not be traced. Ids and names of things only - never the request body. At `error`, because every client
     * runs LOG_LEVEL=error and a line below it is written to nothing.
     */
    private function refuse(Request $request, string $reason): never
    {
        \Illuminate\Support\Facades\Log::error('portal action refused', [
            'reason' => $reason,
            'portal' => $request->segment(1),
            'admin_id' => \Encore\Admin\Facades\Admin::user()?->id,
            'admin_type' => \Encore\Admin\Facades\Admin::user()?->type,
            'action' => is_scalar($request->get('_action')) ? mb_substr((string) $request->get('_action'), 0, 200) : '(not a name)',
        ]);

        abort(403, trans('admin.deny'));
    }

    /**
     * Action class => the model class its grid posts, or null for an action
     * that is not bound to a grid row.
     *
     * @return array<class-string, class-string|null>
     */
    abstract protected function allowedActions(): array;

    /** The key this portal's features list their actions under in PortalHandleActions (the key the portal registered); null = it takes none. */
    protected function portalKey(): ?string
    {
        return null;
    }
}
