import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/features/layout/notifications/bloc/system_chat_bloc.dart';
import 'package:general/src/features/layout/notifications/get_system_chat_uc.dart';
import 'package:general/src/features/layout/notifications/notification_screen.dart';
import 'package:general/src/features/layout/notifications/notifications_data.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';
import 'package:general/src/features/layout/notifications/system_messages_source_impl.dart';
import 'package:general/src/core/base/push_kinds.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/profile_header_action.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:general/src/core/services/notification/notification_service.dart';
import 'package:general/src/features/layout/presentation/first_info_guard.dart';
import 'package:general/src/features/layout/presentation/first_info_page.dart';
import 'package:general/src/features/layout/presentation/menu/notifications_bell.dart';
import 'package:general/src/features/layout/layout_looks.dart';
import 'package:general/src/features/layout/view/base_nav_tabs.dart';
import 'package:general/src/features/ui_theme/theme_screens.dart';

/// The app shell: the bottom-navigation scaffold every signed-in screen sits
/// in. It registers the base's one tab (profile) — every other tab is
/// registered by the feature that owns it — and owns the one route that picks
/// the shell for the active UI variant.
///
/// A UI variant can replace the shell: which shell is active is a theme-registry
/// lookup inside [buildLayoutScreen], not a conditional chain here. Without a
/// variant layout the default `LayoutPage` is used: a Material bottom bar that
/// rebuilds the page on every switch.
/// Only a push that is about the inbox refreshes it; a chat message or any other kind never asks the server.
void _refreshInbox(Map<String, dynamic> data) {
  final isInboxPush =
      data.containsKey(NotificationService.inboxTypeKey) || data.containsKey(NotificationService.inboxIdKey);
  if (isInboxPush && SystemMessagesSources.available) {
    SystemMessagesSources.current.load(showLoading: false);
  }
}

class LayoutModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    navTabs.register(profileNavTab);
    registerLayoutLooks();
    registerLayoutChromePlace();
    profileHeaderActions.register(notificationsBellAction);
    di.registerLazySingleton<NotificationsRemoteDataSource>(
      () => NotificationsRemoteDataSourceImp(di<DioFactory>()),
    );
    di.registerLazySingleton<NotificationsRepository>(
      () => NotificationsRepositoryImp(di()),
    );
    di.registerLazySingleton(() => GetSystemChatUC(di()));
    di.registerLazySingleton<GetSystemChatBloc>(
        () => GetSystemChatBloc(getSystemChatUC: di()));
    SystemMessagesSources.provide(InboxSystemMessages(
        () => di<GetSystemChatBloc>(), () => di<NotificationsRepository>()));
    // A push about the inbox that arrives while the app is open: the inbox and its counters refresh.
    PushKinds.foregroundListeners
      ..removeWhere((l) => l == _refreshInbox)
      ..add(_refreshInbox);
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    switch (settings.name) {
      case Routes.layout:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => FirstInfoGuard(builder: (_) => buildLayoutScreen()),
        );

      case Routes.firstInfo:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const FirstInfoPage(),
        );

      case Routes.notificationScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => NotificationScreen(
            openId: settings.arguments is Map
                ? int.tryParse('${(settings.arguments as Map)['id']}')
                : null,
          ),
        );

      default:
        return null;
    }
  }
}
