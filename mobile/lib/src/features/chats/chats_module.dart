import 'package:general/src/features/chats/chats_routes.dart';
import 'package:general/src/core/base/places.dart';
import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/chats/chat_push_routes.dart';
import 'package:general/src/features/chats/presentation/share/chat_share_sheet.dart';
import 'package:general/src/features/chats/data/engine/chat_engine.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/features/chats/data/share_key_settings.dart';
import 'package:general/src/features/chats/data/link_preview_service.dart';
import 'package:general/src/features/chats/data/contact_discovery_service.dart';
import 'package:general/src/features/chats/data/data_source/chats_remote_data_source.dart';
import 'package:general/src/features/chats/data/repository_imp/repository_imp.dart';
import 'package:general/src/features/chats/domain/repository/chats_repository.dart';
import 'package:general/src/features/chats/domain/usecases/delete_chat_uc.dart';
import 'package:general/src/features/chats/presentation/chats_nav_tab.dart';
import 'package:general/src/features/chats/presentation/chats_opener.dart';
import 'package:general/src/features/chats/presentation/chats/bloc/delete_chat_manager/delete_chat_bloc.dart';
import 'package:general/src/features/chats/presentation/chats/view/chats_page.dart';
import 'package:general/src/features/chats/data/admin_contact_settings.dart';
import 'package:general/src/features/chats/data/admin_messages_feed.dart';
import 'package:general/src/features/chats/presentation/admin_contact/admin_contact_screen.dart';

class ChatsModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    registerChatEngine(di);
    di.registerLazySingleton(() => ShareKeySettings(di()));
    di.registerLazySingleton(() => LinkPreviewService(di<DioFactory>()));
    Places.register(
        'share.key',
        PlaceEntry(id: 'chats', data: {
          'call': (Map<String, Object?> args) async =>
              <String, Object?>{'key': await di<ShareKeySettings>().sharedKey()},
        }));
    shareDestinations.register(chatShareDestination);
    navTabs.register(chatsNavTab);
    Places.register(chatsOpenPlace, ChatsOpener().entry);
    notificationRoutes.register(groupChatPushRoute);
    notificationRoutes.register(channelChatPushRoute);
    notificationRoutes.register(directChatPushRoute);
    notificationRoutes.register(systemMessagePushRoute);
    di.registerLazySingleton(() => AdminContactSettings(di<DioFactory>()));
    di.registerLazySingleton(() => AdminMessagesFeed());
    pushPayloadReaders.register(chatPushPayloadReader);
    di.registerLazySingleton<ChatsRemoteDataSource>(
      () => ChatsRemoteDataSourceImp(di<DioFactory>()),
    );
    di.registerLazySingleton<ChatsRepository>(
      () => ChatsRepositoryImp(di()),
    );

    di.registerLazySingleton(() => DeleteChatUC(di()));

    di.registerLazySingleton(() => DeleteChatBloc(deleteChatUseCase: di()));

    di.registerLazySingleton<ContactDiscoveryService>(
      () => ContactDiscoveryService(di<DioFactory>()),
    );
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case ChatsRoutes.chatsPage:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const ChatsPage(),
        );

      case ChatsRoutes.adminContactScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const AdminContactScreen(),
        );

      default:
        return null;
    }
  }
}
