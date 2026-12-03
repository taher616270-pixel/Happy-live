import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/features/gift/presentation/supporters/supporters_bloc.dart';
import 'package:general/src/features/gift/presentation/supporters/supporters_state.dart';
import 'package:general/src/features/gift/presentation/supporters/widgets/supporter_list.dart';
import 'package:general/src/features/gift/presentation/supporters/widgets/supporter_top_three.dart';

/// The full list of the people who sent a user gifts: the top three on a podium, the rest under them.
class SupportersScreen extends StatelessWidget {
  final GiftSupportersBloc bloc;
  const SupportersScreen({super.key, required this.bloc});

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<GiftSupportersBloc, GiftSupportersState>(
      bloc: bloc,
      buildWhen: (prev, curr) =>
          prev.requestState != curr.requestState || prev.supporters != curr.supporters,
      builder: (BuildContext context, GiftSupportersState state) {
        final supporters = state.supporters;
        final count = (supporters?.topUser.length ?? 0) + (supporters?.otherUsers.length ?? 0);
        return AppScaffold(
          appBar: AppBarWidget(
            backgroundColor: ColorManager.scaffoldBg,
            title: "${GiftStrings.support.tr()} ($count)",
            titleStyle: context.bodyLarge.bold.colorExt(ColorManager.headerColor),
          ),
          // The answer is drawn only when it is here: before the request ends there is nothing to draw (a white screen is what a missing
          // answer used to make)
          body: supporters == null
              ? AppAsyncView(
                  reqState: state.requestState,
                  title: GiftStrings.noSupporters.tr(),
                  subTitle: GiftStrings.noSupportersHint.tr(),
                  child: const SizedBox.shrink(),
                )
              : AppAsyncView(
                  reqState: state.requestState,
                  title: GiftStrings.noSupporters.tr(),
                  subTitle: GiftStrings.noSupportersHint.tr(),
                  child: Column(
                    children: [
                      Padding(
                        padding: context.paddingOnly(start: AppSpace.xl, end: AppSpace.xl, top: AppSpace.lg),
                        child: SupporterTopThree(usersEntity: supporters.topUser),
                      ),
                      AppSpace.md.hBox,
                      Expanded(
                        child: Padding(
                          padding: context.paddingSymmetric(horizontal: AppSpace.md).copyWith(top: AppSpace.md.h),
                          child: SupporterList(
                            topSupport: supporters,
                            bgColor: AppRole.accentSoft,
                            isSender: true,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
        );
      },
    );
  }
}
