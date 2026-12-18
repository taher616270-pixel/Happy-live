import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/chats_assets.dart';
import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart' show Icons;
import 'package:flutter/widgets.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';
import 'package:general/src/core/widgets/nav_bar_icon.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:general/src/features/chats/presentation/chats/view/chats_page.dart';
import 'package:general/src/features/chats/presentation/chats_unavailable_page.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/ui/app_loading.dart';
import 'package:general/src/core/ui/app_empty_state.dart';
import 'package:general/src/core/app_settings/settings_fetcher.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:easy_localization/easy_localization.dart';

const String chatsNavTabId = 'chat';

/// The chat tab's page: the chat when realtime is ready, the unavailable page when the server said it is not,
/// a loading state while the answer is not known yet.
class ChatsTabGate extends StatefulWidget {
  const ChatsTabGate({super.key, this.ready, this.chatBuilder, this.exhausted, this.retry});

  final ValueListenable<bool?>? ready;

  /// True once the settings answer is overdue; the page then shows an error with a retry instead of loading.
  /// Null lets the gate time the fetcher's own retry schedule itself (see [_ChatsTabGateState._armGaveUp]).
  final ValueListenable<bool>? exhausted;
  final VoidCallback? retry;

  /// Builds the chat itself; the real page unless a test stands in for it.
  final WidgetBuilder? chatBuilder;

  @override
  State<ChatsTabGate> createState() => _ChatsTabGateState();
}

class _ChatsTabGateState extends State<ChatsTabGate> {
  ValueListenable<bool?> get _ready => widget.ready ?? RemoteAppConfig.realtimeListenable;

  /// The base fetcher retries on a schedule and then stops without a signal; the gate
  /// runs that same schedule on its own clock so the retry button appears exactly when
  /// the fetcher has given up, instead of loading forever.
  final ValueNotifier<bool> _gaveUp = ValueNotifier<bool>(false);
  Timer? _gaveUpTimer;
  ValueListenable<bool> get _exhausted => widget.exhausted ?? _gaveUp;
  bool _retrying = false;

  @override
  void initState() {
    super.initState();
    _exhausted.addListener(_onExhausted);
    _armGaveUp();
  }

  @override
  void dispose() {
    _gaveUpTimer?.cancel();
    _exhausted.removeListener(_onExhausted);
    _gaveUp.dispose();
    super.dispose();
  }

  void _armGaveUp() {
    if (widget.exhausted != null) return;
    _gaveUpTimer?.cancel();
    var wait = Duration.zero;
    for (var attempt = 0; attempt <= SettingsFetcher.maxAttempts; attempt++) {
      final step = SettingsFetcher.firstDelay * (1 << attempt);
      wait += step > SettingsFetcher.maxDelay ? SettingsFetcher.maxDelay : step;
    }
    _gaveUpTimer = Timer(wait, () => _gaveUp.value = true);
  }

  void _onExhausted() {
    if (_exhausted.value && _retrying && mounted) setState(() => _retrying = false);
  }

  void _retry() {
    setState(() => _retrying = true);
    _gaveUp.value = false;
    _armGaveUp();
    (widget.retry ?? SettingsFetcher.request)();
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool?>(
      valueListenable: _ready,
      builder: (_, ready, __) => switch (ready) {
        true => widget.chatBuilder?.call(context) ?? const ChatsPage(),
        false => const ChatsUnavailablePage(),
        null => ValueListenableBuilder<bool>(
          valueListenable: _exhausted,
          builder: (context, gaveUp, _) => gaveUp && !_retrying
              ? AppEmptyState(
                  icon: Icons.error_outline_rounded,
                  title: StringManager.someWrong,
                  message: StringManager.unableToConnect,
                  actionLabel: StringManager.tryAgain.tr(),
                  onAction: _retry,
                )
              : const AppLoading(),
        ),
      },
    );
  }
}

class ChatUnreadBadge extends ChangeNotifier implements ValueListenable<int> {
  ChatUnreadBadge({Stream<List<RoomWithLast>>? Function()? source}) : _source = source ?? _roomsFromDi;

  final Stream<List<RoomWithLast>>? Function() _source;
  StreamSubscription<dynamic>? _sub;
  int _value = 0;

  static Stream<List<RoomWithLast>>? _roomsFromDi() => di.isRegistered<RoomsDao>() ? di<RoomsDao>().watchRoomsWithLast() : null;

  @override
  int get value => _value;

  /// The same sum as the "Unread" tab (chats and groups, never a channel).
  void _bind() {
    _sub?.cancel();
    _sub = _source()?.listen((rooms) {
      final next = totalUnreadOfRooms(rooms);
      if (next == _value) return;
      _value = next;
      notifyListeners();
    });
  }

  @override
  void addListener(VoidCallback listener) {
    final first = !hasListeners;
    super.addListener(listener);
    if (first) _bind();
  }

  @override
  void removeListener(VoidCallback listener) {
    super.removeListener(listener);
    if (!hasListeners) {
      _sub?.cancel();
      _sub = null;
    }
  }
}

final NavTab chatsNavTab = NavTab(
  id: chatsNavTabId,
  order: 30,
  hidesOverlayStrips: true,
  feature: 'chat',
  labelKey: ChatStrings.chat,
  pageBuilder: (_) => const ChatsTabGate(),
  iconBuilder: (context, {required active}) => NavBarIcon(
    tabIndex: 2,
    isSelected: active,
    fixedImageAsset: ChatsAssets.chats,
    size: 28.5.h,
  ),
  unread: ChatUnreadBadge(),
);
