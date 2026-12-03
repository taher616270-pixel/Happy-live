import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/room_strings.dart';

/// The small empty state under the switch: a dotted box (not a full screen), the rooms icon, what is empty, a quiet line and a way out that
/// opens the popular rooms.
class MeEmptyBox extends StatelessWidget {
  const MeEmptyBox({super.key, required this.title, required this.onExplore});

  final String title;
  final VoidCallback onExplore;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
      child: CustomPaint(
        key: const ValueKey('me_empty_box'),
        foregroundPainter: _DottedBorder(radius: 20.r, color: AppRole.border),
        child: SizedBox(
          width: double.infinity,
          child: Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w, vertical: AppSpace.lg.h),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Image.asset(RoomAssets.roomsIcon, width: 56.r, height: 56.r),
                AppSpace.sm.hBox,
                Text(title.tr(), textAlign: TextAlign.center, style: context.bodyMedium.size(15).bold.colorExt(AppRole.textPrimary)),
                AppSpace.xs.hBox,
                Text(RoomStrings.noRoomsHereSub.tr(), textAlign: TextAlign.center, style: context.bodySmall.size(13).colorExt(AppRole.textSecondary)),
                AppSpace.md.hBox,
                GestureDetector(
                  key: const ValueKey('me_empty_explore'),
                  behavior: HitTestBehavior.opaque,
                  onTap: onExplore,
                  child: Container(
                    height: 36.h,
                    padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w),
                    alignment: Alignment.center,
                    decoration: BoxDecoration(borderRadius: BorderRadius.circular(AppRadius.full), border: Border.all(color: AppRole.accent)),
                    child: Text(RoomStrings.exploreRooms.tr(), style: context.bodyMedium.size(13).bold.colorExt(AppRole.accentText)),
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

/// A one-pixel dashed rounded edge drawn over the box, whatever height the content makes it.
class _DottedBorder extends CustomPainter {
  const _DottedBorder({required this.radius, required this.color});

  final double radius;
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1;
    final path = Path()..addRRect(RRect.fromRectAndRadius(Offset.zero & size, Radius.circular(radius)));
    for (final metric in path.computeMetrics()) {
      for (double d = 0; d < metric.length; d += 8) {
        canvas.drawPath(metric.extractPath(d, d + 4), paint);
      }
    }
  }

  @override
  bool shouldRepaint(_DottedBorder old) => old.radius != radius || old.color != color;
}
