import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/messages/tabbed_messages_view.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/room_strings.dart';

/// The word on a cinema side tab.
String cinemaTabLabel(MessageTabType tab) {
  switch (tab) {
    case MessageTabType.all:
      return StringManager.all.tr();
    case MessageTabType.chats:
      return RoomStrings.chatTab.tr();
    case MessageTabType.games:
      return RoomStrings.games.tr();
    case MessageTabType.gifts:
      return RoomStrings.gifts.tr();
  }
}

/// The vertical tabs beside the cinema room's chat (All / Chat / Gifts, the ones the owner kept). Each is the
/// kit's 40 x 84 tab art, on or off, with its word read bottom to top.
class CinemaSideTabs extends StatelessWidget {
  const CinemaSideTabs({
    required this.tabs,
    required this.selected,
    required this.onSelect,
    super.key,
  });

  final List<MessageTabType> tabs;
  final MessageTabType selected;
  final ValueChanged<MessageTabType> onSelect;

  /// The art's own height; a short panel makes the tabs shorter (down to [minHeight]) so the three still fit beside it.
  static const double tabHeight = 84;
  static const double minHeight = 60;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: 40,
      child: LayoutBuilder(
        builder: (context, constraints) {
          final gaps = AppSpace.sm * (tabs.length - 1);
          final room = constraints.hasBoundedHeight ? (constraints.maxHeight - gaps) / tabs.length : tabHeight;
          final height = room.clamp(minHeight, tabHeight).toDouble();
          double gapAfter(int i) => i == tabs.length - 1 ? 0 : AppSpace.sm;
          return Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              for (var i = 0; i < tabs.length; i++)
                Padding(
                  padding: EdgeInsets.only(bottom: gapAfter(i)),
                  child: _CinemaSideTab(
                    key: Key('cinema_side_tab_${tabs[i].name}'),
                    label: cinemaTabLabel(tabs[i]),
                    on: tabs[i] == selected,
                    height: height,
                    onTap: () => onSelect(tabs[i]),
                  ),
                ),
            ],
          );
        },
      ),
    );
  }
}

class _CinemaSideTab extends StatelessWidget {
  const _CinemaSideTab({
    required this.label,
    required this.on,
    required this.height,
    required this.onTap,
    super.key,
  });

  final String label;
  final bool on;
  final double height;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      selected: on,
      label: label,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          width: 40,
          height: height,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            image: DecorationImage(
              image: AssetImage(on ? RoomAssets.cinemaSideTabOn : RoomAssets.cinemaSideTabOff),
              fit: BoxFit.fill,
              matchTextDirection: true,
            ),
          ),
          child: RotatedBox(
            quarterTurns: 3,
            child: Text(
              label,
              maxLines: 1,
              style: context.bodySmall
                  .colorExt(on ? ColorManager.black : ColorManager.white)
                  .w800,
            ),
          ),
        ),
      ),
    );
  }
}
