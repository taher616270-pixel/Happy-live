import 'package:flutter/material.dart' show TabController;
import 'package:flutter/widgets.dart';

import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';

/// How a look draws the header of the rooms home: what sits above the tab view (it carries the strip that drives the tabs). The games button
/// is not the look's: it is the one games icon, drawn by the games feature.
@immutable
class RoomsHeaderLook {
  const RoomsHeaderLook({required this.buildChrome, this.buildTabs});

  final List<Widget> Function(TabController controller, HomeBloc bloc) buildChrome;

  /// The tab row of this look for a page of another feature that wears the same header (the broadcast page: owner 11-29, the same tabs as the party page): the words
  /// as the look draws them, then the [actions] and the [trailing] widget (each is handed the ink the look draws on). Null: the look has no such row and the page draws its own.
  final RoomsPageTabsBuilder? buildTabs;
}

typedef RoomsPageTabsBuilder = Widget Function(TabController controller, List<String> labels, {Widget Function(Color ink)? actions, Widget Function(Color ink)? trailing});
