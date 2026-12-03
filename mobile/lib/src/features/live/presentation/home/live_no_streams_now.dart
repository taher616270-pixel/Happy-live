import 'package:general/src/features/live/live_assets.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/components/utd_stream/start_live_port.dart';
import 'package:general/src/core/index.dart';

/// Nobody is broadcasting: the empty panel the rooms use (a 108 disc with the picture, the title and one line), and the button to go live
/// when this build can start a broadcast. The picture is Khaled's camera with a dot: the strokes take the secondary ink and the dot the `danger` role.
class LiveNoStreamsNow extends StatelessWidget {
  const LiveNoStreamsNow({super.key});

  /// The disc of the empty panel: the kit's quiet disc at 108 holding the camera picture at 48.
  static const double discDiameter = 108;
  static const double iconSize = 48;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: context.paddingSymmetric(vertical: AppSpace.section),
      child: AppEmptyState(
        art: const AppQuietDisc.child(
          _EmptyLiveIcon(),
          key: ValueKey('live_empty_disc'),
          diameter: discDiameter,
        ),
        title: LiveStrings.noLiveBroadcastsTitle,
        message: LiveStrings.noLiveBroadcastsSubtitle,
        actionLabel: StartLivePort.available ? LiveStrings.goLiveNowLabel.tr() : null,
        onAction: StartLivePort.available ? () => StartLivePort.start(context) : null,
        primaryAction: true,
      ),
    );
  }
}

/// The camera with a dot (`empty_live.svg`): the file draws its strokes in `currentColor` and its dot in a fixed red; both are replaced here by roles,
/// so the picture follows the panel and the look (the dot is the circle of the file, whatever red it carries).
class _EmptyLiveIcon extends StatelessWidget {
  const _EmptyLiveIcon();

  @override
  Widget build(BuildContext context) {
    return SvgPicture.asset(
      LiveAssets.emptyLive,
      width: LiveNoStreamsNow.iconSize.h,
      height: LiveNoStreamsNow.iconSize.h,
      theme: SvgTheme(currentColor: AppRole.textSecondary),
      colorMapper: _DangerDot(AppRole.danger),
    );
  }
}

class _DangerDot extends ColorMapper {
  const _DangerDot(this.dot);

  final Color dot;

  @override
  Color substitute(String? id, String elementName, String attributeName, Color color) => elementName == 'circle' ? dot : color;
}
