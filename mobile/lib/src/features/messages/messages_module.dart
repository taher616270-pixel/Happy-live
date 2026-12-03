import 'package:general/src/features/chats/common/messages_parameter.dart';
import 'package:general/src/features/chats/chats_routes.dart';
import 'package:general/src/core/base/places.dart';
import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/features/chats/data/engine/media_storage_uploader.dart';
import 'package:general/src/features/messages/chat_share_target.dart';
import 'package:general/src/features/messages/chat_user_presence.dart';
import 'package:general/src/features/messages/stranger_message_cap.dart';
import 'package:general/src/features/chats/data/engine/chat_repository.dart';
import 'package:general/src/features/chats/data/engine/realtime_client.dart';

import 'package:general/src/features/messages/data/data_source/base_messages_remote_data_source.dart';
import 'package:general/src/features/messages/data/repository_imp/repository_imp.dart';
import 'package:general/src/features/messages/domain/repository/base_messages_repository.dart';
import 'package:general/src/features/messages/domain/usecases/close_chat_uc.dart';
import 'package:general/src/features/messages/domain/usecases/online_user_uc.dart';
import 'package:general/src/features/messages/domain/usecases/send_message_all_uc.dart';
import 'package:general/src/features/messages/presentation/messages/blocs/fetch_messages/fetch_messages_bloc.dart';
import 'package:general/src/features/messages/presentation/messages/blocs/send_message/send_messages_bloc.dart';
import 'package:general/src/features/messages/presentation/messages/blocs/text_field_bloc/text_field__bloc.dart';
import 'package:general/src/features/messages/presentation/messages/blocs/toggle_app_bar/toggle_app_bar_bloc.dart';
import 'package:general/src/features/messages/presentation/messages/blocs/user_online/user_online_bloc.dart';
import 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

class MessagesModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    di.registerLazySingleton<BaseMessagesRemoteDataSource>(
      () => MessagesRemoteDataSourceImp(di()),
    );
    di.registerLazySingleton<MediaStorageUploader>(
      () => di<BaseMessagesRemoteDataSource>(),
    );
    di.registerLazySingleton<BaseMessagesRepository>(
      () => MessagesRepositoryImp(di<BaseMessagesRemoteDataSource>()),
    );

    di.registerLazySingleton(() => OnlineUserUC(di()));
    di.registerLazySingleton(() => CloseChatUC(di()));
    di.registerLazySingleton(
        () => SendMessageAllUseCase(baseRepositoryChat: di()));

    di.registerLazySingleton(() => UserOnlineBloc(di()));
    di.registerLazySingleton<TextFieldBloc>(
        () => TextFieldBloc(
            onRecordingStarted: () =>
                di<ToggleAppBarBloc>().add(const InitAppBarEvent())),
        dispose: (bloc) => bloc.close());
    di.registerLazySingleton(() =>
        SendMessagesBloc(di<ChatRepository>()));
    di.registerLazySingleton(() => FetchMessagesBloc(
        di(), di<ChatRepository>(), di<RealtimeClient>()));
    di.registerLazySingleton(() => ToggleAppBarBloc());

    StrangerMessageCap.listen();
    Places.register(
        shareSendPlace, PlaceEntry(id: 'chats', data: {'call': ChatShareTarget().call}));
    Places.register(chatsPresencePlace, ChatUserPresence(() => di<OnlineUserUC>()).entry);
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case ChatsRoutes.messages:
        final parameter = settings.arguments as MessagesParameter;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => MessagesPage(params: parameter),
        );

      default:
        return null;
    }
  }
}
