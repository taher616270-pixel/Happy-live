import 'package:flutter/foundation.dart' show ValueListenable;
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';

/// The card of one live stream on the home's lists (the Trend tab, the Follow tab, a country's): the cover with three things on it and nothing
/// else: the name of the host, how many are in the broadcast, and the flag of the host's country. [room] is a card in the room-card shape
/// ([roomCardFromStream]); the stream opens through [onTap]. No agency, family, seat-mode or room badge belongs here.
class LiveStreamCard extends StatelessWidget {
  const LiveStreamCard({super.key, required this.room, required this.onTap});

  final Map<String, Object?> room;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final cover = (room['cover'] ?? '').toString();
    final image = cover.isNotEmpty ? cover : (room['ownerImage'] ?? '').toString();
    final name = (room['ownerName'] ?? '').toString();
    final viewers = room['visitorsCount'] is int ? room['visitorsCount']! as int : 0;
    final decodeWidth = ScreenUtil().screenWidth / 2;

    return MultiTapCard(
      onTap: onTap,
      child: ClipRRect(
        borderRadius: AppRadius.lg.radius,
        child: Stack(
          fit: StackFit.expand,
          children: [
            ImageViewWidget(url: image, boxFit: BoxFit.cover, width: decodeWidth),
            Positioned(
              bottom: 0,
              left: 0,
              right: 0,
              child: Container(
                height: 62.h,
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.bottomCenter,
                    end: Alignment.topCenter,
                    colors: [AppRole.shadow(0.62), ColorManager.transparent],
                  ),
                ),
              ),
            ),
            PositionedDirectional(top: 8.h, start: 8.w, child: _Viewers(key: const ValueKey('live_card_viewers'), count: viewers)),
            PositionedDirectional(
              bottom: 8.h,
              start: 8.w,
              end: 8.w,
              child: Row(
                children: [
                  LiveCardFlag(key: const ValueKey('live_card_flag'), countryId: room['ownerCountryId'] as int?),
                  Expanded(
                    child: Text(
                      name,
                      key: const ValueKey('live_card_name'),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: context.bodySmall.w700.colorExt(AppRole.onCover).copyWith(shadows: [Shadow(blurRadius: 3, color: AppRole.shadow(0.6))]),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Viewers extends StatelessWidget {
  const _Viewers({super.key, required this.count});

  final int count;

  @override
  Widget build(BuildContext context) {
    final shadows = [Shadow(blurRadius: 2, color: AppRole.shadow(0.7))];
    return Container(
      padding: context.paddingSymmetric(horizontal: AppSpace.sm, vertical: AppSpace.xs),
      decoration: BoxDecoration(
        color: AppRole.coverScrim,
        borderRadius: AppRadius.md.radius,
        border: Border.all(color: AppRole.coverScrimBorder, width: 0.6),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.remove_red_eye_outlined, color: AppRole.onCover, size: 12.sp, shadows: shadows),
          AppSpace.xs.wBox,
          Text('$count', style: context.bodySmall.w700.colorExt(AppRole.onCover).copyWith(shadows: shadows)),
        ],
      ),
    );
  }
}

/// The flag of the host's country. The stream carries the country's id; the world list (the `country.picker` place) says which flag that is, so it is asked
/// for once and the flag appears when it has come. Nothing is drawn (and no room is kept) when the country is unknown or the list is not there.
class LiveCardFlag extends StatefulWidget {
  const LiveCardFlag({super.key, required this.countryId});

  final int? countryId;

  @override
  State<LiveCardFlag> createState() => _LiveCardFlagState();
}

class _LiveCardFlagState extends State<LiveCardFlag> {
  late final ValueListenable<List<Map<String, Object?>>> _items = PlaceValue.list<Map<String, Object?>>('country.picker', 'items');

  @override
  void initState() {
    super.initState();
    if (widget.countryId != null) Places.call('country.picker', {'op': 'ensure_loaded'});
  }

  @override
  Widget build(BuildContext context) {
    final id = widget.countryId;
    if (id == null) return const SizedBox.shrink();
    return ValueListenableBuilder<List<Map<String, Object?>>>(
      valueListenable: _items,
      builder: (context, countries, _) {
        final country = countries.where((c) => c['id'] == id).firstOrNull;
        if (country == null) return const SizedBox.shrink();
        return PlaceView('user.flag', args: {'iso': country['iso'], 'photo': country['photo'], 'ignoreHidden': true, 'width': 20.0, 'height': 15.0, 'padEnd': 5.w});
      },
    );
  }
}
