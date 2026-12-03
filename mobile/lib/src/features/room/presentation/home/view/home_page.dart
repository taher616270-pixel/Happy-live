import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/home_actions_row.dart';
import 'package:general/src/features/room/presentation/home/view/widgets/home_empty_state.dart';
import 'package:general/src/features/room/presentation/home_rooms/room_list_warm_gate.dart';
import 'package:general/src/features/room/presentation/home_rooms/view/rooms_sticky_home.dart';

part 'components/tab_bar_body.dart';

/// The home: a strip of the tabs the open features registered (`homeTabs`), each filled by its own feature. [sticky] draws the strip as
/// nested tabs under a sticky header instead of the tab bar over the lists (the `sticky_tabs` look of `voice_rooms.home`).
class HomePage extends StatefulWidget {
  const HomePage({super.key, this.sticky = false});

  final bool sticky;

  @override
  State<HomePage> createState() => _HomePageState();
}

class _HomePageState extends State<HomePage> with TickerProviderStateMixin {
  late final TabController _controller;
  late final List<HomeTabView> _views;

  int _initialIndex(List<HomeTabView> views) {
    final screen = views.indexWhere((v) => v.id == ConstantsManager.defaultScreen);
    if (screen >= 0) return screen;
    final preferred = views.indexWhere((v) => v.isDefault);
    return preferred >= 0 ? preferred : 0;
  }

  @override
  void initState() {
    super.initState();
    _views = homeTabViews();
    _controller = TabController(
      initialIndex: _initialIndex(_views),
      length: _views.length,
      vsync: this,
    );

    for (final e in homeTabs.visible()) {
      e.onHomeShown?.call();
    }

    // Features preload their own data once the first frame has drawn
    WidgetsBinding.instance.addPostFrameCallback((_) {
      for (final hook in homeShownHooks.visible()) {
        hook.run(context);
      }
    });
  }

  @override
  void dispose() {
    for (final e in homeTabs.visible()) {
      e.onHomeLeft?.call();
    }
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final useSticky = widget.sticky;
    return RoomListWarmGate(enabled: homeTabShown('rooms'), child: AppScaffold(
      showAppBar: false,
      // The floating home action belongs to a feature; its builder is always
      // mounted and is the gate (it follows the feature's flag live - a
      // one-shot check here once left the button missing after /my-data
      // flipped the flag).
      floatingActionButton: const HomeActionsRow(placement: HomeActionPlacement.floating),
      body: BackgroundImgWidget(
        headerMode: HeaderMode.main,
        child: _views.isEmpty || (useSticky && !homeTabShown('rooms') && !homeTabShown('discover'))
            ? const HomeEmptyState()
            : useSticky
                ? RoomsStickyHome()
                : _DefaultUIBody(controller: _controller, views: _views),
      ),
    ));
  }
}

class _DefaultUIBody extends StatelessWidget {
  const _DefaultUIBody({required this.controller, required this.views});

  final TabController controller;
  final List<HomeTabView> views;

  @override
  Widget build(BuildContext context) {
    final args = baseHomeTabArgs(goToTab: (id) {
      final index = views.indexWhere((v) => v.id == id);
      if (index >= 0) controller.animateTo(index);
    });
    return DefaultTabController(
      length: views.length,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          AppSpace.xxl.hBox,
          _TabBarBody(controller: controller, views: views),
          Expanded(
            child: AppTabPages(
              controller: controller,
              children: [for (final v in views) v.body(context, args)],
            ),
          ),
        ],
      ),
    );
  }
}

/// The cards, padding and empty state of the base look for the body of a home tab: the tab's feature supplies the data and the
/// tapping, this is only how it is drawn.
HomeTabBodyArgs baseHomeTabArgs({void Function(String tabId)? goToTab}) =>
    HomeTabBodyArgs(horizontalPadding: 10, buildCard: Places.read<HomeCardBuilder>('home.card', 'base'), goToTab: goToTab);

/// A home tab's body in the base look (the default home).
class HomeTabBodyView extends StatelessWidget {
  const HomeTabBodyView({super.key, required this.tabId});

  final String tabId;

  @override
  Widget build(BuildContext context) =>
      homeTabBody(tabId, context, baseHomeTabArgs()) ?? const SizedBox.shrink();
}

/// The standalone screen of a home tab, reachable from outside the home (a top bar on another screen): the same content as the tab, a
/// centred app bar over it. The tab is told it was opened, so its data is fresh.
class HomeTabScreen extends StatefulWidget {
  const HomeTabScreen({
    super.key,
    required this.tabId,
    required this.buildBody,
    required this.backgroundColor,
    required this.foregroundColor,
    required this.wrap,
  });

  final String tabId;

  /// The skin's body of the tab.
  final WidgetBuilder buildBody;

  /// Scaffold and app-bar colour. A skin that paints its own backdrop through [wrap] passes [ColorManager.transparent] here so
  /// the backdrop shows.
  final Color backgroundColor;

  /// App-bar title and icon colour.
  final Color foregroundColor;

  /// The backdrop the scaffold is placed on. A skin can use the admin-driven background image so this route looks IDENTICAL to the
  /// home's tab; a skin that paints nothing behind it passes the child straight back.
  final Widget Function(Widget child) wrap;

  /// The base look of the screen, for the first tab that carries a body of its own.
  factory HomeTabScreen.baseOfBodyTab({Key? key}) {
    final withBody = homeTabs.visible().where((e) => e.body != null);
    final tabId = withBody.isEmpty ? '' : withBody.first.id;
    return HomeTabScreen(
        key: key,
        tabId: tabId,
        buildBody: (context) => HomeTabBodyView(tabId: tabId),
        backgroundColor: ColorManager.background,
        foregroundColor: ColorManager.textPrimary,
        wrap: (child) => BackgroundImgWidget.headerBandIfChosen(child, mode: HeaderMode.main),
      );
  }

  @override
  State<HomeTabScreen> createState() => _HomeTabScreenState();
}

class _HomeTabScreenState extends State<HomeTabScreen> {
  @override
  void initState() {
    super.initState();
    homeTabSelected(widget.tabId);
  }

  @override
  Widget build(BuildContext context) {
    // A chosen top bar is painted BEHIND this scaffold by [wrap], so the skin's own page fill - and the app bar's, which sits
    // directly ON the band - has to step aside for it, and the title/icons take their ink from what the band paints.
    final fill = BackgroundImgWidget.pageFillUnderHeaderBand(widget.backgroundColor);
    final ink = ColorManager.inkOverHeaderBand(widget.foregroundColor);
    return widget.wrap(
      AppScaffold(
        backgroundColor: fill,
        appBar: BackgroundImgWidget.hasChosenHeaderBand
            ? AppBar(
                backgroundColor: ColorManager.transparent,
                elevation: 0,
                title: TextWidget(
                  homeTabTitleKey(widget.tabId).tr(),
                  style: context.bodyLarge.w600.colorExt(ink),
                ),
                iconTheme: IconThemeData(color: ink),
                centerTitle: true,
              )
            : AppTopBar(title: homeTabTitleKey(widget.tabId).tr()),
        body: Builder(builder: widget.buildBody),
      ),
    );
  }
}
