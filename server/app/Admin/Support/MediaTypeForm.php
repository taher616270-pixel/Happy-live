<?php

namespace App\Admin\Support;

use App\Services\Media\MediaTypeDetector;
use App\Services\Media\MediaTypeResolver;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Shared wiring between encore-admin forms and the MediaTypeDetector, so
 * every "file + type select" pair in the panel behaves identically:
 *
 * 1. autoDetect() — front-end: when the admin picks a file, it is posted to
 *    the detect endpoint, a "File format: MP4" line renders under the input,
 *    and the type select is auto-set (but stays editable). If the admin then
 *    changes the select by hand, a hidden manual-override marker is set so
 *    the server honors the explicit choice.
 * 2. resolveOnSaving() — back-end (authoritative): inside $form->saving(),
 *    detect from the actual UploadedFile and resolve against the posted
 *    select via MediaTypeResolver's precedence rule.
 */
final class MediaTypeForm
{
    /**
     * @param array<string, string> $pairs fileField => typeSelectField
     */
    public static function autoDetect(array $pairs): void
    {
        $config = json_encode([
            'pairs' => $pairs,
            'endpoint' => admin_url('media-type/detect'),
            'label' => __('File format'),
            'detecting' => __('Detecting...'),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT);

        // a marker, not a script: public/js/panel-kit.js binds [data-media-type-detect] (once per page, after pjax too)
        Admin::html('<span hidden data-media-type-detect="' . e($config) . '"></span>');
    }

    /**
     * The refusal to return from $form->saving() when a media type is required
     * but could not be resolved.
     *
     * The panel used to answer this with session()->flash('show_alert') plus a
     * redirect, relying on the next page render to pop a JS alert(). Admin forms
     * post through pjax, which follows the redirect and swaps the container —
     * so the alert never fired and the save looked like it simply did nothing.
     * laravel-admin renders a `error` MessageBag from the session as a red box
     * at the top of the form (partials/alerts.blade.php), which is the
     * mechanism that actually reaches the admin.
     */
    public static function typeRequiredResponse(): \Illuminate\Http\RedirectResponse
    {
        $error = new \Illuminate\Support\MessageBag([
            'title'   => __('animation file type'),
            'message' => __('Please choose the animation file type, or upload the animation file so it can be detected.'),
        ]);

        return back()->with(compact('error'));
    }

    /**
     * Authoritative server-side detection inside $form->saving().
     * Returns the resolved type (and assigns it when $assignTo is given),
     * or null when neither a new file nor a posted/previous type exists.
     */
    public static function resolveOnSaving(
        Form $form,
        string $fileField,
        string $typeField,
        ?string $assignTo = null,
        string $context = MediaTypeResolver::CONTEXT_GENERIC,
    ): ?string {
        $file = $form->{$fileField};
        $detected = $file instanceof UploadedFile ? MediaTypeDetector::detect($file) : null;

        if ($file instanceof UploadedFile) {
            self::refuseContradiction(
                $fileField,
                $file,
                $form->input($typeField) ?: ($form->model()->{$assignTo ?? $typeField} ?? null),
            );
        }

        $resolved = MediaTypeResolver::resolve(
            detected: $detected,
            posted: $form->input($typeField) ?: null,
            previous: $form->model()->{$assignTo ?? $typeField} ?? null,
            context: $context,
            manualOverride: MediaTypeResolver::manualFlag($typeField),
        );

        if ($resolved !== null && $assignTo !== null) {
            $form->model()->{$assignTo} = $resolved;
        }

        if ($resolved !== null && $assignTo === null) {
            $form->input($typeField, $resolved);
        }

        return $resolved;
    }

    /** Animation types a file can be recorded as; only a file the detector positively knows to be another one is refused. */
    private const ANIMATION_TYPES = ['vap', 'alpha', 'svga', 'pag'];

    /**
     * A NEW file whose content is a known, different kind from the animation type being saved is refused
     * (a plain mp4 or an svga saved as "vap" is a file the app cannot play). An unknown file (detector null) is left to the admin's choice.
     *
     * @throws ValidationException
     */
    public static function refuseContradiction(string $fileField, UploadedFile $file, ?string $claimed): void
    {
        if ($claimed === null || ! in_array($claimed, self::ANIMATION_TYPES, true)) {
            return;
        }

        $actual = MediaTypeDetector::detect($file, true);

        if ($actual === null || $actual === $claimed) {
            return;
        }

        throw ValidationException::withMessages([
            $fileField => __('This file is not :claimed (it looks like :actual). Export it as :claimed, or choose the right type.', [
                'claimed' => strtoupper($claimed),
                'actual' => $actual === 'mp4' ? 'a plain MP4' : strtoupper($actual),
            ]),
        ]);
    }
}
