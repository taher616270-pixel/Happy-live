import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/agency_target_entity.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/all_targets/all_targets_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/widgets/target_stats_grid.dart';

/// The full roster of agency target levels (`agencies/all-targets`). Every level
/// is a card carrying its public requirements; the ones the host has already
/// met are highlighted with a check badge, the upcoming ones stay neutral.
class AllTargetsScreen extends StatefulWidget {
  const AllTargetsScreen({super.key});

  @override
  State<AllTargetsScreen> createState() => _AllTargetsScreenState();
}

class _AllTargetsScreenState extends State<AllTargetsScreen> {
  final _bloc = di<AllTargetsBloc>();

  @override
  void initState() {
    if (_bloc.state.requestState != RequestState.loaded) {
      _bloc.add(const GetAllTargetsEvent(isFirstLoading: true));
    }
    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: AgencyStrings.targets.tr(),
      body: BlocBuilder<AllTargetsBloc, AllTargetsState>(
        bloc: _bloc,
        builder: (context, state) {
          return AppAsyncView(
            reqState: state.requestState,
            title: AgencyStrings.noAgencyDataNowTitle.tr(),
            subTitle: AgencyStrings.noAgencyDataNowSubTitle.tr(),
            onTap: () => _bloc.add(const GetAllTargetsEvent()),
            child: RefreshIndicator(
              color: ColorManager.primary,
              backgroundColor: ColorManager.scaffoldBg,
              onRefresh: () async {
                _bloc.add(const GetAllTargetsEvent());
              },
              child: ListView.separated(
                padding: context.paddingSymmetric(horizontal: 15, vertical: 15),
                physics: const AlwaysScrollableScrollPhysics(),
                itemCount: state.data?.length ?? 0,
                separatorBuilder: (_, __) => 12.hBox,
                itemBuilder: (context, index) {
                  return _TargetLevelCard(target: state.data![index]);
                },
              ),
            ),
          );
        },
      ),
    );
  }
}

class _TargetLevelCard extends StatelessWidget {
  final AgencyTargetEntity target;

  const _TargetLevelCard({required this.target});

  @override
  Widget build(BuildContext context) {
    final bool achieved = target.achieved;
    final Color accent =
        achieved ? ColorManager.primary : ColorManager.secondaryText;

    return Container(
      width: double.infinity,
      padding: context.paddingAll(14),
      decoration: BoxDecoration(
        color: ColorManager.surfaceCardColor,
        borderRadius: 12.radius,
        border: Border.all(
          color: accent.withValues(alpha: achieved ? 0.45 : 0.15),
          width: achieved ? 1.5 : 1,
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              TextWidget(
                '${AgencyStrings.theLevel.tr()} ${target.level ?? 0}',
                style: context.bodyMedium.bold.colorExt(ColorManager.textPrimary),
              ),
              const Spacer(),
              if (achieved) const _AchievedBadge(),
            ],
          ),
          12.hBox,
          TargetStatsGrid(target: target),
        ],
      ),
    );
  }
}

class _AchievedBadge extends StatelessWidget {
  const _AchievedBadge();

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: context.paddingSymmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: ColorManager.primary.withValues(alpha: 0.12),
        borderRadius: 20.radius,
        border: Border.all(color: ColorManager.primary.withValues(alpha: 0.4)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.check_circle_rounded,
              size: 14.h, color: ColorManager.primary),
          4.wBox,
          TextWidget(
            AgencyStrings.achieved.tr(),
            style: context.bodyMedium.size(11).w600.colorExt(ColorManager.primary),
          ),
        ],
      ),
    );
  }
}
