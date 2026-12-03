import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/name_mark.dart';

/// The marks the installed (and open) features put next to a user, in order.
/// A mark with nothing for this user is skipped; one that throws is skipped
/// and reported, so one broken feature never takes the row (or the screen)
/// down. No mark registered: an empty box.
class NameMarksRow extends StatelessWidget {
  const NameMarksRow({
    super.key,
    required this.user,
    this.spacing = 4,
    this.alignment = WrapCrossAlignment.center,
  });

  final NameMarkContext user;
  final double spacing;
  final WrapCrossAlignment alignment;

  @override
  Widget build(BuildContext context) {
    final children = <Widget>[];
    for (final mark in nameMarks.visible()) {
      Widget? built;
      try {
        built = mark.build(context, user);
      } catch (error, stack) {
        FlutterError.reportError(FlutterErrorDetails(
          exception: error,
          stack: stack,
          library: 'name marks',
          context: ErrorDescription('while building the "${mark.id}" name mark'),
        ));
      }
      if (built != null) {
        children.add(KeyedSubtree(key: ValueKey('mark_${mark.id}'), child: built));
      }
    }
    if (children.isEmpty) return const SizedBox.shrink();
    return Wrap(
      spacing: spacing,
      runSpacing: spacing,
      crossAxisAlignment: alignment,
      children: children,
    );
  }
}
