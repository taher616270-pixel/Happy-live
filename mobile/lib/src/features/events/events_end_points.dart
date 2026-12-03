import 'package:general/src/core/index.dart';

/// Endpoints owned by the events feature.
abstract final class EventsEndPoints {
  /// The cards of the events tab: one per kind of event whose feature is on.
  static const String hub = "${EndPoints.baseURL}/events";
}
