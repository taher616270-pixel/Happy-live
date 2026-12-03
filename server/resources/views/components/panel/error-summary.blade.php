{{-- The summary above a form that failed to save (docs/PANEL-UI-KIT.md, design: the panel kit, form-engine/SPEC.md "pnl-errsum"): how many
     things need fixing and a link to each field (items = [['message' => .., 'target' => the field's id]]); focus moves to the first field with an
     error when the page opens (public/js/panel-kit.js). Draws nothing without items. Messages are escaped. --}}
@props(['items' => []])
@if ($items)
<div {{ $attributes->class(['pnl-errsum']) }} role="alert" data-errsum>
    <i class="fa fa-exclamation-circle" aria-hidden="true"></i>
    <div>
        <b>{{ trans_choice('{1} 1 thing needs fixing before saving:|[2,*] :count things need fixing before saving:', count($items), ['count' => count($items)]) }}</b>
        <ul>
            @foreach ($items as $item)
                <li><a href="#{{ $item['target'] }}">{{ $item['message'] }}</a></li>
            @endforeach
        </ul>
    </div>
</div>
@endif
