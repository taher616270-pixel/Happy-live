{{-- A word of the list in the grid: masked (first and last letter) until the admin presses "Show words". --}}
<span class="wf-term" dir="auto" data-masked="{{ \Modules\WordFilter\Http\Controllers\Admin\SensitiveWordController::mask($term) }}" data-full="{{ $term }}">{{ \Modules\WordFilter\Http\Controllers\Admin\SensitiveWordController::mask($term) }}</span>
