import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/me_looks/me_assets.dart';
import 'package:general/src/features/profile/me_looks/me_strings.dart';
import 'package:general/src/features/profile/me_looks/nuo/nuo_spec.dart';
import 'package:general/src/features/profile/me_looks/palette/palette_me_spec.dart';

/// The place the wallet says whether the user has charged before: `wallet.has_charged`, key `value` (a `ValueListenable<bool?>`, null until it is loaded).
const String walletHasChargedPlace = 'wallet.has_charged';

/// The "recharge for the first time" bubble over the wallet card. It is drawn only while the wallet says `false` (never charged): with the place missing, or the value `true` or
/// not loaded yet, there is nothing.
class NuoFirstChargeBubble extends StatelessWidget {
  const NuoFirstChargeBubble({super.key});

  /// The pictures are 608x176 (two pixels to the dp of the 304x88 design); the part that stretches with the text is x 70..230 of the 304 design, the tail at one end and the coins at
  /// the other stay as drawn.
  static const double _imageHeight = 176;
  static const double _stretchFrom = 140;
  static const double _stretchTo = 460;
  static const double _designHeight = 88;
  static const double _designTail = 22;
  static const double _designCoins = 82;

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool?>(
      valueListenable: PlaceValue.listenable<bool>(walletHasChargedPlace, 'value'),
      builder: (context, hasCharged, _) {
        if (hasCharged != false) return const SizedBox.shrink(key: ValueKey('nuo_me_first_charge_none'));
        return _draw(context);
      },
    );
  }

  Widget _draw(BuildContext context) {
    final rtl = Directionality.of(context) == TextDirection.rtl;
    final height = NuoSizes.bubble.h;
    final unit = height / _designHeight;
    // the picture is drawn for Arabic (coins at the start, the tail at the end of the text); it is drawn as it is in right-to-left and flipped in left-to-right
    final imageScale = _imageHeight / height;
    final slice = Rect.fromLTRB(_stretchFrom / imageScale, 0, _stretchTo / imageScale, _imageHeight / imageScale);
    return ConstrainedBox(
      constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * NuoSizes.bubbleMaxShare),
      child: Stack(
        key: const ValueKey('nuo_me_first_charge'),
        children: [
          Positioned.fill(
            child: Transform.flip(
              flipX: !rtl,
              child: DecoratedBox(
                key: const ValueKey('nuo_me_first_charge_art'),
                decoration: BoxDecoration(image: DecorationImage(image: const AssetImage(MeAssets.nuoFirstChargeBubble), scale: imageScale, centerSlice: slice, fit: BoxFit.fill)),
              ),
            ),
          ),
          SizedBox(
            height: height,
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                SizedBox(width: _designCoins * unit, child: Center(child: PlaceWidget('wallet.coin_icon', args: {'size': height * 0.55}))),
                Flexible(
                  child: FittedBox(
                    fit: BoxFit.scaleDown,
                    child: Text(
                      MeStrings.firstCharge.tr(),
                      key: const ValueKey('nuo_me_first_charge_text'),
                      maxLines: 1,
                      style: TextStyle(color: paletteMeColors().onHeader, fontSize: NuoSizes.small.sp, fontWeight: FontWeight.w800),
                    ),
                  ),
                ),
                SizedBox(width: _designTail * unit),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
