import 'dart:typed_data';

import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/me_looks/me_colors.dart';
import 'package:general/src/features/profile/me_looks/me_assets.dart';
import 'package:general/src/features/profile/me_looks/me_strings.dart';
import 'package:general/src/features/profile/me_looks/mico/mico_metrics.dart';

ProfileMenuEntry? _entry(String id) => profileMenuEntries.visible().where((e) => e.id == id).firstOrNull;

/// The two big buttons of the mico "me" tab, as the real one draws them: the broadcaster centre (purple) and the coins recharge (orange).
/// The first is the agency row of the profile menu (the agency centre for a host or an agent, the search for an agency for anyone else), drawn
/// while the panel has the host-agency doors open; the second is the wallet, with the coins balance read live from the `wallet.balance` place under
/// its title, and opens the wallet through `wallet.open`. The diamonds stay in the wallet. A button whose row is not there is not drawn.
class MicoBigButtons extends StatelessWidget {
  const MicoBigButtons({super.key});

  @override
  Widget build(BuildContext context) {
    final agency = _entry('agency');
    final showAgency = agency != null && agency.visible?.call(context) != false;
    final showWallet = _entry('wallet') != null;
    if (!showAgency && !showWallet) return const SizedBox.shrink();
    final coins = showWallet
        ? _BigButton(
            background: MeAssets.micoCardOrange,
            ink: ColorManager.inkOn(MeColors.coinGradient.first),
            label: MeStrings.rechargeCoins.tr(),
            glyph: PlaceWidget('wallet.coin_icon', args: {'size': 28.sp}),
            balance: 'coins',
            onTap: () => Places.call('wallet.open', {'context': context}),
          )
        : null;
    final broadcaster = showAgency
        ? _BigButton(
            background: MeAssets.micoCardPurple,
            ink: AppRole.onAccent,
            label: MeStrings.broadcasterCenter.tr(),
            glyph: Image.asset(MeAssets.micoBroadcasterIcon, width: 40.sp, height: 40.sp, fit: BoxFit.contain),
            onTap: () => agency.onTap(context),
          )
        : null;
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: MicoMetrics.eight.w),
      child: coins != null && broadcaster != null ? _SlantedPair(first: coins, second: broadcaster) : (coins ?? broadcaster)!,
    );
  }
}

/// The two big buttons side by side as the real one draws them: the coins first, the broadcaster centre after it, tight against each other and parted
/// by a slanted gap (a parallelogram line a few dp wide), each outer corner rounded. The first is at the start of the row in either direction.
class _SlantedPair extends StatelessWidget {
  const _SlantedPair({required this.first, required this.second});

  final _BigButton first;
  final _BigButton second;

  static const double slant = 12;
  static const double gap = 5;

  @override
  Widget build(BuildContext context) {
    final rtl = Directionality.of(context) == TextDirection.rtl;
    final d = slant.w;
    final g = gap.w;
    return LayoutBuilder(
      builder: (context, box) {
        final total = box.maxWidth;
        final width = (total + d + g) / 2;
        return SizedBox(
          height: _BigButton.height.h,
          child: Stack(
            children: [
              PositionedDirectional(
                start: 0,
                width: width,
                top: 0,
                bottom: 0,
                child: first.clipped(_SlantClipper(first: true, rtl: rtl, total: total, origin: 0, slant: d, gap: g, radius: MicoMetrics.eight.r), insetEnd: d / 2 + g),
              ),
              PositionedDirectional(
                start: total - width,
                width: width,
                top: 0,
                bottom: 0,
                child: second.clipped(_SlantClipper(first: false, rtl: rtl, total: total, origin: total - width, slant: d, gap: g, radius: MicoMetrics.eight.r), insetStart: d / 2 + g),
              ),
            ],
          ),
        );
      },
    );
  }
}

/// One button's shape in the pair: the row's logical x runs from the start edge; the slanted line leans toward the start going down, so the first
/// button's end edge and the second's start edge are parallel, [gap] apart.
class _SlantClipper extends CustomClipper<Path> {
  _SlantClipper({required this.first, required this.rtl, required this.total, required this.origin, required this.slant, required this.gap, required this.radius});

  final bool first;
  final bool rtl;
  final double total;
  final double origin;
  final double slant;
  final double gap;
  final double radius;

  double _mid(double y, double h) => total / 2 + slant / 2 - slant * y / h;

  @override
  Path getClip(Size size) {
    final h = size.height;
    final w = size.width;
    final r = radius;
    final path = Path();
    if (first) {
      final topEdge = _mid(0, h) - gap / 2 - origin;
      final bottomEdge = _mid(h, h) - gap / 2 - origin;
      path
        ..moveTo(r, 0)
        ..lineTo(topEdge, 0)
        ..lineTo(bottomEdge, h)
        ..lineTo(r, h)
        ..arcToPoint(Offset(0, h - r), radius: Radius.circular(r), clockwise: true)
        ..lineTo(0, r)
        ..arcToPoint(Offset(r, 0), radius: Radius.circular(r), clockwise: true)
        ..close();
    } else {
      final topEdge = _mid(0, h) + gap / 2 - origin;
      final bottomEdge = _mid(h, h) + gap / 2 - origin;
      path
        ..moveTo(topEdge, 0)
        ..lineTo(w - r, 0)
        ..arcToPoint(Offset(w, r), radius: Radius.circular(r), clockwise: true)
        ..lineTo(w, h - r)
        ..arcToPoint(Offset(w - r, h), radius: Radius.circular(r), clockwise: true)
        ..lineTo(bottomEdge, h)
        ..close();
    }
    if (!rtl) return path;
    return path.transform(Float64List.fromList([-1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, w, 0, 0, 1]));
  }

  @override
  bool shouldReclip(_SlantClipper old) => old.rtl != rtl || old.total != total || old.origin != origin || old.slant != slant || old.gap != gap || old.radius != radius;
}

class _BigButton extends StatelessWidget {
  final String background;
  final Color ink;
  final String label;
  final Widget glyph;
  final String? balance;
  final VoidCallback onTap;

  static const double height = 68;

  const _BigButton({
    required this.background,
    required this.ink,
    required this.label,
    required this.glyph,
    this.balance,
    required this.onTap,
    this.clipper,
    this.insetStart = 0,
    this.insetEnd = 0,
  });

  final CustomClipper<Path>? clipper;
  final double insetStart;
  final double insetEnd;

  /// The same button cut to a shape (a half of the slanted pair), its content kept off the slanted side.
  _BigButton clipped(CustomClipper<Path> clipper, {double insetStart = 0, double insetEnd = 0}) => _BigButton(
        background: background,
        ink: ink,
        label: label,
        glyph: glyph,
        balance: balance,
        onTap: onTap,
        clipper: clipper,
        insetStart: insetStart,
        insetEnd: insetEnd,
      );

  /// Three wide corners and one almost square: Mico's own card silhouette. Directional, so the square corner stays on the far-bottom side
  /// when the language flips.
  static BorderRadiusDirectional get _cardShape => BorderRadiusDirectional.only(
        topStart: Radius.circular(MicoMetrics.eight.r),
        topEnd: Radius.circular(MicoMetrics.eight.r),
        bottomStart: Radius.circular(MicoMetrics.eight.r),
        bottomEnd: Radius.circular(MicoMetrics.six.r),
      );

  @override
  Widget build(BuildContext context) {
    final card = InkWell(
      onTap: onTap,
      borderRadius: clipper == null ? BorderRadius.circular(MicoMetrics.eight.r) : null,
      child: Container(
        height: height.h,
        padding: EdgeInsetsDirectional.only(start: MicoMetrics.fourteen.w + insetStart, end: MicoMetrics.fourteen.w + insetEnd),
        decoration: BoxDecoration(
          // the card's own picture (the ink on it is the one that reads on it: dark on the orange, light on the deep purple)
          image: DecorationImage(image: AssetImage(background), fit: BoxFit.cover),
          borderRadius: clipper == null ? _cardShape : null,
        ),
        child: Row(
          children: [
            glyph,
            MicoMetrics.g10.wBox,
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    label,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(color: ink, fontSize: MicoMetrics.f13.sp, fontWeight: FontWeight.w800, fontStyle: FontStyle.italic),
                  ),
                  if (balance != null) ...[
                    MicoMetrics.g2.hBox,
                    ValueListenableBuilder<Map<String, Object?>?>(
                      valueListenable: PlaceValue.listenable<Map<String, Object?>>('wallet.balance', 'snapshot'),
                      builder: (context, snapshot, _) => Text(
                        '${(snapshot?[balance] as num?)?.toInt() ?? 0}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(color: ink, fontSize: MicoMetrics.f12.sp, fontWeight: FontWeight.w700),
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
    return clipper == null ? card : ClipPath(clipper: clipper, child: card);
  }
}

/// The VIP banner, the one gold-on-dark surface of the screen. It is the row the VIP registers in the profile menu (its title, its door); no VIP,
/// no banner. The black is the panel's cover role and the golds are the amber roles, so the page stays the panel's.
class MicoBanner extends StatelessWidget {
  const MicoBanner({super.key});

  @override
  Widget build(BuildContext context) {
    final vip = _entry('vip');
    if (vip == null || vip.visible?.call(context) == false) return const SizedBox.shrink();
    final gold = MeColors.vipGoldGradient;
    final black = AppRole.coverBlack;
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: MicoMetrics.eight.w),
      child: InkWell(
        onTap: () => vip.onTap(context),
        borderRadius: BorderRadius.circular(MicoMetrics.eight.r),
        // 5 to 1 as the picture is (the real banner is about 74 high on a 390 wide phone)
        child: AspectRatio(
          aspectRatio: 5,
          child: Container(
          padding: EdgeInsets.symmetric(horizontal: MicoMetrics.sixteen.w, vertical: MicoMetrics.six.h),
          decoration: BoxDecoration(
            // the banner picture (5:1, the crown on the far side); the ground under it is the cover black while it loads
            color: black,
            image: DecorationImage(image: AssetImage(MeAssets.micoVipBanner), fit: BoxFit.cover, alignment: AlignmentDirectional.centerEnd),
            borderRadius: BorderRadius.circular(MicoMetrics.eight.r),
          ),
          child: Row(
            children: [
              IconTheme(
                data: IconThemeData(color: gold.first, size: 28.sp),
                child: vip.iconBuilder(context),
              ),
              MicoMetrics.g10.wBox,
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      vip.titleKey.tr(),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(color: gold.first, fontSize: MicoMetrics.f17.sp, fontWeight: FontWeight.w900, fontStyle: FontStyle.italic, letterSpacing: 0.5),
                    ),
                    MicoMetrics.g2.hBox,
                    Text(
                      MeStrings.becomeVip.tr(),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(color: gold.first.withValues(alpha: 0.6), fontSize: MicoMetrics.f11.sp),
                    ),
                  ],
                ),
              ),
              MicoMetrics.g8.wBox,
              Container(
                padding: EdgeInsets.symmetric(horizontal: MicoMetrics.sixteen.w, vertical: MicoMetrics.seven.h),
                decoration: BoxDecoration(gradient: LinearGradient(colors: gold), borderRadius: BorderRadius.circular(MicoMetrics.sixteen.r)),
                child: Text(
                  MeStrings.activate.tr(),
                  style: TextStyle(color: ColorManager.inkOn(gold.last), fontSize: MicoMetrics.f12.sp, fontWeight: FontWeight.w900),
                ),
              ),
            ],
          ),
          ),
        ),
      ),
    );
  }
}
