{{-- The wallet's settings page: two tabs (x-panel.tab-page), each a card view that saves by itself. Wallet: the freeze-all switch, the coin and diamond pictures, the one coin price.
     Conversion: the dollar and diamond conversions as percents of the coin price. ?tab=convert opens the second. --}}
<x-panel.tab-page place="wallet_settings.tab" :label="__('Wallet')" :base="[
    'wallet' => ['label' => __('Wallet'), 'icon' => 'fa fa-wallet', 'view' => 'wallet::settings.wallet'],
    'convert' => ['label' => __('wallet::wallet.convert_title'), 'icon' => 'fa fa-exchange-alt', 'view' => 'wallet::settings.convert'],
]" />
