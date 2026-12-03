import 'dart:ui' as ui;

import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/index.dart';

/// The medals of a room on its card: one row of small pictures with no background of their own, each lifted off the cover by its own soft
/// drop shadow (the shape of the picture, not a box). The row is as tall as one medal, so a card without medals reserves nothing and the
/// caller draws nothing for an empty list.
class RoomCardMedals extends StatelessWidget {
  const RoomCardMedals({super.key, required this.items});

  final List<String> items;

  static double get size => AppSpace.xl.h;
  static const double _shadowAlpha = 0.45;

  @override
  Widget build(BuildContext context) {
    final shadow = AppRole.shadow(_shadowAlpha);
    final gap = AppSpace.xs.w / 2;
    return SizedBox(
      height: size,
      child: ListView.builder(
        key: const ValueKey('room_card_medals'),
        scrollDirection: Axis.horizontal,
        shrinkWrap: true,
        itemCount: items.length,
        itemBuilder: (context, i) {
          Widget medal() => AnimatedAsset.auto(height: size, width: size, url: items[i], fit: BoxFit.cover, muted: true);
          return Padding(
            padding: EdgeInsetsDirectional.symmetric(horizontal: gap),
            child: Stack(
              children: [
                Transform.translate(
                  offset: Offset(0, AppSpace.xs.h / 4),
                  child: ImageFiltered(
                    imageFilter: ui.ImageFilter.blur(sigmaX: AppSpace.xs / 2, sigmaY: AppSpace.xs / 2),
                    child: ColorFiltered(colorFilter: ColorFilter.mode(shadow, BlendMode.srcIn), child: medal()),
                  ),
                ),
                medal(),
              ],
            ),
          );
        },
      ),
    );
  }
}
