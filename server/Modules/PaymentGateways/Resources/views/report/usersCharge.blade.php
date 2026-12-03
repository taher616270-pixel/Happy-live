<h4 class="pnl-card__title">{{ __('Details') }}</h4>
{!! \Modules\PaymentGateways\Admin\Support\GridCells::person($user->name ?? '', 'UID: ' . ($user->uid ?? 0), url('admin/users/' . $user->id), getImagePath(\App\Support\Avatar::of($user))) !!}
