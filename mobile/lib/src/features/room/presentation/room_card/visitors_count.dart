import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/room/room_visitors_looks.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_flame.dart';
import 'package:general/src/features/room/presentation/room_card/room_card_rules.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/room_assets.dart';

/// The key the panel lists the visitors icon of a room card under.
const String visitorsIconKey = 'voice_rooms.card.visitors';

bool get _pill => roomVisitorsPill;

class VisitorsCount extends StatelessWidget {
  final String count;
  final double? fontSize;
  final FontWeight? fontWeight;
  final bool isList;
  final bool isTop;
  final Color? color;
  final String? icon;

  const VisitorsCount({
    super.key,
    required this.count,
    this.fontSize,
    this.fontWeight,
    this.color,
    this.isList = false,
    this.isTop = false,
    this.icon,
  });

  @override
  Widget build(BuildContext context) => LookBuilder<RoomVisitorsLook>(point: roomsVisitorsPoint, builder: (context, _) => _draw(context));

  Widget _draw(BuildContext context) {
    if (isList) {
      return _buildListView();
    } else if (isTop) {
      return _buildWhiteIconView(context);
    } else {
      return _buildDefaultView(context);
    }
  }

  /// The icon before the number. The classic home draws a small moving flame ([RoomCardFlame]), not the sound wave, which says somebody is
  /// speaking; the admin can swap it from the panel under [visitorsIconKey] (a picture of their own is drawn as it is, in its own colours).
  /// The other themes keep the wave they always drew, in [waveColor].
  Widget _visitorsIcon({Color? waveColor}) => RoomCardRules.isClassicHome
      ? AppFeatureIcon(
          iconKey: visitorsIconKey,
          size: 16.h,
          fallback: (_) => const RoomCardFlame(),
        )
      : Image.asset(RoomAssets.soundWave, color: waveColor, height: 19.h, width: 19.h);

  Widget _buildListView() {
    return Container(
      padding: _pill
          ? navKey.currentContext
              ?.paddingSymmetric(horizontal: 5.0, vertical: 1.0)
          : null,
      decoration: _pill
          ? BoxDecoration(
              color: ColorManager.black.withValues(alpha: 0.3),
              borderRadius: 30.radius,
            )
          : null,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          if (_pill) ...[
            ImageWidget(
              height: 14.h,
              width: 14.h,
              image: icon ?? RoomAssets.icStartLive,
            ),
            AppSpace.xs.wBox,
          ],
          if (!_pill) _visitorsIcon(),
          TextWidget(
            count,
            style: TextStyle(
              color: color ?? ColorManager.textPrimary,
              fontSize: fontSize ?? 10,
              fontWeight: fontWeight ?? FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildDefaultView(BuildContext context) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: 5, vertical: 1.0),
      child: Container(
        padding: _pill
            ? navKey.currentContext
                ?.paddingSymmetric(horizontal: 5.0, vertical: 1.0)
            : null,
        decoration: _pill
            ? BoxDecoration(
                color: ColorManager.black.withValues(alpha: 0.3),
                borderRadius: 30.radius,
              )
            : null,
        child: Row(
          children: [
            if (_pill) ...[
              ImageWidget(
                height: 14.h,
                width: 14.h,
                image: icon ?? RoomAssets.icStartLive,
              ),
              AppSpace.xs.wBox,
            ],
            if (!_pill) _visitorsIcon(waveColor: ColorManager.primary),
            TextWidget(
              count,
              style: context.bodyMedium
                  .size(fontSize ?? 9)
                  .colorExt(color ?? ColorManager.textPrimary)
                  .copyWith(
                    fontWeight: fontWeight ?? FontWeight.w400,
                  ),
            )
          ],
        ),
      ),
    );
  }

  Widget _buildWhiteIconView(BuildContext context) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: 5, vertical: 1),
      child: Container(
        padding: _pill
            ? navKey.currentContext
                ?.paddingSymmetric(horizontal: 5.0, vertical: 1.0)
            : null,
        decoration: _pill
            ? BoxDecoration(
                color: ColorManager.black.withValues(alpha: 0.60),
                borderRadius: 30.radius,
              )
            : null,
        child: Row(
          children: [
            if (_pill) ...[
              ImageWidget(
                height: 14.h,
                width: 14.h,
                image: icon ?? RoomAssets.icStartLive,
              ),
              AppSpace.xs.wBox,
            ],
            if (!_pill) _visitorsIcon(waveColor: ColorManager.onDark),
            TextWidget(
              count,
              style: context.bodyMedium
                  .colorExt(ColorManager.onDark)
                  .size(fontSize ?? 12)
                  .copyWith(
                    fontWeight: fontWeight ?? FontWeight.w600,
                  ),
            ),
          ],
        ),
      ),
    );
  }
}
