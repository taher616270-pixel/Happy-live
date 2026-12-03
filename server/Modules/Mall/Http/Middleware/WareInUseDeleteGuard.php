<?php

namespace Modules\Mall\Http\Middleware;

use App\Admin\Controllers\MainController;
use Closure;
use Illuminate\Http\Request;
use Modules\Mall\Support\WareUsage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a panel delete of products (one, or a comma-separated batch) while a feature still uses one of them, BEFORE the controller runs:
 * Encore's Form::destroy() wipes a product's files ahead of the row and loops a batch with no transaction, so the refusal must come first
 * and cover the whole batch. Registered on MainController (App\Support\Routing\ResourceDeleteGuards), so every panel controller that manages
 * the product model is covered, whichever address it is reachable at. The row-delete icon and any code that calls $ware->delete() are
 * covered by the deleting listener (MallServiceProvider::registerWareHooks).
 */
class WareInUseDeleteGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        if (! $route || $route->getActionMethod() !== 'destroy') {
            return $next($request);
        }

        $controller = $route->getController();
        if (! $controller instanceof MainController || ! $this->managesProducts($controller)) {
            return $next($request);
        }

        $rawId = last($route->parameters());
        if ($rawId === false || $rawId === null || $rawId === '') {
            return $next($request);
        }

        $message = WareUsage::blockingMessage(array_filter(explode(',', (string) $rawId), fn ($id) => $id !== ''));

        return $message ? response()->json(['status' => false, 'message' => $message]) : $next($request);
    }

    private function managesProducts(MainController $controller): bool
    {
        if (! method_exists($controller, 'form')) {
            return false;
        }

        try {
            $method = new \ReflectionMethod($controller, 'form');
            $method->setAccessible(true);
            $form = $method->getNumberOfParameters() > 0 ? $method->invoke($controller, null) : $method->invoke($controller);
        } catch (\Throwable $e) {
            \Log::warning('ware_in_use_delete_guard.form_build_failed', ['controller' => get_class($controller), 'error' => $e->getMessage()]);

            return false;
        }

        return $form instanceof \Encore\Admin\Form && $form->model() instanceof \Modules\Mall\Models\Ware;
    }
}
