import 'package:flutter/rendering.dart' show ScrollCacheExtent;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/components/discover/discover_sections.dart';
import 'package:general/src/components/discover/home_discover_sections.dart';

/// The "Discover" surface of a themed home: the recommended-games grid over
/// the discover banners.
///
/// Which blocs it reads, when it refetches, the game-availability gate, the
/// "no games hides the whole section" rule and the sliver order are the same
/// for every skin and live here once. A skin supplies only [horizontalPadding],
/// its [sectionTitle] and, optionally, a [leadingSliver] — everything else it
/// used to restate.
class ThemedDiscoverBody extends StatefulWidget {
  const ThemedDiscoverBody({
    super.key,
    required this.bloc,
    required this.horizontalPadding,
    required this.sectionTitle,
    this.leadingSliver,
  });

  final HomeBloc bloc;

  /// Side padding of the games section and the banner row.
  final double horizontalPadding;

  /// The skin's "Recommended games" heading, tappable through to the games page.
  final Widget Function(BuildContext context, String text) sectionTitle;

  /// An optional first sliver, for a skin that puts something of its own above
  /// the games — a skin that moves the country bar off Trending needs it here.
  /// Null for every skin that does not, so their sliver order is byte-for-byte
  /// what it was.
  final Widget? leadingSliver;

  @override
  State<ThemedDiscoverBody> createState() => _ThemedDiscoverBodyState();
}

class _ThemedDiscoverBodyState extends State<ThemedDiscoverBody>
    with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  @override
  Widget build(BuildContext context) {
    super.build(context);

    return RefreshIndicatorWidget(
      onRefresh: () async {
        DiscoverSections.refresh();
      },
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        controller: widget.bloc.state.globalScrollCtrl,
        scrollCacheExtent: const ScrollCacheExtent.pixels(250),
        slivers: [
          if (widget.leadingSliver != null) widget.leadingSliver!,
          ...DiscoverSections.slivers(HomeDiscoverStyle(
            horizontalPadding: widget.horizontalPadding,
            title: widget.sectionTitle,
          )),
          SliverToBoxAdapter(child: 85.hBox),
        ],
      ),
    );
  }
}
