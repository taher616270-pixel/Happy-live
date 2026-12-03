import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/presentation/coin_icon.dart';
import 'package:general/src/features/wallet/spend/spend_guard.dart';
import 'package:general/src/features/wallet/wallet_strings.dart';
import 'package:easy_localization/easy_localization.dart' as ez;

/// The price / balance / confirm dialog behind [SpendGuard]. Pops `true` only
/// from Confirm; Cancel, the barrier and Recharge all pop `false`.
class SpendConfirmDialog extends StatefulWidget {
  /// Optional: the caller's own words for the dialog head (VIP says "Confirm purchase"); without one the wallet's own is shown.
  final String? title;

  /// Known before the purchase (catalog price). When null the price comes from
  /// [loadQuote] (a config row), and if that is null too the dialog says the
  /// server sets it rather than inventing one.
  final int? price;
  final String? itemName;
  final Widget? preview;
  final String? note;

  final Future<SpendQuote> Function() loadQuote;
  final void Function(BuildContext dialogContext) onRecharge;

  static const priceKey = ValueKey('spendPrice');
  static const balanceKey = ValueKey('spendBalance');
  static const afterKey = ValueKey('spendAfter');
  static const shortfallKey = ValueKey('spendShortfall');
  static const unknownPriceKey = ValueKey('spendUnknownPrice');

  const SpendConfirmDialog({
    super.key,
    this.title,
    required this.loadQuote,
    required this.onRecharge,
    this.price,
    this.itemName,
    this.preview,
    this.note,
  });

  @override
  State<SpendConfirmDialog> createState() => _SpendConfirmDialogState();
}

class _SpendConfirmDialogState extends State<SpendConfirmDialog> {
  bool _loading = true;
  int? _balance;
  int? _price;

  @override
  void initState() {
    super.initState();
    _price = widget.price;
    widget.loadQuote().then((quote) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _balance = quote.balance;
        _price ??= quote.price;
      });
    });
  }

  bool get _short =>
      !_loading && _balance != null && _price != null && _balance! < _price!;

  static String _fmt(int value) => AppNum.full(value);

  /// The currency's name in the form [amount] takes in the language (its plural rules). When the language has no text for it (no
  /// language loaded yet, or a server whose bundle lacks the plural keys) the plain word shows, never the key.
  static String _unit(int amount) {
    String text;
    try {
      text = ez.plural(WalletStrings.coinUnit, amount);
    } on Error {
      text = WalletStrings.coinUnit;
    }
    if (!text.startsWith(WalletStrings.coinUnit)) return text;
    final word = WalletStrings.coinsWord.tr();
    // a bundle without the wallet's own word answers the key: the plain English word shows instead
    return word == WalletStrings.coinsWord ? 'Coins' : word;
  }

  Color get _primaryText => ColorManager.textPrimary;

  Color get _secondaryText => ColorManager.secondaryText;

  @override
  Widget build(BuildContext context) {
    final short = _short;
    return AppDialog.animated(
      title: widget.title ?? WalletStrings.spendConfirmTitle.tr(),
      titleColor: _primaryText,
      descriptionColor: _secondaryText,
      conText: short ? WalletStrings.recharge.tr() : StringManager.confirm.tr(),
      onTapCancel: () => Navigator.of(context).pop(false),
      onTap: _loading
          ? null
          : short
              ? () => widget.onRecharge(context)
              : () => Navigator.of(context).pop(true),
      child: Padding(
        padding: context.paddingSymmetric(vertical: 8),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (widget.preview != null) ...[
              widget.preview!,
              8.hBox,
            ],
            if ((widget.itemName ?? '').isNotEmpty) ...[
              TextWidget(
                widget.itemName!,
                isTranslate: false,
                textAlign: TextAlign.center,
                maxLines: 2,
                style: context.bodyMedium.w600.colorExt(_primaryText),
              ),
              12.hBox,
            ],
            _row(
              key: SpendConfirmDialog.priceKey,
              label: WalletStrings.spendPrice.tr(),
              value: _price == null
                  ? (_loading ? null : '—')
                  : _price == 0
                      ? WalletStrings.free.tr()
                      : _fmt(_price!),
              amount: _price,
              withIcon: _price != null && _price != 0,
            ),
            8.hBox,
            _row(
              key: SpendConfirmDialog.balanceKey,
              label: WalletStrings.spendYourBalance.tr(),
              value: _balance == null
                  ? (_loading ? null : '—')
                  : _fmt(_balance!),
              amount: _balance,
              withIcon: _balance != null,
            ),
            if (!_loading) ...[
              12.hBox,
              ..._summary(context, short),
            ],
            if ((widget.note ?? '').isNotEmpty) ...[
              10.hBox,
              TextWidget(
                widget.note!,
                isTranslate: false,
                textAlign: TextAlign.center,
                style: context.bodySmall.colorExt(_secondaryText),
              ),
            ],
          ],
        ),
      ),
    );
  }

  List<Widget> _summary(BuildContext context, bool short) {
    if (short) {
      return [
        TextWidget(
          WalletStrings.spendNotEnoughCoins.tr(),
          isTranslate: false,
          textAlign: TextAlign.center,
          style: context.bodyMedium.w600.colorExt(AppRole.dangerText),
        ),
        4.hBox,
        TextWidget(
          WalletStrings.spendYouNeedMore
              .tr(namedArgs: {'amount': _fmt(_price! - _balance!)}),
          key: SpendConfirmDialog.shortfallKey,
          isTranslate: false,
          textAlign: TextAlign.center,
          style: context.bodyMedium.w500.colorExt(AppRole.dangerText),
        ),
      ];
    }
    if (_price == null) {
      return [
        TextWidget(
          WalletStrings.spendPriceSetByServer.tr(),
          key: SpendConfirmDialog.unknownPriceKey,
          isTranslate: false,
          textAlign: TextAlign.center,
          style: context.bodySmall.colorExt(_secondaryText),
        ),
      ];
    }
    if (_balance == null) {
      return [
        TextWidget(
          WalletStrings.spendBalanceUnavailable.tr(),
          isTranslate: false,
          textAlign: TextAlign.center,
          style: context.bodySmall.colorExt(_secondaryText),
        ),
      ];
    }
    return [
      _row(
        key: SpendConfirmDialog.afterKey,
        label: WalletStrings.spendBalanceAfter.tr(),
        value: _fmt(_balance! - _price!),
        amount: _balance! - _price!,
        withIcon: true,
      ),
    ];
  }

  Widget _row({
    required Key key,
    required String label,
    required String? value,
    required int? amount,
    required bool withIcon,
  }) {
    return Row(
      children: [
        Expanded(
          child: TextWidget(
            label,
            isTranslate: false,
            style: context.bodyMedium.colorExt(_secondaryText),
          ),
        ),
        if (value == null)
          SizedBox.square(dimension: 16.w, child: AppLoading(size: 16.w))
        else ...[
          if (withIcon) ...[
            CoinIcon(size: 16.w),
            4.wBox,
          ],
          TextWidget(
            value,
            key: key,
            isTranslate: false,
            style: context.bodyMedium.w600.colorExt(_primaryText),
          ),
          if (withIcon && amount != null) ...[
            4.wBox,
            TextWidget(
              _unit(amount),
              isTranslate: false,
              style: context.bodyMedium.colorExt(_secondaryText),
            ),
          ],
        ],
      ],
    );
  }
}
