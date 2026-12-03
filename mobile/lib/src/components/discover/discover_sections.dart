import 'package:flutter/widgets.dart';
import 'package:general/src/components/discover/home_discover_sections.dart';

/// The Discover tab's feature blocks, in the order the features gave them.
/// The home draws them and runs their fetches without knowing which feature
/// is behind each one.
class DiscoverSections {
  const DiscoverSections._();

  static List<Widget> slivers(HomeDiscoverStyle style) => [
        for (final s in homeDiscoverSections.visible())
          SliverToBoxAdapter(
            child: Builder(builder: (context) => s.builder(context, style)),
          ),
      ];

  static void load() {
    for (final s in homeDiscoverSections.visible()) {
      s.load();
    }
  }

  static void refresh() {
    for (final s in homeDiscoverSections.visible()) {
      s.refresh();
    }
  }
}
