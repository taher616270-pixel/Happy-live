import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/domain/entities/moment_requests.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/features/moment/presentation/view/widgets/moment_item.dart';

/// The "moments" tab of someone's profile (the viewed user's posts only).
final UserProfileSection momentProfileSection = UserProfileSection(
  id: 'moment',
  order: 10,
  feature: 'moments',
  placement: UserProfilePlacement.tab,
  titleKey: MomentStrings.profileTabMoments,
  
  builder: (context, userId) => ProfileMomentsTab(userId: userId),
);

class ProfileMomentsTab extends StatefulWidget {
  const ProfileMomentsTab({super.key, required this.userId, this.momentBloc});

  final String userId;

  /// Seam for tests; the app uses the shared bloc.
  final MomentBloc? momentBloc;

  @override
  State<ProfileMomentsTab> createState() => _ProfileMomentsTabState();
}

class _ProfileMomentsTabState extends State<ProfileMomentsTab> {
  late final MomentBloc _bloc = widget.momentBloc ?? di<MomentBloc>();

  @override
  void initState() {
    super.initState();
    _bloc
      ..add(const ResetMyMomentsEvent())
      ..add(FetchMyMomentData(type: '1', userId: widget.userId));
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<MomentBloc, MomentStates>(
      bloc: _bloc,
      buildWhen: (prev, curr) =>
          prev.myReqState != curr.myReqState ||
          prev.myMoments != curr.myMoments,
      builder: (context, state) {
        if (state.myMoments.isEmpty) {
          return Center(
            child: Padding(
              padding: EdgeInsets.symmetric(vertical: AppSpace.xxl.h),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  AppIcon(Icons.inbox_outlined, size: 40.sp, tone: AppIconTone.secondary),
                  AppSpace.sm.hBox,
                  Text(MomentStrings.noMomentsFound.tr(), style: AppText.preview(context)),
                ],
              ),
            ),
          );
        }
        return ListView.builder(
          padding: EdgeInsets.all(AppSpace.md.r),
          itemCount: state.myMoments.length,
          itemBuilder: (context, i) => MomentItem(
            momentBloc: _bloc,
            momentType: MomentType.myMoment,
            moment: state.myMoments[i],
            currentMomentIndex: i,
          ),
        );
      },
    );
  }
}
