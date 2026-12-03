import 'package:general/src/features/levels/exp_format.dart';
import 'package:general/src/features/levels/levels_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/levels/domain/level_badges_entity.dart';
import 'package:general/src/features/levels/bloc/levels_bloc/levels_bloc.dart';
import 'package:general/src/features/levels/bloc/levels_bloc/levels_event.dart';
import 'package:general/src/features/levels/bloc/levels_bloc/levels_state.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/features/levels/api.dart';
part 'components/level_tab_bar.dart';
part 'components/level_tab_bar_view.dart';
part 'components/level_ladder_view.dart';
part 'components/level_card.dart';

class LevelPage extends StatefulWidget {
  final int? index;
  const LevelPage({super.key, this.index});

  @override
  State<LevelPage> createState() => _LevelPageState();
}

class _LevelPageState extends State<LevelPage> with TickerProviderStateMixin {
  late final TabController _controller;

  /// Tabs addons add after wealth and charm (the charge level).
  late final List<InternalSlot<LevelTab>> _extraTabs;

  /// The tab asked for, or the first one when that tab is not there (an addon
  /// tab asked for while the addon is not installed): the page opens on wealth,
  /// it does not slide to the last tab it happens to have.
  static int _openingTab(int? asked, int tabCount) =>
      asked != null && asked >= 0 && asked < tabCount ? asked : 0;

  @override
  void initState() {
    _extraTabs = levelTabSlot.visible();
    final tabCount = 2 + _extraTabs.length;
    _controller = TabController(
      length: tabCount,
      vsync: this,
      initialIndex: _openingTab(widget.index, tabCount),
    );
    _load();
    super.initState();
  }

  void _load() {
    di<LevelBloc>().add(const GetLevelsBadges());
    di<LevelBloc>().add(GetUserLevels());
  }

  /// What a pull down runs: ask again and finish when both answers are in, so the spinner stays exactly as long as the load.
  Future<void> _reload() async {
    final bloc = di<LevelBloc>();
    _load();
    await Future<void>.delayed(Duration.zero);
    if (bloc.state.busy) await bloc.stream.firstWhere((s) => !s.busy);
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<LevelBloc, AllLevelsState>(
      bloc: di<LevelBloc>(),
      buildWhen: (prev, curr) =>
          prev.levelsBadgesRequest != curr.levelsBadgesRequest ||
          prev.levelsBadges != curr.levelsBadges,
      builder: (context, state) {
        return AppScaffold(
          appBar: AppTopBar(
            title: LevelsStrings.myLevel.tr(),
            bottom: LevelTabBar(controller: _controller, extraTabs: _extraTabs),
          ),
          body: Column(
            children: [
              Flexible(
                child: AppAsyncView(
                  reqState: state.levelsBadgesRequest,
                  title: LevelsStrings.noLevels.tr(),
                  subTitle: LevelsStrings.noLevelsMsg.tr(),
                  onTap: _load,
                  onRefresh: _reload,
                  child: LevelTabBarView(
                    controller: _controller,
                    senderBadges: state.levelsBadges?.sender ?? [],
                    reciverBadges: state.levelsBadges?.reciver ?? [],
                    extraTabs: _extraTabs,
                    badges: state.levelsBadges ?? const BadgesEntity(),
                  ),
                ),
              )
            ],
          ),
        );
      },
    );
  }
}
