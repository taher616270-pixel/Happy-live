import 'package:flutter/widgets.dart';
import 'package:general/src/features/ranking/ranking_strings.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/place_view.dart';

/// One board of the rankings screen. [legacyIndex] is the style slot the bloc
/// and the bodies key colours, backgrounds and fetches on (wealth 1 ... lucky 5,
/// -1 for a board this feature has no style for); the position on screen is
/// separate, so a board that is closed or not installed leaves no hole.
class RankBoard {
  const RankBoard(
    this.id,
    this.legacyIndex,
    this.order,
    this.titleKey, [
    this.registered,
  ]);

  final String id;
  final int legacyIndex;
  final int order;
  final String titleKey;

  /// The board a feature registered in the `ranking.tab` place; null for a board
  /// the screen draws itself.
  final PlaceEntry? registered;

  /// The registered board's body for the values of the screen's look (`color`,
  /// `imageRank`, `index`, `legacyIndex`, `rankController`, `innerTabNotifier`,
  /// `isOld`, `innerTabBar`); null for a board the screen draws itself.
  Widget? build(BuildContext context, Map<String, Object?> scope) =>
      registered?.get<PlaceWidgetBuilder>('builder')?.call(context, scope);
}

/// The boards to draw now, in screen order. Wealth, charm, games and
/// lucky are this feature's own; the agency and couples boards (and any other)
/// are registered in the `ranking.tab` place by the feature that owns their data, so a
/// build without one simply has one board fewer, and one the server closed
/// disappears. [withShared] is false for the old theme, which never drew the boards other
/// features register.
List<RankBoard> resolveRankBoards({bool withShared = true}) {
  final visible = {for (final t in Places.entries('ranking.tab')) t.id: t};
  final boards = <RankBoard>[
    const RankBoard('wealth', 1, 20, RankingStrings.wealth),
    const RankBoard('charm', 2, 30, RankingStrings.charm),
    const RankBoard('games', 3, 40, RankingStrings.games),
    const RankBoard('lucky', 5, 60, RankingStrings.lucky),
  ];

  void addShared(String id, int legacy) {
    final tab = visible[id];
    if (tab != null) {
      boards.add(RankBoard(id, legacy, tab.order, _titleOf(tab), tab));
    }
  }

  addShared('agency', 4);
  if (withShared) {
    for (final tab in visible.values) {
      if (boards.any((b) => b.id == tab.id)) continue;
      boards.add(RankBoard(tab.id, -1, tab.order, _titleOf(tab), tab));
    }
  }

  boards.sort((a, b) {
    final byOrder = a.order.compareTo(b.order);
    return byOrder != 0 ? byOrder : a.id.compareTo(b.id);
  });
  return boards;
}

String _titleOf(PlaceEntry tab) => tab.get<String>('titleKey') ?? tab.id;
