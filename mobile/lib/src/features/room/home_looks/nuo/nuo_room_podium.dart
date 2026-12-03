import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/shared/palette_home_colors.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/presentation/home_rooms/enter_audio_room.dart';
import 'package:general/src/features/room/home_looks/nuo/nuo_animated_frame.dart';
import 'package:general/src/features/room/room_assets.dart';

/// The first three rooms of the Party tab as Naddy Star draws them: three cards side by side in one row, number 1 first, each in the gold, blue or bronze frame of its place, the
/// people in the room in a capsule at the foot of the picture, and under the card the country flag and the name. The rooms under them (4 and after) are the rows of [NuoRoomRow].
class NuoRoomPodium extends StatelessWidget {
  const NuoRoomPodium({super.key, required this.bloc, required this.newRooms});

  final HomeBloc bloc;

  /// Whether the list is the new rooms (the server's last week) instead of the popular ones.
  final bool newRooms;

  /// How many rooms the podium takes off the top of the list (the rows begin after them).
  static const int places = 3;

  /// The frames are square (the viewBox of naddy_top1-3.svga is 420 x 420): so is the card, and a frame is never stretched.
  static const double frameRatio = 1;

  /// Where the room's picture sits under the frame, as fractions of the frame: its edges run inside the metal of the frame on every side
  /// (measured on frames 0, 15, 30 and 45 of the three animations, 420 x 420: 40, 70, 380, 400), so no corner of the picture shows past the
  /// frame and no gap shows inside it.
  static const Rect coverWindow = Rect.fromLTRB(40 / 420, 70 / 420, 380 / 420, 400 / 420);

  /// Where the people-in-the-room capsule sits: the bottom-start corner of the opening of the frame (its inner edge: 57, 369 of 420).
  static const Offset viewersCorner = Offset(60 / 420, 365 / 420);

  /// The rooms of the list the tab draws: the same choice [MicoTrendingBody] makes (country filter, new rooms, popular).
  static List<RoomEntity> listed(HomeState state, {required bool newRooms, required bool countryFilter}) =>
      countryFilter ? state.filteredRooms : (newRooms ? state.lastCreate : state.popular);

  @override
  Widget build(BuildContext context) => ValueListenableBuilder<Map<String, Object?>?>(
        valueListenable: PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected'),
        builder: (context, country, _) {
          final filtered = country != null && !newRooms;
          return BlocBuilder<HomeBloc, HomeState>(
            bloc: bloc,
            // every list, not only the drawn one: the builder keeps the state it last saw when the chip changes the list, so a list that arrived while the other was drawn must not be missed
            buildWhen: (a, b) => a.popular != b.popular || a.lastCreate != b.lastCreate || a.filteredRooms != b.filteredRooms,
            builder: (context, state) {
              final rooms = listed(state, newRooms: newRooms, countryFilter: filtered).take(places).toList();
              if (rooms.isEmpty) return const SizedBox.shrink();
              return Padding(
                key: const ValueKey('nuo_room_podium'),
                padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.ten.w, vertical: HomeLooksSpace.six.h),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    for (var i = 0; i < places; i++) ...[
                      if (i > 0) SizedBox(width: HomeLooksSpace.six.w),
                      Expanded(child: i < rooms.length ? _Place(room: rooms[i], rank: i + 1) : const SizedBox.shrink()),
                    ],
                  ],
                ),
              );
            },
          );
        },
      );
}

class _Place extends StatelessWidget {
  const _Place({required this.room, required this.rank});

  final RoomEntity room;
  final int rank;

  static String _frame(int rank) => switch (rank) { 1 => RoomAssets.naddyFrame1, 2 => RoomAssets.naddyFrame2, _ => RoomAssets.naddyFrame3 };

  static String _animated(int rank) => switch (rank) { 1 => RoomAssets.naddyTop1, 2 => RoomAssets.naddyTop2, _ => RoomAssets.naddyTop3 };

  @override
  Widget build(BuildContext context) {
    final c = paletteHomeColors();
    return MultiTapCard(
      onTap: () => enterAudioRoom(context, room),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          AspectRatio(
            key: ValueKey('nuo_place_$rank'),
            aspectRatio: NuoRoomPodium.frameRatio,
            child: LayoutBuilder(
              builder: (context, box) => Stack(
              fit: StackFit.expand,
              children: [
                // the picture under the frame, cut to the frame's window: nothing of it shows past the frame
                Positioned.directional(
                  key: ValueKey('nuo_place_cover_$rank'),
                  textDirection: Directionality.of(context),
                  start: box.maxWidth * NuoRoomPodium.coverWindow.left,
                  top: box.maxHeight * NuoRoomPodium.coverWindow.top,
                  end: box.maxWidth * (1 - NuoRoomPodium.coverWindow.right),
                  bottom: box.maxHeight * (1 - NuoRoomPodium.coverWindow.bottom),
                  child: ImageViewWidget(
                    url: (room.cover ?? '').isNotEmpty ? room.cover! : room.ownerImage ?? '',
                    boxFit: BoxFit.cover,
                    displayName: room.name ?? '',
                  ),
                ),
                IgnorePointer(child: NuoAnimatedFrame(key: ValueKey('nuo_place_frame_$rank'), svga: _animated(rank), still: _frame(rank))),
                PositionedDirectional(
                  start: box.maxWidth * NuoRoomPodium.viewersCorner.dx,
                  bottom: box.maxHeight * (1 - NuoRoomPodium.viewersCorner.dy),
                  child: Container(
                    key: ValueKey('nuo_place_viewers_$rank'),
                    padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.six.w, vertical: HomeLooksSpace.two.h),
                    decoration: BoxDecoration(color: c.card.withValues(alpha: 0.8), borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r)),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text('${room.visitorsCount ?? 0}', style: TextStyle(color: c.ink, fontSize: HomeLooksFont.twelve.sp, fontWeight: FontWeight.w700)),
                        SizedBox(width: HomeLooksSpace.three.w),
                        Icon(Icons.bar_chart_rounded, color: c.link, size: 14.sp),
                      ],
                    ),
                  ),
                ),
              ],
            ),
            ),
          ),
          SizedBox(height: HomeLooksSpace.four.h),
          Row(
            children: [
              PlaceView('user.flag', args: {...room.countryFlagArgs, 'width': 18.0, 'height': 14.0, 'padEnd': 4.w}),
              Flexible(
                child: Text(room.name ?? '', key: ValueKey('nuo_place_name_$rank'), maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.ink, fontSize: HomeLooksFont.thirteen.sp, fontWeight: FontWeight.w700)),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
