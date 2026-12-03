import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';

/// What a feature puts under `data['builder']` of a place that draws a widget:
/// the widget for the plain values (`args`) the reader hands over.
typedef PlaceWidgetBuilder = Widget Function(
    BuildContext context, Map<String, Object?> args);

/// Draws what the feature that fills [place] provides, or nothing when no
/// feature does. The reader names the place by its text key and passes plain
/// values; it knows no feature. With [id] it asks for that entry, otherwise the
/// first one in order.
class PlaceView extends StatelessWidget {
  const PlaceView(
    this.place, {
    this.args = const <String, Object?>{},
    this.id,
    super.key,
  });

  final String place;
  final Map<String, Object?> args;
  final String? id;

  @override
  Widget build(BuildContext context) {
    final entries = Places.entries(place);
    final entry = id == null
        ? (entries.isEmpty ? null : entries.first)
        : Places.entry(place, id!);
    final builder = entry?.get<PlaceWidgetBuilder>('builder');
    return builder == null ? const SizedBox.shrink() : builder(context, args);
  }
}

/// Draws every entry of [place], in order, side by side; nothing when no
/// feature fills it. For a row of small actions a screen leaves room for.
class PlaceRow extends StatelessWidget {
  const PlaceRow(
    this.place, {
    this.args = const <String, Object?>{},
    super.key,
  });

  final String place;
  final Map<String, Object?> args;

  @override
  Widget build(BuildContext context) {
    final children = <Widget>[];
    for (final entry in Places.entries(place)) {
      final builder = entry.get<PlaceWidgetBuilder>('builder');
      if (builder != null) children.add(builder(context, args));
    }
    if (children.isEmpty) return const SizedBox.shrink();
    return Row(mainAxisSize: MainAxisSize.min, children: children);
  }
}
