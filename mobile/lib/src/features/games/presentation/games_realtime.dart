import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

/// The realtime event of the games. The base dispatcher hands it over by name.

/// The server changed what this user may do with games: the live `game_available` follows it.
final RealtimeEventHandler gameStatusHandler = RealtimeEventHandler(
  id: 'status-user',
  feature: 'games',
  handle: (payload) {
    if (payload is! Map) return;
    final data = Map<String, dynamic>.from(payload);
    if (data.isEmpty) return;
    final current = MyDataModel.getInstance();
    if (kDebugMode) Methods.printLog('Game status =====> $data');
    // Every key of the status is a field some feature owns, so it is kept as it came.
    MyDataModel.updateInstance(extras: current.extras.merge(data, const {}));
    di<FetchUserDataBloc>()
        .add(UpdateLocalDataEvent(userEntity: MyDataModel.getInstance()));
  },
);
