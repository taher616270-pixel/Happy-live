<?php

namespace Modules\AgencyApp\Http\Middleware;

use Closure;
use App\Services\SettingsService;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RemainingDiamondsMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Same cache slot and
        // same null-for-missing-row default as the old hand-rolled
        // Cache::rememberForever()+Setting::where() closure.
        $getSetting = fn ($key, $default = 0) => SettingsService::getSettingValue($key) ?? $default;

        $roomBoom = $getSetting('remaining_diamonds_action') ?? 0;
        if (!$roomBoom) {
            // A write answered with 200 is a lie: the operator sees a success
            // status for a delete that never happened and leaves no trace. The
            // notice below exists for the GET the Agency Settings page links to
            // (Modules/AgencyApp/Resources/views/agency_settings.blade.php), which is the only
            // caller of this surface -- nothing posts to it. So refuse writes
            // outright and keep the friendly page for reads.
            if (in_array(strtoupper($request->method()), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                abort(403, __('remaining diamonds feature disabled'));
            }

            // Feature toggled off: render a friendly in-panel notice instead of
            // a bare 403 (the menu entry stays visible, so admins land here).
            $pc = \App\Support\PanelColors::resolved()['light']; // the panel's colour roles (owner: no fixed colour anywhere)
            $notice = '<div class="box"><div class="box-body" style="padding:40px;text-align:center;">'
                . '<span style="font-size:42px;color:' . e($pc['icon']) . ';">' . \App\Admin\Support\DiamondIcon::html('host') . '</span>'
                . '<h4 style="margin-top:18px;">' . e(__('remaining diamonds feature disabled')) . '</h4>'
                . '<p style="color:' . e($pc['text_secondary']) . ';">' . e(__('remaining diamonds feature disabled hint')) . '</p>'
                . '<a href="' . admin_url('agency-target-settings?firsttab=remaining_diamonds') . '" class="btn btn-primary" style="margin-top:10px;">'
                . e(__('agency_target_settings_title')) . '</a>'
                . '</div></div>';

            $content = (new Content())
                ->title(__('Remaining Diamonds'))
                ->body($notice);

            return response($content);
        }

        return $next($request);
    }
}
