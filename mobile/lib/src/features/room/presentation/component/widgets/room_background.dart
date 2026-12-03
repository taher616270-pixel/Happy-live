import 'package:general/src/features/room/room_panel.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';

/// The room's picture behind everything: the room's own, else the one the admin chose as the default. There is no picture of the app's own
/// (owner decision 11-12): with no address, or a picture that fails to load, the room draws without one (the scaffold's colour) and the
/// admin sees it is missing and sets one. A person placeholder is never a background.
class RoomBackground extends StatelessWidget {
  const RoomBackground({super.key});
  static ValueNotifier<String> imgBackground = ValueNotifier<String>("");

  /// The address to draw: the one the room entered with, its own, or the server's default; empty when there is none.
  static String addressToDraw() {
    if (imgBackground.value.isNotEmpty) return imgBackground.value;
    final own = RoomData.instance.roomOrNull?.roomBackground;
    if (own != null && own.isNotEmpty) return own;
    return RoomPanel.defaultBackground;
  }

  @override
  Widget build(BuildContext context) {
    final size = MediaQuery.of(context).size;
    return ValueListenableBuilder<String>(
      valueListenable: RoomBackground.imgBackground,
      builder: (context, edit, _) {
        final url = addressToDraw();
        if (url.isEmpty) return const SizedBox.shrink();
        return ImageViewWidget(
          width: size.width,
          height: size.height,
          boxFit: BoxFit.cover,
          url: url,
          fallbackBuilder: (_) => const SizedBox.shrink(),
        );
      },
    );
  }
}
