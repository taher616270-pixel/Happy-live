import 'package:general/src/features/room/charisma/charizma_config.dart';
import 'package:flutter/material.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/network/api_client.dart';
import 'package:general/src/features/room/charisma/data/charisma_remote_data_source.dart';
import 'package:general/src/features/room/charisma/data/charisma_repository_imp.dart';
import 'package:general/src/features/room/charisma/domain/charisma_repository.dart';
import 'package:general/src/features/room/charisma/domain/use_case/get_charisma_extra_data_uc.dart';
import 'package:general/src/features/room/charisma/domain/use_case/get_charisma_levels_uc.dart';
import 'package:general/src/features/room/charisma/domain/use_case/reset_charisma_uc.dart';
import 'package:general/src/features/room/charisma/domain/use_case/start_charisma_uc.dart';
import 'package:general/src/features/room/charisma/presentation/bloc/charisma_bloc.dart';
import 'package:general/src/features/room/charisma/presentation/charisma_places.dart';
import 'package:general/src/features/room/charisma/presentation/enter_room_charisma.dart';
import 'package:general/src/features/room/charisma/presentation/lucky_box_sent_handler.dart';
import 'package:get_it/get_it.dart';

/// The charisma (a setting of the room): the totals each member's gifts add on the seats and the tier shown on them, started and
/// reset by the owner. Its own calls, blocs, the badge on the seat, the owner's two tiles, the messages and the hooks on entering the
/// room and on a gift frame. Without it the room has no charisma and does not know its messages.
class CharizmaModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    charismaBadgeEnabled.listen();
    di.registerLazySingleton(() => CharismaRemoteDataSource(ApiClient(di())));
    di.registerLazySingleton<CharismaRepository>(() => CharismaRepositoryImp(di()));
    di.registerLazySingleton(() => StartCharismaUC(di()));
    di.registerLazySingleton(() => ResetCharismaUC(di()));
    di.registerLazySingleton(() => GetCharismaExtraDataUC(di()));
    di.registerLazySingleton(() => GetCharismaLevelsUC(di()));
    di.registerLazySingleton<CharismaBloc>(() => CharismaBloc(
        startCharismaUC: di(),
        resetCharismaUC: di(),
        getCharismaExtraDataUC: di(),
        getCharismaLevelsUC: di()));
    EnterRoomHooks.provide(applyEnterRoomCharisma);
    RoomServerGiftFrameTap.provide(renderCharismaTotals);
    RoomExtraDataRequests.provide((roomId) => di<CharismaBloc>().add(GetCharismaExtraDataEvent(roomId: roomId)));
    roomMessageHandlers.register(luckyBoxSentCharismaHandler);
    registerCharismaPlaces();
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}
