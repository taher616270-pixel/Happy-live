<?php

namespace App\Admin\Controllers;

use Encore\Admin\Facades\Admin;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OctaneGridSortableController extends Controller
{
    /**
     * The models the sortable grids may reorder, and the admin permission_name whose 'edit-' ability each reorder requires.
     *
     * WHY THIS LIST EXISTS: the vendor drag-and-drop JS on every sortable grid posts to this ONE shared route with the target model's
     * class name as a plain request field (_model). That name must never reach `new $modelClass` unchecked - literally any class in the
     * project, chosen by whoever is signed in - so it is validated against this list BEFORE the class is instantiated, and nothing the
     * client sends may widen it.
     *
     * A feature with a sortable grid registers its model in SortableModels (the model's ::class, the permission_name its controller
     * declares, and the closure that drops exactly the caches its own writers drop: a raw reorder bypasses the model events).
     */
    private function sortablePermissions(): array
    {
        return \App\Admin\Support\SortableModels::permissions();
    }

    private function invalidateCacheFor(string $modelClass): void
    {
        if (\App\Admin\Support\SortableModels::invalidate($modelClass)) {
            return;
        }
    }

    public function sort(Request $request)
    {
        $sorts = $request->get('_sort');

        // Get the column name from the first model
        $modelClass = (string) $request->get('_model');

        // Validated BEFORE anything below ever does `new $modelClass` -
        // instantiating an attacker-chosen class name first and checking
        // permissions after is the mistake this whole block exists to avoid.
        if (! array_key_exists($modelClass, $this->sortablePermissions())) {
            abort(403, __('This model is not registered for drag-and-drop sorting.'));
        }

        if (! Admin::user()->can('edit-' . $this->sortablePermissions()[$modelClass])) {
            abort(403, trans('admin.deny'));
        }

        $tempModel = new $modelClass;
        $column = data_get($tempModel->sortable, 'order_column_name', 'order');
        
        // IMPORTANT: The array comes in the NEW order after drag & drop
        // Map each item to its new position (1-based index)
        $sortMapping = collect($sorts)->mapWithKeys(function ($item, $index) {
            return [$item['key'] => $index + 1];
        });

        $status     = true;
        $message    = trans('admin.save_succeeded');

        try {
            // Scoped to the model actually being sorted — see
            // invalidateCacheFor()'s docblock.
            $this->invalidateCacheFor($modelClass);

            // Clear model cache if using any
            if (method_exists($modelClass, 'flushCache')) {
                $modelClass::flushCache();
            }
            
            DB::beginTransaction();
            
            // Force fresh query from database (bypass Octane cache)
            $models = $modelClass::whereIn(
                $tempModel->getKeyName(), 
                $sortMapping->keys()->toArray()
            )->get();
    
            foreach ($models as $model) {
                $newSortValue = $sortMapping->get($model->getKey());
                
                // Direct DB update to bypass Eloquent events and Octane cache
                DB::table($model->getTable())
                    ->where($model->getKeyName(), $model->getKey())
                    ->update([
                        $column => $newSortValue,
                        'updated_at' => now()
                    ]);
            }
            
            DB::commit();

            // Scoped to the model actually being sorted.
            $this->invalidateCacheFor($modelClass);

            // Clear opcache if available (for Octane)
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
            
            // Clear PHP realpath cache (for Octane)
            if (function_exists('clearstatcache')) {
                clearstatcache(true);
            }
            
        } catch (Exception $exception) {
            DB::rollBack();
            
            $status  = false;
            $message = __('Something went wrong');

            Log::error('sortable reorder failed', ['model' => $modelClass] + \App\Support\FailureForLog::of($exception));
        }

        return response()->json(compact('status', 'message'));
    }
}
