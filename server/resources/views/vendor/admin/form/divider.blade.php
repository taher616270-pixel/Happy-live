{{-- A divider inside a form (App\Admin\Fields\Divider, form engine): a rule across the grid, with a small heading when it has a title. --}}
<div class="pnl-formdivider span-2" role="separator">@if ($title !== null && $title !== '')<span>{{ $title }}</span>@endif</div>
