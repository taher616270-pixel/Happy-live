import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slots.dart';

/// The mark a games board writes after a figure: the one games icon, the same picture every other place draws.
///
/// It is read through the games row of the profile menu (the games feature's own icon builder), so ranking carries no copy of the picture and no key of
/// its own. While the games feature is out or its switch is closed there is no such row and the mark is simply left out; the figure beside it stays.
class RankGamesMark extends StatelessWidget {
  const RankGamesMark({super.key, required this.height, required this.width});

  final double height;
  final double width;

  static const String _gamesEntryId = 'games';

  @override
  Widget build(BuildContext context) {
    final rows = profileMenuEntries.visible().where((e) => e.id == _gamesEntryId);
    if (rows.isEmpty) return SizedBox(width: width, height: height);
    return SizedBox(width: width, height: height, child: FittedBox(child: rows.first.iconBuilder(context)));
  }
}
