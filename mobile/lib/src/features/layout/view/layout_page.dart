import 'dart:async';
import 'dart:io';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/nav_bar_now.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';
import 'package:general/src/features/layout/layout_looks.dart';
import 'package:general/src/features/layout/view/bars/classic_nav_bar.dart';
import 'package:general/src/features/layout/view/layout_shell_mixin.dart';
import 'package:general/src/features/layout/view/nav_tab_shell.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

class LayoutPage extends StatefulWidget {
  const LayoutPage({super.key});

  @override
  State<LayoutPage> createState() => _LayoutPageState();
}

class _LayoutPageState extends State<LayoutPage>
    with WidgetsBindingObserver, LayoutShellMixin<LayoutPage> {
  final PageStorageBucket _bucket = PageStorageBucket();
  final NavTabShell _shell = NavTabShell();

  /// Tabs opened at least once: with the keep-alive shell look an unopened tab is not built until its first visit, then stays.
  final Set<String> _loaded = {};

  /// What this bar DRAWS now, after the look hid and added tabs: read every time, so a look that changes follows. A feature asks it about its own tab (the live leaves the home's strip only
  /// when this bar has its tab). It holds this page only while it is the answer ([NavBarNow.clear] with it, on dispose).
  // NavBarNow.clear compares this function by identity, so it stays one stored closure and not a method tear-off.
  // ignore: prefer_function_declarations_over_variables
  late final Set<String> Function() _barIds = () => {for (final t in _shell.tabs) t.id};

  /// A look that hides tabs hides them before the first one opens. Read here only for that; the build reads the look again.
  void _applyShellLook(LayoutShellLook? look) {
    _shell.hidden = look?.hiddenTabs ?? const {};
    _shell.extra = look?.extraTabs ?? const [];
    _shell.icons = look?.tabIcons ?? const {};
    _shell.labels = look?.tabLabels ?? const {};
  }

  @override
  void dispose() {
    NavBarNow.clear(_barIds);
    super.dispose();
  }

  @override
  void initState() {
    _applyShellLook(Look.of<LayoutShellLook>(layoutShellPoint));
    NavBarNow.provide(_barIds);
    final start = _shell.start(ConstantsManager.defaultScreen);
    _loaded.add(start.id);
    di<LayoutBloc>().add(SelectNavTabEvent(start.id));

    if (Platform.isAndroid) {
      ConstantsManager.devicePlatform = StringManager.android;
    } else if (Platform.isIOS) {
      ConstantsManager.devicePlatform = StringManager.ios;
    }

    // Phase 1: Critical data needed immediately
    if (!di<FetchUserDataBloc>().state.reqState.isLoaded) {
      di<FetchUserDataBloc>().add(
        const FetchMyDataEvent(isLoading: false, loadSettings: true),
      );
    }

    // Phase 2: Important but can wait for first frame
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!di<ConfigAppBloc>().state.requestState.isLoaded) {
        di<ConfigAppBloc>().add(
          ConfigAppEvent(
            devicePLATFORM: ConstantsManager.devicePlatform,
            versionApp: ConstantsManager.appVersionCode.toString(),
          ),
        );
      } else {
        checkForUpdate();
      }

      // Nothing to pre-fetch at layout init.

      // Catalog categories moved OFF cold-start — the screens that use them
      // self-load them on first open.

      Methods.safeSubscribeToTopic();

      // The realtime connection (and whoever follows it) starts here, because
      // LayoutPage mounts only after login + DI is complete. It never breaks the app.
      unawaited(RealtimeLinks.start());

    });

    WidgetsBinding.instance.addObserver(this);
    super.initState();
  }

  /// Publishes the tab the shell just moved to (bar tap, back button).
  void _show(String id) {
    _loaded.add(id);
    final bar = _shell.tabs;
    di<LayoutBloc>().add(SelectNavTabEvent(id,
        index: bar.indexWhere((t) => t.id == id)));
  }

  void _onTap(NavTab tab) {
    if (_shell.tap(tab)) _show(tab.id);
  }

  Future<bool> _onWillPop() async {
    if (!_shell.back()) {
      _show(_shell.firstId!);
      return false;
    } else {
      final shouldClose = await AppDialog.open<bool>(
        context: context,
        builder: (context) => AppDialog.animated(
          title: StringManager.note.tr(),
          description: StringManager.areYouSureExit.tr(),
          onTap: () async {
            if (ActiveSessions.any) {
              final navContext = SafeNavigator.context;
              if (navContext == null) {
                Navigator.of(context).pop(true);
                return;
              }
              await ActiveSessions.leave(navContext, then: () {
                Navigator.of(context).pop(true);
              });
            } else {
              Navigator.of(context).pop(true);
            }
          },
        ),
      );
      return shouldClose ?? false;
    }
  }

  /// The tab's page: the one its feature builds (a feature that dresses its page in looks chooses the look inside that page).
  Widget _page(NavTab tab) => Builder(builder: tab.pageBuilder);

  @override
  Widget build(BuildContext context) {
    return BlocListener<ConfigAppBloc, ConfigAppState>(
        bloc: di<ConfigAppBloc>(),
        listener: (context, state) {
          checkForUpdate();
          // The panel's switches (optional tabs) may have moved tabs in or out.
          setState(() {});
        },
        child: BlocConsumer<LayoutBloc, LayoutState>(
          bloc: di<LayoutBloc>(),
          // Someone else asked for a tab (a screen's "go back"): follow it.
          listenWhen: (prev, curr) => curr.tabId != _shell.activeId,
          listener: (context, state) {
            if (_shell.moveTo(state.tabId) && state.tabId != null) _loaded.add(state.tabId!);
          },
          buildWhen: (prev, curr) => prev.tabId != curr.tabId,
          builder: (context, _) {
            // A tab's availability can hang on the signed-in user.
            return BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
                bloc: di<FetchUserDataBloc>(),
                buildWhen: (prev, curr) => prev.userEntity != curr.userEntity,
                builder: (context, _) => LookBuilder<LayoutShellLook>(
                  point: layoutShellPoint,
                  builder: (context, shellLook) {
                  _applyShellLook(shellLook);
                  final tabs = _shell.tabs;
                  final index = _shell.indexIn(tabs);
                  _loaded.add(tabs[index].id);
                  return PopScope(
                    canPop: false,
                    onPopInvokedWithResult: (didPop, result) async {
                      if (didPop) return;
                      bool isShouldPop = await _onWillPop();
                      if (isShouldPop) {
                        SystemNavigator.pop();
                      }
                    },
                    child: LayoutShellScaffold(
                      tabs: tabs,
                      index: index,
                      onTap: _onTap,
                      body: PageStorage(
                        bucket: _bucket,
                        child: shellLook?.keepAlive == true
                            ? IndexedStack(
                                index: index,
                                children: [
                                  for (final tab in tabs)
                                    KeyedSubtree(
                                      key: ValueKey(tab.id),
                                      child: _loaded.contains(tab.id) ? _page(tab) : const SizedBox.shrink(),
                                    ),
                                ],
                              )
                            : KeyedSubtree(key: ValueKey(tabs[index].id), child: _page(tabs[index])),
                      ),
                    ),
                  );
                }),
                );
          },
        ),
    );
  }
}

class LayoutShellScaffold extends StatelessWidget {
  const LayoutShellScaffold({
    super.key,
    required this.tabs,
    required this.index,
    required this.onTap,
    required this.body,
  });

  final List<NavTab> tabs;
  final int index;
  final ValueChanged<NavTab> onTap;
  final Widget body;

  /// Whether there is anything to switch between.
  bool get hasBar => tabs.length >= 2;

  @override
  Widget build(BuildContext context) {
    if (!hasBar) {
      return Scaffold(body: SafeArea(top: false, child: body));
    }
    // The bar is the chosen look of `layout.bottom_bar`; none chosen (or one nobody brought) is the classic bar.
    return ListenableBuilder(
      listenable: Look.changes,
      builder: (context, _) {
        final look = chosenNavBar();
        return Scaffold(
          backgroundColor: look?.scaffoldBackground?.call(),
          body: body,
          bottomNavigationBar: look != null
              ? look.build(tabs, tabs[index].id, onTap)
              : ClassicNavBar(tabs: tabs, index: index, onTap: onTap),
        );
      },
    );
  }
}
