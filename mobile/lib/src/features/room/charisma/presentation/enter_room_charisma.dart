import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/charisma/presentation/charisma_visibility.dart';
import 'package:general/src/features/room/charisma/data/model/charisma_model.dart';
import 'package:general/src/features/room/charisma/presentation/bloc/charisma_bloc.dart';
import 'package:general/src/features/room/charisma/presentation/charisma_places.dart';
import 'package:general/src/features/room/presentation/manager/room_mode/room_mode_cubit.dart';

/// The audio room's reaction to a parsed enter-room answer (registered as
/// [EnterRoomHooks.onParsed] by RoomModule): show or hide the charisma layer
/// and seed the seat badges from the server-authoritative payload, so a
/// (re)joiner sees correct numbers with zero resync.
void applyEnterRoomCharisma(Map<String, dynamic> json) {
  final charismaVisible = json['charisma_status'] ?? false;
  CharismaVisibility.visible.value = charismaVisible;
  di<RoomOverlayCubit>().setCharismaVisible(charismaVisible);
  _seedCharismaFromEnterRoom(json, charismaVisible == true);
}

/// Seeds the charisma seat-state render from the server-authoritative
/// enter-room payload: `receiver_charisma_totals` (everybody who received), and from
/// an older server each seated user's `charisma_total` plus the room owner's
/// `owner_charisma_total`. When charisma is off, clears any stale render. The
/// dispatch is deferred so it never re-enters CharismaBloc while it (or the room)
/// is still being built during entry.
void _seedCharismaFromEnterRoom(Map<String, dynamic> json, bool charismaVisible) {
  scheduleMicrotask(() {
    final bloc = di<CharismaBloc>();
    if (bloc.isClosed) return;

    if (!charismaVisible) {
      bloc.add(const InitCharismaEvent());
      return;
    }

    final updates = <CharismaModel>[];

    final mics = json['microphones'];
    if (mics is List) {
      for (final m in mics) {
        if (m is! Map) continue;
        final userId = int.tryParse('${m['id']}') ?? 0;
        if (userId <= 0) continue;
        final total = AppNum.toInt64(m['charisma_total']);
        if (total <= 0) continue;
        updates.add(CharismaModel(
          userId: userId,
          total: AppNum.adaptive(total),
          position: 0,
          totalValue: total,
        ));
      }
    }

    final ownerId = int.tryParse('${json['owner_id']}') ?? 0;
    final ownerTotal = AppNum.toInt64(json['owner_charisma_total']);
    if (ownerId > 0 &&
        ownerTotal > 0 &&
        !updates.any((e) => e.userId == ownerId)) {
      updates.add(CharismaModel(
        userId: ownerId,
        total: AppNum.adaptive(ownerTotal),
        position: 0,
        totalValue: ownerTotal,
      ));
    }

    if (updates.isNotEmpty) {
      bloc.add(UpdateCharismaEvent(data: updates));
    }
    // everybody who received in the room, wherever he sits (an older server does not send it)
    renderCharismaTotals(json);
  });
}
