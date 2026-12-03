import 'dart:async';
import 'package:general/src/components/utd_stream/room_cover_placeholder.dart';
import 'package:general/src/features/room/room_routes.dart';
import 'package:general/src/features/room/room_trace.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_scene.dart';
import 'package:general/src/features/animated_media/entro_signal.dart';
import 'package:general/src/core/widgets/body_theme_background.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/components/utd_stream/broadcast_feed.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/core/services/connectivity_service.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/core/base/place_view.dart';

/// What the panel was dismissed with. `null` (a plain dismiss) means the user
/// backed out and the room stays exactly as it was.
enum ExitPanelAction {
  /// Shrink the room into the floating mini-window. Run by the ROOM, not here —
  /// see [_ExitPanelState._onKeep].
  minimize,
}

/// Exit panel shown when the user taps EXIT inside an audio room or a live
/// stream (viewers only — the live host gets a confirmation dialog instead).
///
/// Instead of leaving immediately it presents a vertical, single-column
/// scrollable list the user can switch to — "المزيد من الغرف" inside an audio
/// room, "المزيد من البثوث المباشرة" inside a live stream — plus two circular
/// actions: احتفظ (minimize the current room via the kit, audio only) and
/// خروج (clean exit).
///
/// It is the content of a partial-width side drawer (see
/// `ExitSidePanelOverlay`) so the audio room stays visible behind it; this
/// widget only renders the panel surface, the list and the actions.
///
/// Tapping a row switches rooms (leave current + enter selected) by
/// reusing the canonical [RoomStateManager.navigateToRoom] flow.
///
/// Colours follow the app palette, not the pinned room gold. The "a ROOM is
/// theme-independent" rule still holds for the room itself, but this panel is
/// not the room: it overlays it on the way OUT and lists the home page's rooms
/// (owner override 2026-09-14, same call as [goLiveFromHeader]'s chooser).
class ExitPanel extends StatefulWidget {
  const ExitPanel({super.key});

  @override
  State<ExitPanel> createState() => _ExitPanelState();
}

class _ExitPanelState extends State<ExitPanel> {
  final HomeBloc _homeBloc = di<HomeBloc>();

  /// Inside a live stream the panel lists other live streams, not audio rooms.
  final bool _isLive = di<RoomStateManager>().isInVideoRoom;

  @override
  void initState() {
    super.initState();
    roomTrace('ROOM_EXIT', 'panel opened room=${di<RoomStateManager>().currentRoomId}');
    // Reuse the home lists. Only fetch when the slice hasn't been loaded yet
    // so returning to the panel is instant and we don't duplicate home calls.
    if (_isLive) {
      BroadcastFeed.ensureLoaded();
    } else if (_homeBloc.state.popular.isEmpty) {
      _homeBloc.add(const FetchPopularRoomsEvent(isFirstPage: true));
    }
  }

  @override
  void dispose() {
    roomTrace('ROOM_EXIT', 'panel closed');
    super.dispose();
  }

  void _onRoomTap(RoomEntity room) {
    // Tapping the room/live the user is already in just closes the panel —
    // the list intentionally shows it (same order as the home list) so the
    // user can see their room's rank.
    if (room.id == RoomData.instance.room.id) {
      Navigator.pop(context);
      return;
    }
    if (!di<FetchUserDataBloc>().state.reqState.isLoaded) return;
    // Close the panel first, then run the canonical switch flow which leaves
    // the current room and enters the selected one. Live rooms route to the
    // live screen via RoomEntryRequest.isLiveRoom (streamType-aware).
    Navigator.pop(context);
    di<RoomStateManager>().navigateToRoom(
      RoomEntryRequest(
        context: context,
        roomData: room,
        isLive: _isLive || room.streamType == "live",
      ),
    );
  }

  void _onKeep() {
    roomTrace('ROOM_EXIT', 'minimize action');
    final cantKeep = roomCantKeepMessage();
    if (cantKeep != null) {
      AppToast.error(context, cantKeep);
      return;
    }
    // Clear in-room gift/animation overlays before minimizing so a minimized
    // room doesn't keep replaying effects (same teardown as the old dialog).
    EntroSignal.showEntro.value = null;
    // The features that play effects in the room (gifts) stop them.
    runRoomSessionListeners((hook) => hook.onMinimize?.call());
    // Hand the minimize back to the ROOM, with this panel's own route out of
    // the way. The kit records the restore target as the route of whatever
    // context it is given: this panel is a `showGeneralDialog` route with no
    // `settings.name`, so minimizing from here recorded `null` and the floating
    // window became a one-way door (2026-09-21 report). `ExitSidePanelOverlay`
    // owns the minimize now and runs it against the room screen's context.
    Navigator.pop(context, ExitPanelAction.minimize);
  }

  Future<void> _onExit() => leaveRoomFromPanel(context, connected: ConnectivityService().isConnected);

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Material(
        color: ColorManager.transparent,
        // Rounded on the inner edge (the side facing the room/scrim); the start
        // edge hugs the screen edge so the drawer reads as a side panel.
        borderRadius: BorderRadius.horizontal(left: Radius.circular(AppRadius.sheet.r)),
        clipBehavior: Clip.antiAlias,
        // This panel shows the HOME room list, so it wears the same body theme
        // background as the home (admin color/gradient/image), not a hardcoded
        // surface. The list/actions sit on top of it. No room-pinned fallback
        // colour either: passing one opts the surface out of the brand body
        // region, which is the very thing this panel should be showing.
        child: Stack(
          children: [
            const Positioned.fill(child: BodyThemeBackground()),
            SafeArea(
              left: false,
              child: Padding(
                padding: context.paddingOnly(top: 24, bottom: 16),
                child: Column(
                  children: [
                    Text(
                      (_isLive
                              ? RoomStrings.moreLives
                              : RoomStrings.moreRooms)
                          .tr(),
                      style: context.bodyLarge
                          .size(18)
                          .w700
                          .colorExt(ColorManager.textPrimary),
                    ),
                    AppSpace.md.hBox,
                    Expanded(child: _buildRoomsList()),
                    AppSpace.md.hBox,
                    _buildActions(),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildRoomsList() {
    if (_isLive) {
      return ValueListenableBuilder<BroadcastFeedState>(
        valueListenable: BroadcastFeed.state,
        builder: (context, feed, _) =>
            _roomsView(context, feed.items.map(RoomEntity.ofItem).toList(), feed.request, BroadcastFeed.refresh),
      );
    }
    return BlocBuilder<HomeBloc, HomeState>(
      bloc: _homeBloc,
      buildWhen: (prev, curr) =>
          prev.popular != curr.popular || prev.reqStatePopular != curr.reqStatePopular,
      builder: (context, state) => _roomsView(
        context,
        state.popular,
        state.reqStatePopular,
        () => _homeBloc.add(const FetchPopularRoomsEvent(isFirstPage: true)),
      ),
    );
  }

  Widget _roomsView(BuildContext context, List<RoomEntity> all, RequestState reqState, VoidCallback onRetry) {
        // Full home list, current room INCLUDED, same order as outside — the
        // user wants to see where their room ranks (owner report 2026-06-11).
        final rooms = all.where((r) => r.id != null).toList(growable: false);

        if (rooms.isEmpty) {
          final emptyTitle =
              (_isLive ? RoomStrings.noLives : RoomStrings.noRooms).tr();
          return Padding(
            padding: context.paddingSymmetric(horizontal: 12, vertical: 20),
            child: AppAsyncView(
              accentColor: ColorManager.primary,
              reqState: reqState,
              title: emptyTitle,
              subTitle:
                  (_isLive ? RoomStrings.noLivesMsg : RoomStrings.noRoomsMsg)
                      .tr(),
              onTap: onRetry,
              // Loaded but no other open rooms/lives besides the current one.
              child: Padding(
                padding: context.paddingSymmetric(vertical: 30),
                child: Text(
                  emptyTitle,
                  style: context.bodyMedium
                      .colorExt(ColorManager.secondaryText),
                ),
              ),
            ),
          );
        }

        return ListView.separated(
          padding: context.paddingSymmetric(horizontal: 12),
          physics: const AlwaysScrollableScrollPhysics(),
          itemCount: rooms.length,
          separatorBuilder: (_, __) => AppSpace.md.hBox,
          itemBuilder: (context, index) {
            final room = rooms[index];
            return RepaintBoundary(
              child: MultiTapCard(
                onTap: () => _onRoomTap(room),
                child: _RoomSideCard(
                  key: ValueKey('exit_panel_room_${room.id}'),
                  room: room,
                  isLive: _isLive,
                ),
              ),
            );
          },
        );
  }

  Widget _buildActions() {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceEvenly,
      children: [
        // Minimize (تصغير): shrinks the current room — audio or live — into a
        // draggable floating mini-window while staying connected to the stream.
        _CircleAction(
          icon: RoomAssets.miniRoomIcon,
          label: RoomStrings.minimize.tr(),
          traceName: 'minimize',
          onTap: _onKeep,
        ),
        _CircleAction(
          icon: RoomAssets.exitRoomIcon,
          label: RoomStrings.exit.tr(),
          traceName: 'exit',
          onTap: _onExit,
        ),
      ],
    );
  }
}

class _CircleAction extends StatelessWidget {
  final String icon;
  final String label;
  final VoidCallback onTap;
  final String traceName;

  const _CircleAction({
    required this.icon,
    required this.label,
    required this.onTap,
    required this.traceName,
  });

  @override
  Widget build(BuildContext context) {
    return MultiTapCard(
      onTap: onTap,
      onTapSeen: (swallowed) => roomTrace('ROOM_EXIT', '$traceName tap reached the card swallowed=$swallowed'),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            padding: context.paddingAll(15),
            decoration: BoxDecoration(
              color: ColorManager.primary,
              shape: BoxShape.circle,
            ),
            child: Image.asset(
              icon,
              height: 32.h,
              width: 32.w,
              color: ColorManager.inkOn(ColorManager.primary),
            ),
          ),
          AppSpace.sm.hBox,
          Text(
            label,
            style: context.bodyMedium
                .size(15)
                .w600
                .colorExt(ColorManager.textPrimary),
          ),
        ],
      ),
    );
  }
}

/// Wide horizontal row for one open room/live inside the side list: cover
/// thumbnail on the start edge + name, country flag, listeners/gifts counts
/// and a party/live tag. The parent [MultiTapCard] owns the tap
/// (pop-then-switch), so this is a presentation-only widget.
class _RoomSideCard extends StatelessWidget {
  final RoomEntity room;
  final bool isLive;

  const _RoomSideCard({required this.room, this.isLive = false, super.key});

  @override
  Widget build(BuildContext context) {
    final gifts = room.giftPrice ?? '';

    return Container(
      padding: context.paddingAll(8),
      decoration: BoxDecoration(
        // Blend the room card into the app body instead of a flat white card:
        // reuse the SAME panel body gradient (`regions.body`) the scaffold paints.
        gradient: ColorManager.bodyBackgroundGradient,
        borderRadius: 16.radius,
        border: Border.all(color: ColorManager.primary),
      ),
      child: Row(
        children: [
          // Cover thumbnail.
          EntityImage(image: room.cover ?? '', name: room.name ?? '', size: 72.w, boxFit: BoxFit.cover),
          AppSpace.md.wBox,
          // Name + flag, then listeners + gifts.
          Expanded(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        room.name ?? '',
                        style: context.bodyLarge
                            .size(15)
                            .w600
                            .colorExt(ColorManager.textPrimary),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                    PlaceView('user.flag', args: {...room.countryFlagArgs, 'width': 16.0, 'height': 16.0, 'padStart': 6.0}),
                  ],
                ),
                AppSpace.sm.hBox,
                Row(
                  children: [
                    Icon(
                      Icons.headset,
                      size: 14.sp,
                      color: ColorManager.secondaryText,
                    ),
                    AppSpace.xs.wBox,
                    Text(
                      '${room.visitorsCount ?? 0}',
                      style: context.bodySmall
                          .size(12)
                          .colorExt(ColorManager.secondaryText),
                    ),
                    if (gifts.isNotEmpty) ...[
                      AppSpace.md.wBox,
                      PlaceWidget('wallet.coin_icon', args: {'kind': 'diamondsIcon', 'height': 14.h, 'width': 14.w}),
                      AppSpace.xs.wBox,
                      Text(
                        gifts,
                        style: context.bodySmall
                            .size(12)
                            .colorExt(ColorManager.secondaryText),
                      ),
                    ],
                  ],
                ),
              ],
            ),
          ),
          AppSpace.sm.wBox,
          // Party tag ("حفلة") for audio rooms, live tag ("لايف") for streams.
          Container(
            padding: context.paddingSymmetric(horizontal: 10, vertical: 4),
            decoration: BoxDecoration(
              color: ColorManager.primary,
              borderRadius: 12.radius,
            ),
            child: Text(
              (isLive ? RoomStrings.live : RoomStrings.party).tr(),
              style: context.bodySmall
                  .size(11)
                  .w600
                  .colorExt(ColorManager.inkOn(ColorManager.primary)),
            ),
          ),
        ],
      ),
    );
  }
}

/// Closes every room route on top of the stack, however many were stacked, and lands on the layout (or the lives page). Returns whether the room
/// is really off the screen afterwards: the teardown that follows must not run for a room the user is still looking at.
Future<bool> closeRoomRoutes(BuildContext navContext, {void Function(BuildContext)? replaceWith}) async {
  final streamsPage = RoomRoutes.streamsPage;
  void replace() => (replaceWith ?? (c) => unawaited(Navigator.of(c).pushNamedAndRemoveUntil(Routes.layout, (_) => false)))(navContext);
  // Pop back to where the user came from (lives page when the live was
  // opened from it, else layout/first); the SDK's leave() inside exitRoom()
  // handles popping the room route, so we don't pop the room screen manually.
  String? stoppedAt;
  final popped = <String?>[];
  Navigator.popUntil(
    navContext,
    (route) {
      // The lives page is told by the live feature: without it (a client build that does not carry live) it is null, and a route with no name (the
      // exit panel itself, a dialog) would equal it and stop the pop on the first route: nothing closed (Tego, 11-20).
      final name = route.settings.name;
      final stop = (name != null && name == streamsPage) || name == Routes.layout || route.isFirst;
      if (stop) {
        stoppedAt = route.settings.name;
      } else {
        popped.add(route.settings.name);
      }
      return stop;
    },
  );
  roomTrace('ROOM_EXIT', 'closeRoomRoutes popped=$popped stoppedAt=$stoppedAt livesPage=$streamsPage active=${di<RoomStateManager>().isActive}');
  // The room's own route is closed here, not by the leave. popUntil stops at the first route of the stack, and a room that IS the first route (the
  // app opened into it, or the stack was replaced on the way in) used to be left on screen, waiting for the engine's leave to close it: a room whose
  // join never finished has no leave to answer, and the user could not get out (Tego, 11-20).
  final stack = di<RoomStateManager>();
  final stoppedAtLivesPage = stoppedAt != null && stoppedAt == streamsPage;
  if ((stack.isActive || RoomRoutes.isStageRoute(stoppedAt)) && stoppedAt != Routes.layout && !stoppedAtLivesPage) {
    roomTrace('ROOM_EXIT', 'closeRoomRoutes replaces the stack with layout');
    try {
      replace();
    } catch (e, st) {
      logSwallowed(e, st, 'closeRoomRoutes.replace');
    }
  }
  if (_roomRoutesGone(navContext)) return true;
  roomTrace('ROOM_EXIT', 'pop failed: the room is still on top (${_topRoute(navContext)?.settings.name}); trying to replace the stack');
  try {
    replace();
  } catch (e, st) {
    logSwallowed(e, st, 'closeRoomRoutes.replace');
  }
  if (_roomRoutesGone(navContext)) return true;
  roomTrace('ROOM_EXIT', 'pop failed: the room is still on top (${_topRoute(navContext)?.settings.name}) after the replace');
  return false;
}

Route<dynamic>? _topRoute(BuildContext navContext) {
  Route<dynamic>? top;
  Navigator.of(navContext).popUntil((r) {
    top = r;
    return true;
  });
  return top;
}

bool _roomRoutesGone(BuildContext navContext) {
  final top = _topRoute(navContext);
  return top != null && !RoomRoutes.isStageRoute(top.settings.name) && top is! PopupRoute;
}

/// The navigator context an exit works on: the navigator the panel itself sits in (it holds the panel and the room the user is looking at), not
/// the app's navKey, which on a device did not close anything (Tego, 11-20). The app's one is only the fallback when the panel has none.
BuildContext exitNavContext(BuildContext panelContext) {
  final app = SafeNavigator.context;
  final own = Navigator.maybeOf(panelContext);
  if (own != null) {
    if (!identical(own, SafeNavigator.state)) roomTrace('ROOM_EXIT', 'the panel navigator is not the app navKey navigator (navKey mounted=${app != null})');
    return own.context;
  }
  roomTrace('ROOM_EXIT', 'the panel has no navigator: using the app one (mounted=${app != null})');
  return app ?? Navigator.of(panelContext, rootNavigator: true).context;
}

/// The exit action of the panel. It is never held back by the connection: offline the user is told in a light toast and the room is closed all the
/// same (the bounded exit lets go of a leave that cannot answer), so the exit button cannot look dead.
Future<void> leaveRoomFromPanel(BuildContext panelContext, {required bool? connected}) async {
  roomTrace('ROOM_EXIT', '_onExit start connected=$connected room=${di<RoomStateManager>().currentRoomId}');
  if (connected != true) {
    roomTrace('ROOM_EXIT', '_onExit offline: leaving anyway');
    AppToast.info(panelContext, StringManager.noConnection.tr());
  }
  EntroSignal.showEntro.value = null;
  final navContext = exitNavContext(panelContext);
  final closed = await closeRoomRoutes(navContext);
  if (!closed) {
    // The room is still on screen: tearing it down now would leave a dead room the user can neither use nor leave.
    roomTrace('ROOM_EXIT', 'pop failed: the teardown is not run');
    return;
  }
  await di<RoomStateManager>().exitRoomBounded(navContext);
  roomTrace('ROOM_EXIT', '_onExit done');
}
