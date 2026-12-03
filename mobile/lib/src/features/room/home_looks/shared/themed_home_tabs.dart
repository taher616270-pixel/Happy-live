import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';

/// Where each home tab sits in the themed home's tab strip, given the active
/// panel flags, and which one the strip opens on. -1 means the tab is absent.
///
/// The order this describes is the one [ThemedHomePage] builds:
///   [(Related, Trending if audio rooms are on), (every other registered tab,
///    in the strip's order), Discover]
///
/// Related, Trending and Discover are the tabs the page draws itself; every
/// other tab the registry carries (the lists of other features) is given its
/// place from the registered list, by position, so this page names none of them.
///
/// Related and Trending are audio-room surfaces (HomeBloc's follow/popular
/// slices), so they follow `audio_room_enabled` exactly the way the default
/// shell's Me/Popular tabs do. Four separate places have to agree on the
/// arithmetic — the label list, the TabController length, the TabBarView
/// children and the lazy per-tab fetch — and each used to carry its own copy
/// with the audio flag missing from all of them, so it is written here once and
/// read from there.
abstract final class ThemedHomeTab {
  static const ThemedHomeLayout _plain = ThemedHomeLayout();

  /// The tabs between Trending and Discover: whatever else is registered, open and has a body.
  static List<HomeTabEntry> get others => _plain.others;

  /// With no tab registered at all the strip is empty (the page shows its empty state).
  static int get count => _plain.count;

  static int get related => _plain.related;

  static int get trending => _plain.trending;

  /// The place of the other tab [id] in the strip, or -1 when it is not carried now.
  static int indexOf(String id) => _plain.indexOf(id);

  /// The last tab, when the discover feature is there.
  static int get discover => _plain.discover;

  /// The tab the page opens on, honouring the panel's `default_screen` (the id of one of the other tabs).
  /// Trending is the historical default; with the audio tabs switched off
  /// there is nothing before Discover to default to.
  static int get initial => _plain.initial;
}

/// The strip of one page: [ThemedHomeTab]'s arithmetic for a skin that puts Discover before some registered tabs ([discoverBefore]: the ids
/// of tabs that come after it, the first one found decides; none of them carried now = Discover stays last). The decision is the skin's
/// order of the strip, never a client's.
class ThemedHomeLayout {
  const ThemedHomeLayout({this.discoverBefore = const {}, this.hide = const {}, this.ownDiscover = false});

  /// The skin draws the last tab itself (the Naddy Star Country tab, its own list of countries with open rooms): it is carried whether or not the Discover feature is open.
  final bool ownDiscover;

  final Set<String> discoverBefore;

  /// The ids of tabs this skin does not carry at all (the mico home has no Live and no Explore tab: owner decision 11-27). `live` and every other registered
  /// tab id is dropped from the strip; `discover` drops the Explore tab. The index maths below all read the strip from [ids], so nothing else changes.
  final Set<String> hide;

  static const Set<String> _own = {'rooms', 'discover'};

  bool get _audio => homeTabShown('rooms');

  bool get _discover => (ownDiscover || homeTabShown('discover')) && !hide.contains('discover');

  /// The tabs between Trending and Discover: whatever else is registered, open and has a body.
  List<HomeTabEntry> get others => [for (final t in homeTabsBesides(_own)) if (!hide.contains(t.id)) t];

  /// The strip, tab by tab: `related`, `trending`, the id of each other tab, `discover`.
  List<String> get ids {
    final rest = [for (final t in others) t.id];
    final at = rest.indexWhere(discoverBefore.contains);
    return [
      if (_audio) ...['related', 'trending'],
      ...rest.sublist(0, at < 0 ? rest.length : at),
      if (_discover) 'discover',
      ...at < 0 ? const <String>[] : rest.sublist(at),
    ];
  }

  int get count => ids.length;

  int get related => ids.indexOf('related');

  int get trending => ids.indexOf('trending');

  int indexOf(String id) => id == 'related' || id == 'trending' || id == 'discover' ? -1 : ids.indexOf(id);

  int get discover => ids.indexOf('discover');

  int get initial {
    final chosen = indexOf(ConstantsManager.defaultScreen);
    if (chosen >= 0) return chosen;
    return _audio ? trending : 0;
  }
}
