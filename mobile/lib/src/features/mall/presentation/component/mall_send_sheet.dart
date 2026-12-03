import 'package:general/src/features/mall/mall_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/presentation/bag/view/widgets/bag_user_row.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/user_search/presentation/search_screen/view/widgets/custom_search_bar.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_bloc.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_events.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_states.dart';

/// Pick a person to send a store or bag item to. What happens on the send button (who pays, which request) is the caller's [onSend].
class MallSendSheet extends StatelessWidget {
  final Future<void> Function(BuildContext context, UserEntity user) onSend;

  MallSendSheet({super.key, required this.onSend});

  final textController = TextEditingController();

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: context.paddingSymmetric(
        vertical: AppSpace.xxxl,
      ),
      child: AppScaffold(
        backgroundColor: ColorManager.transparent,
        appBar: AppBarWidget(
            backgroundColor: ColorManager.transparent,
            title: CustomSearchBar(
                controller: textController,
                onSubmit: (str) {
                  di<SearchBloc>()
                      .add(SearchEvent(keyWord: textController.text));
                },
                onChanged: (str) {
                  di<SearchBloc>()
                      .add(SearchEvent(keyWord: textController.text));
                }),
            titleStyle: context.titleLarge.w600
                .copyWith(fontFamily: StringManager.fontFamily)),
        body: BlocBuilder<SearchBloc, SearchStates>(
          bloc: di<SearchBloc>(),
          buildWhen: (prev, curr) => prev.reqState != curr.reqState || prev.data != curr.data,
          builder: (context, state) {
            return AppAsyncView(
              reqState: state.reqState,
              title: MallStrings.noOne.tr(),
              subTitle: MallStrings.noOneEmptySubTitle.tr(),
              onTap: () {},
              child: ListView.separated(
                padding: EdgeInsets.symmetric(vertical: AppSpace.xl.h),
                shrinkWrap: true,
                itemCount: state.data?.users.length ?? 0,
                itemBuilder: (context, index) {
                  final user = state.data?.users[index];
                  if (user == null) return null;
                  return BagUserRow(
                    user: user,
                    margin: context.paddingZero(),
                    select: () {},
                    endIcon: AppButton.solid(
                      onTap: () => onSend(context, user),
                      title: StringManager.send.tr(),
                      height: 30.h,
                      width: 90.w,
                      isLoading: false,
                      buttonColor: ColorManager.transparent,
                      borderColor: AppRole.actionInk,
                      style: context.bodyMedium.w600
                          .colorExt(AppRole.actionInk),
                    ),
                  );
                },
                separatorBuilder: (BuildContext context, int index) {
                  return AppSpace.sm.hBox;
                },
              ),
            );
          },
        ),
      ),
    );
  }
}
