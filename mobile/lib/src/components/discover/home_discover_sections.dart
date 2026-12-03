import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';

/// What a skin tells a discover section about where it is drawn: the side
/// padding of its surface and how it words its heading (tappable through to the
/// owner's own page). The base owns both; the feature draws inside them.
class HomeDiscoverStyle {
  const HomeDiscoverStyle({required this.horizontalPadding, required this.title});

  final double horizontalPadding;
  final Widget Function(BuildContext context, String text) title;
}

/// A block of the home "Discover" tab. The base
/// stacks the visible ones above the banners, runs [load] when the tab shows
/// and [refresh] on pull-to-refresh, and knows nothing of what is inside.
class HomeDiscoverSection implements SlotEntry {
  const HomeDiscoverSection({
    required this.id,
    required this.order,
    required this.builder,
    required this.load,
    required this.refresh,
    this.feature,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// The whole block; it draws nothing (a shrunk box) when it has nothing to show.
  final Widget Function(BuildContext context, HomeDiscoverStyle style) builder;

  /// Fetch the block's data if it is allowed and not yet loaded.
  final void Function() load;

  /// Fetch again, without a loading state, after a pull-to-refresh.
  final void Function() refresh;
}

final SlotRegistry<HomeDiscoverSection> homeDiscoverSections =
    SlotRegistry<HomeDiscoverSection>('home.discover');
