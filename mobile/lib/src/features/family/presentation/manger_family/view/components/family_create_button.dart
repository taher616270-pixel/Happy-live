import 'package:general/src/features/family/family_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/components/spend_price/price_parse.dart';

/// Reads the price the server charges for creating a family.
///
/// Three outcomes, and they are not the same thing:
/// * a positive number: the price;
/// * null (or 0, negative): the server ANSWERED and there is no usable price,
///   so creating a family is closed (the server refuses it);
/// * a thrown error: the read FAILED, the answer is unknown.
typedef FamilyPriceLoader = Future<int?> Function();

/// The "create family" button.
///
/// The price on it is what the server will charge, so it is never taken on trust from the held copy alone: my-data's
/// `family_price` can be missing, and the server refuses the create outright while `configs.family_price` is not
/// positive. So:
///
/// * a positive held price shows at once and is refreshed from the live `config/keys-values` read;
/// * with no positive held price the button waits for that read;
/// * a live answer that is not a positive price DISABLES the button, even when an older positive price is held;
/// * a FAILED read keeps what is held (offline must not close a feature that is open); with nothing held the button
/// offers a retry.
class FamilyCreateButton extends StatefulWidget {
  const FamilyCreateButton({
    super.key,
    required this.onPressed,
    this.isLoading = false,
    this.heldPrice,
    this.loadPrice,
  });

  final VoidCallback onPressed;
  final bool isLoading;

  /// `MyDataModel.familyPrice` as held; may be empty, 0 or a stale value.
  final String? heldPrice;

  /// Replaced in tests. The default reads `family_price` through
  /// the wallet's price quote (`config/keys-values`).
  final FamilyPriceLoader? loadPrice;

  static Future<int?> _defaultLoad() async {
    final quote = await Places.call('wallet.spend_quote', {'priceConfigKey': 'family_price'});
    // SpendGuard answers an empty quote when the request failed or the reply
    // had no data: nothing at all came back, which is a failed read. A reply
    // that carries the balance but no usable price is an answer.
    if (quote == null || (quote['balance'] == null && quote['price'] == null)) {
      throw StateError('family_price read failed');
    }
    return positive(quote['price']);
  }

  /// A family is never free: 0, a blank, a negative or a word is "no price".
  static int? positive(Object? raw) {
    final price = parsePrice(raw);
    return price != null && price > 0 ? price : null;
  }

  @override
  State<FamilyCreateButton> createState() => _FamilyCreateButtonState();
}

class _FamilyCreateButtonState extends State<FamilyCreateButton> {
  int? _price;
  bool _settled = false;
  bool _readFailed = false;

  @override
  void initState() {
    super.initState();
    _price = FamilyCreateButton.positive(widget.heldPrice);
    _settled = _price != null;
    _refresh();
  }

  Future<void> _refresh() async {
    if (_settled && _price == null) {
      setState(() => _settled = false); // a retry: wait for the read again
    }
    int? live;
    var failed = false;
    try {
      live = await (widget.loadPrice ?? FamilyCreateButton._defaultLoad)();
    } catch (_) {
      failed = true;
    }
    if (!mounted) return;
    setState(() {
      _readFailed = failed;
      if (!failed) _price = FamilyCreateButton.positive(live);
      _settled = true;
    });
  }

  @override
  Widget build(BuildContext context) {
    final waiting = !_settled;
    final available = _price != null;
    // Nothing held and the read failed: not "closed", just unknown, so retry.
    final retry = !waiting && !available && _readFailed;
    return AppButton.styled(
      onPressed: waiting
          ? null
          : retry
              ? _refresh
              : available
                  ? widget.onPressed
                  : null,
      isLoading: widget.isLoading || waiting,
      title: available
          ? "${FamilyStrings.create.tr()} ($_price ${FamilyStrings.coins.tr()})"
          : retry
              ? StringManager.tryAgain.tr()
              : FamilyStrings.familyCreateUnavailable.tr(),
      height: 50.h,
      radius: 25.r,
      width: 280.w,
      backgroundColor: available ? ColorManager.primary : AppRole.textSecondary.withValues(alpha: 0.5),
      
      titleColor: AppRole.onAccent,
    );
  }
}
