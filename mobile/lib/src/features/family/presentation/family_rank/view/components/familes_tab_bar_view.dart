part of '../family_rank_page.dart';

class FamilesTabBarView extends StatelessWidget {
  const FamilesTabBarView({super.key});

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<GetAllFamilyBloc,GetAllFamilyState>(
        bloc: di<GetAllFamilyBloc>(),
        buildWhen: (prev, curr) => prev.req != curr.req || prev.allFamilies != curr.allFamilies,
        builder: (context, state) {
          return AppAsyncView(
              reqState: state.req,
              title: FamilyStrings.noFamily.tr(),
              subTitle: FamilyStrings.pleaseRefresh.tr(),
              titleStyle: context.bodyLarge.w600.colorExt(ColorManager.textPrimary),
              onTap: () {
                di<GetAllFamilyBloc>().add(const GetFamilyEvent());
              },
              child: FamilyCard(
                allFamily: state.allFamilies ??[],
              ));
        }
        );
    }
}