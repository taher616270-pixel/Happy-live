import 'package:general/src/features/room_emoji/emoji_stamp.dart';
import 'package:flutter/material.dart';
import 'package:general/src/core/base/app_hooks.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room_emoji/data/room_emoji_remote_data_source.dart';
import 'package:general/src/features/room_emoji/data/room_emoji_repository_imp.dart';
import 'package:general/src/features/room_emoji/domain/room_emoji_repository.dart';
import 'package:general/src/features/room_emoji/domain/use_case/emoji_uc.dart';
import 'package:general/src/features/room_emoji/domain/use_case/fetch_emojis_category_uc.dart';
import 'package:general/src/features/room_emoji/presentation/buttons/emojie_controller.dart';
import 'package:general/src/features/room_emoji/presentation/buttons/emojie_widget.dart';
import 'package:general/src/features/room_emoji/presentation/manager/emojie_bloc.dart';
import 'package:general/src/features/room_emoji/presentation/manager/emojie_event.dart';
import 'package:general/src/features/room_emoji/room_emoji_places.dart';
import 'package:get_it/get_it.dart';

/// The room's emoji (an addon of the room): the catalogue calls, the emoji sheet, the emoji a member shows over his seat, the
/// message that carries it. Without it the room has no emoji tile, no emoji layer on seats and does not know the message.
class RoomEmojiModule implements FeatureModule, AppConfigAware, LanguageAware {
  @override
  void registerDependencies(GetIt di) {
    emojiStamp.announce('emoji_time', 'room_emoji');
    di.registerLazySingleton(() => RoomEmojiRemoteDataSource(di()));
    di.registerLazySingleton<RoomEmojiRepository>(() => RoomEmojiRepositoryImp(di()));
    di.registerLazySingleton(() => EmojiUC(di()));
    di.registerLazySingleton(() => FetchEmojisCategoryUc(di()));
    di.registerLazySingleton(() => EmojieBloc(
          emojieUseCase: di(),
          emojisCategoryUc: di(),
        ));
    registerRoomEmojiPlaces();
  }

  /// The panel marked the emoji catalog stale: fetch it again.
  @override
  Future<void> onAppConfig(AppConfigSnapshot snapshot) async {
    if (snapshot.refreshes('emoji')) {
      GetIt.I<EmojieBloc>().add(const FetchEmojisCategoryEvent());
    }
  }

  /// The emoji names come back in the app language.
  @override
  Future<void> onLanguageChanged(String languageCode) async {
    GetIt.I<EmojieBloc>().add(const FetchEmojisCategoryEvent());
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}
