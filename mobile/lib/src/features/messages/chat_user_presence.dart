import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/constants/enums.dart';
import 'package:general/src/features/chats/common/relative_time.dart';
import 'package:general/src/features/messages/domain/usecases/online_user_uc.dart';
import 'package:general/src/features/messages/presentation/messages/blocs/user_online/user_online_bloc.dart';

const String chatsPresencePlace = 'chats.presence';

class ChatUserPresence {
  ChatUserPresence(this._useCase);

  final OnlineUserUC Function() _useCase;
  final Map<String, _Watch> _watches = {};

  ValueListenable<Map<String, Object?>> watch(String userId) {
    final existing = _watches[userId];
    if (existing != null) {
      existing.count++;
      return existing.status;
    }
    final w = _Watch(UserOnlineBloc(_useCase()))..count = 1;
    _watches[userId] = w;
    w.sub = w.bloc.stream.listen((s) => w.status.value = <String, Object?>{
          'online': s.online == 1,
          'lastSeen': s.lastSeen,
          'loaded': s.reqState == RequestState.loaded,
        });
    w.bloc.add(UserOnlineEvent(userId: userId));
    return w.status;
  }

  void release(String userId) {
    final w = _watches[userId];
    if (w == null) return;
    if (--w.count > 0) return;
    _watches.remove(userId);
    w.bloc.add(const StopUserPresenceEvent());
    w.sub?.cancel();
    w.bloc.close();
    w.status.dispose();
  }

  PlaceEntry get entry => PlaceEntry(id: 'chats', data: {
        'watch': watch,
        'release': release,
        'relativeTime': RelativeTime.fromIso,
        'ticker': RelativeTimeTicker.instance,
      });
}

class _Watch {
  _Watch(this.bloc);

  final UserOnlineBloc bloc;
  final ValueNotifier<Map<String, Object?>> status = ValueNotifier<Map<String, Object?>>(
      const <String, Object?>{'online': false, 'lastSeen': null, 'loaded': false});
  StreamSubscription<UserOnlineState>? sub;
  int count = 0;
}
