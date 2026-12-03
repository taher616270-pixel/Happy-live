import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';

/// Draws what a feature put in a place: the first open entry that keeps a `build` (a `Widget Function(Map<String, Object?> args)`)
/// answers with the [args] the screen hands it. A place nobody fills draws nothing, with the size the screen asked for (`size`,
/// `width`, `height`), so a build without that feature keeps its layout and nothing falls over.
class PlaceWidget extends StatelessWidget {
  const PlaceWidget(this.place, {super.key, this.args = const <String, Object?>{}});

  final String place;
  final Map<String, Object?> args;

  @override
  Widget build(BuildContext context) {
    final builder = Places.read<Widget Function(Map<String, Object?> args)>(place, 'build');
    if (builder != null) return builder(args);
    final size = args['size'];
    final width = args['width'] ?? size;
    final height = args['height'] ?? size;
    return SizedBox(
      width: width is num ? width.toDouble() : null,
      height: height is num ? height.toDouble() : null,
    );
  }
}
