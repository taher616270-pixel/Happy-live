{{-- How a notification email will look (docs/PANEL-UI-KIT.md): the subject line and the email's own HTML in a sandboxed frame (no scripts, no links
     followed), drawn by the server with a sample for every variable. It refreshes while the admin types: public/js/panel-kit.js posts the named form
     fields to `url` (answer {subject, html}) and shows the reply. fields = the names of the form fields it sends; logoField = the file field whose
     chosen picture replaces the logo in the frame before it is saved. --}}
@props(['url', 'fields' => [], 'logoField' => null])
<figure {{ $attributes->class(['pnl-emailprev']) }} data-emailprev data-url="{{ $url }}" data-fields="{{ implode(',', $fields) }}" @if ($logoField) data-logo-field="{{ $logoField }}" @endif data-error="{{ __('Something went wrong') }}">
    <figcaption class="pnl-emailprev__head">
        <span>{{ __('Preview of the email') }}</span>
        <span class="pnl-hint">{{ __('Shown with sample values for the variables') }}</span>
    </figcaption>
    <div class="pnl-emailprev__subject"><b>{{ __('Email subject') }}:</b> <span data-ep="subject"></span></div>
    <div class="pnl-emailprev__stage"><iframe class="pnl-emailprev__frame" data-ep="frame" sandbox="allow-same-origin" title="{{ __('Preview of the email') }}"></iframe></div>
</figure>
