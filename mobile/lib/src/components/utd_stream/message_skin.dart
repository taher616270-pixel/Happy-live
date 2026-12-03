import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';

/// The place that dresses a chat message in the art its sender chose. An
/// entry's data `wrap` is a `Widget Function(BuildContext, String art, Widget
/// child)`; with nobody in it the message is drawn as it is.
const String messageSkinPlace = 'message.skin';

Widget wrapMessageSkin(
  BuildContext context, {
  required String art,
  required Widget child,
}) {
  for (final entry in Places.entries(messageSkinPlace)) {
    final wrap = entry.get<Widget Function(BuildContext, String, Widget)>('wrap');
    if (wrap != null) return wrap(context, art, child);
  }
  return child;
}
