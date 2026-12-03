import 'package:get_it/get_it.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/top_couples_port.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/room_assets.dart';

/// The three ranking squares of the Nuo home (Naddy Star's own pictures, drawn by the design team on the same plan): wealth (the senders, emerald), CP (the couples, purple)
/// and games (fuchsia), side by side in one row, each with its title written over the picture (the pictures carry none) and the first three of its ranking standing on the
/// steps (the first one raised, in the middle; each a round picture with the gold, blue or bronze ring).
///
/// The data is not here: wealth and games are read from the place `ranking.top` (`top`: a function that answers `{'wealth': [pictures], 'games': [pictures]}`), the couples from
/// the weekly CP port (`WeeklyCpTop3Port`, when the event is installed). The three squares are always drawn (the design); with no data yet, or while it loads, a square shows no
/// faces. A square opens its ranking only while that ranking can be opened (`ranking.open`; the couples square has no board to open).
class NuoRankCards extends StatefulWidget {
  const NuoRankCards({super.key, this.top, this.couples});

  /// The wealth and games faces, in place of the place's `top` (a test).
  final Future<Map<String, List<String>>> Function()? top;

  /// The couples' faces (the two pictures of each couple), in place of the port (a test).
  final Future<List<List<String>>> Function()? couples;

  /// The faces on the steps (the first three).
  static const int steps = 3;

  @override
  State<NuoRankCards> createState() => _NuoRankCardsState();
}

class _NuoRankCardsState extends State<NuoRankCards> {
  Map<String, List<String>> _faces = const {};
  List<List<String>> _couples = const [];

  static bool get _ranked => PlaceActions.available('ranking.open');

  @override
  void initState() {
    super.initState();
    _load();
  }

  /// Each ranking loads by itself: one that fails or is slow never holds the other.
  void _load() {
    _loadFaces();
    _loadCouples();
  }

  Future<void> _loadFaces() async {
    final fetch = widget.top ?? Places.read<Future<Map<String, List<String>>> Function()>('ranking.top', 'top');
    if (fetch == null) return;
    final Map<String, List<String>> faces;
    try {
      faces = await fetch();
    } catch (_) {
      return; // a ranking that cannot be read leaves its squares empty
    }
    if (mounted) setState(() => _faces = faces);
  }

  Future<void> _loadCouples() async {
    final fetch = widget.couples ?? _portCouples;
    if (fetch == null) return;
    final rows = await fetch();
    if (mounted) setState(() => _couples = rows.take(NuoRankCards.steps).toList());
  }

  /// The first three couples of the weekly CP board; null while the event is not installed (the square stays empty).
  static Future<List<List<String>>> Function()? get _portCouples {
    if (!GetIt.I.isRegistered<TopCouplesPort>()) return null;
    return () async {
      final result = await GetIt.I<TopCouplesPort>().fetch();
      return result.fold((_) => const <List<String>>[], (rows) => [for (final c in rows) [c.userOne.avatar, c.userTwo.avatar]]);
    };
  }

  void _open(int tab) => PlaceActions.fire('ranking.open', {'context': context, 'tab': tab});

  @override
  Widget build(BuildContext context) {
    final cards = <Widget>[
      _Square(key: const ValueKey('nuo_card_wealth'), picture: RoomAssets.naddyCardWealth, title: HomeLooksStrings.nuoCardWealth, faces: _single(_faces['wealth']), onTap: _ranked ? () => _open(1) : null),
      _Square(key: const ValueKey('nuo_card_cp'), picture: RoomAssets.naddyCardCp, title: HomeLooksStrings.nuoCardCp, faces: _couples, onTap: null),
      _Square(key: const ValueKey('nuo_card_games'), picture: RoomAssets.naddyCardGames, title: HomeLooksStrings.nuoCardGames, faces: _single(_faces['games']), onTap: _ranked ? () => _open(3) : null),
    ];
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.ten.w, vertical: HomeLooksSpace.six.h),
      child: Row(
        children: [
          for (var i = 0; i < cards.length; i++) ...[if (i > 0) SizedBox(width: HomeLooksSpace.six.w), Expanded(child: cards[i])],
        ],
      ),
    );
  }

  static List<List<String>> _single(List<String>? urls) => [for (final u in (urls ?? const <String>[]).take(NuoRankCards.steps)) [u]];
}

/// One square: the picture at its own ratio (291 x 285, never stretched), the title at the top, the faces on the steps. A place with two faces (a couple) draws them side by
/// side inside the one ring.
class _Square extends StatelessWidget {
  const _Square({super.key, required this.picture, required this.title, required this.faces, required this.onTap});

  final String picture;
  final String title;
  final List<List<String>> faces;
  final VoidCallback? onTap;

  static const double _ratio = 291 / 285;
  static const double _firstSize = 0.31;
  static const double _otherSize = 0.22;
  static const double _firstCentre = 0.5;
  static const double _otherCentre = 0.215;
  static const double _firstBottom = 0.33;
  static const double _otherBottom = 0.2;

  static String _ring(int index) => switch (index) { 0 => RoomAssets.naddyFrame1, 1 => RoomAssets.naddyFrame2, _ => RoomAssets.naddyFrame3 };

  @override
  Widget build(BuildContext context) => InkWell(
        borderRadius: BorderRadius.circular(HomeLooksRadius.ten.r),
        onTap: onTap,
        child: AspectRatio(
          aspectRatio: _ratio,
          child: LayoutBuilder(
            builder: (context, box) {
              final w = box.maxWidth;
              final h = box.maxHeight;
              Widget place(int index) {
                final first = index == 0;
                final size = w * (first ? _firstSize : _otherSize);
                final centre = switch (index) { 0 => _firstCentre, 1 => _otherCentre, _ => 1 - _otherCentre };
                return Positioned(
                  left: w * centre - size / 2,
                  bottom: h * (first ? _firstBottom : _otherBottom),
                  width: size,
                  height: size,
                  child: Stack(
                    key: ValueKey('${key is ValueKey ? (key as ValueKey).value : title}_place_$index'),
                    fit: StackFit.expand,
                    children: [
                      FractionallySizedBox(
                        widthFactor: 0.8,
                        heightFactor: 0.8,
                        child: Row(
                          children: [for (final url in faces[index]) Expanded(child: LayoutBuilder(builder: (_, cell) => ClipRRect(borderRadius: BorderRadius.all(Radius.elliptical(cell.maxWidth / 2, cell.maxHeight / 2)), child: EntityImage(image: url, size: size))))],
                        ),
                      ),
                      IgnorePointer(child: Image.asset(_ring(index), fit: BoxFit.fill, errorBuilder: (_, __, ___) => const SizedBox.shrink())),
                    ],
                  ),
                );
              }

              return Stack(
                fit: StackFit.expand,
                children: [
                  Image.asset(picture, fit: BoxFit.contain, errorBuilder: (_, __, ___) => const SizedBox.shrink()),
                  PositionedDirectional(
                    start: 0,
                    end: 0,
                    top: h * 0.05,
                    child: Text(
                      title.tr(),
                      textAlign: TextAlign.center,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(color: AppRole.onCover, fontSize: HomeLooksFont.thirteen.sp, fontWeight: FontWeight.w800, shadows: [Shadow(blurRadius: 3, color: AppRole.shadow(0.6))]),
                    ),
                  ),
                  for (var i = 0; i < faces.length && i < NuoRankCards.steps; i++) place(i),
                ],
              );
            },
          ),
        ),
      );
}
