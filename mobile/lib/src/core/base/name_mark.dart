import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// What a mark renderer gets about the user it decorates.
///
/// [data] is the user's payload as the screen has it (the server's JSON keys). The base never interprets it;
/// each feature reads its own keys, so the screens drawing the row need no
/// import of the features that decorate it.
class NameMarkContext {
  const NameMarkContext({
    required this.data,
    this.userId,
    this.height,
  });

  final Map<String, dynamic> data;
  final String? userId;

  /// The height the row wants its marks at; null lets each mark decide.
  final double? height;
}

/// One mark a feature adds next to a user's name (a plate, a chip...). [build] returns null when this user has nothing to show.
class NameMark implements SlotEntry {
  const NameMark({
    required this.id,
    required this.order,
    required this.build,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  final Widget? Function(BuildContext context, NameMarkContext user) build;
}

/// Filled from each feature's `FeatureModule.registerDependencies`; drawn by
/// `NameMarksRow` (core/widgets/name_marks_row.dart).
final SlotRegistry<NameMark> nameMarks = SlotRegistry<NameMark>('user.name_mark');
