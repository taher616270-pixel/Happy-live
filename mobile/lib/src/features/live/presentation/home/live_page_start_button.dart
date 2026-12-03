import 'package:general/src/core/base/slots.dart' show HomeActionStyle;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/live_start_home_action.dart';
import 'package:general/src/features/live/presentation/widgets/start_live_icon.dart';

/// The "go live" button that stays in the header of the broadcast page, so a host finds it while other streams are on air (the empty panel's button
/// shows only when nobody is broadcasting). It is the live feature's own action ([liveStartHomeAction]: the panel's `live.home.start_live_broadcast`
/// picture over the coloured camera, drawn only while the live feature is open) and it opens the same start flow. This is the only place the camera is: the voice rooms' home
/// does not draw it (owner 11-29: two icons, two pages).
class LivePageStartButton extends StatelessWidget {
  const LivePageStartButton({super.key, this.ink});

  /// The ink the header draws on; null reads the theme's header ink.
  final Color? ink;

  @override
  Widget build(BuildContext context) {
    final color = ink ?? PageHeaderPaint.current()?.ink ?? AppRole.onBar;
    return HomeActionStyle(
      color: color,
      size: 26.h,
      glyphs: {liveStartActionId: (color, size) => StartLiveIcon(key: const ValueKey('live_page_camera'), ink: color, size: size, alwaysColored: true)},
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.xs.w),
        child: Builder(builder: liveStartHomeAction.builder),
      ),
    );
  }
}
