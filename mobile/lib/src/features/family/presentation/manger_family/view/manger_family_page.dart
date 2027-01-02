import 'package:general/src/features/family/family_user_fields.dart';
import 'package:general/src/features/family/family_strings.dart';
import 'package:general/src/features/family/family_assets.dart';
import 'dart:io';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/family/family.dart';
import 'package:general/src/features/family/presentation/manger_family/bloc/manager_family_bloc.dart';
import 'package:general/src/features/family/presentation/manger_family/view/components/family_create_button.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/family/family_routes.dart';

part 'components/form_input.dart';
part 'components/pick_image_body.dart';

class ManagerFamilyPage extends StatefulWidget {
  final ShowFamilyEntity? data;

  const ManagerFamilyPage({
    super.key,
    this.data,
  });

  @override
  State<ManagerFamilyPage> createState() => _ManagerFamilyPageState();
}

class _ManagerFamilyPageState extends State<ManagerFamilyPage> {
  ShowFamilyEntity? get data => widget.data;

  @override
  void initState() {
    super.initState();
    di<ManagerFamilyBloc>().add(AssignValueToController(family: data));
  }

  @override
  Widget build(BuildContext context) {
    return BlocListener<FetchUserDataBloc, FetchUserDataState>(
      bloc: di<FetchUserDataBloc>(),
      listener: (context, state) {
        if (state.reqState.isLoaded) {
          Navigator.pop(context);

          Navigator.pop(context);
          context.pushNamedRoute(FamilyRoutes.familyScreen,
              arguments: state.userEntity?.familyId.toString() ?? '0');
        }
      },
      child: AppScaffold(
        backgroundColor: ColorManager.scaffoldBg,
        appBar: AppBarWidget(
          title: data == null ? FamilyStrings.newFamily.tr() : FamilyStrings.edit.tr(),
        ),
        body: Container(
          padding: context.paddingSymmetric(horizontal: AppSpace.md),
          height: ScreenUtil().screenHeight,
          width: ScreenUtil().screenWidth,
          child: SingleChildScrollView(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                AppSpace.xl.hBox,
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    TextWidget(
                      FamilyStrings.profilePicture.tr(),
                      textAlign: TextAlign.center,
                      style: AppText.preview(context, color: ColorManager.secondaryText),
                    ),
                    _PickImageBody(
                        managerFamilyBloc:
                      di<ManagerFamilyBloc>(),
                        path: data?.img),
                  ],
                ),

                AppSpace.xxxl.hBox,
                _FormWidget(
                  showFamilyEntity: data,
                ),
                (AppSpace.hero * 2).hBox,
                Align(
                  alignment: Alignment.bottomCenter,
                  child: BlocBuilder<ManagerFamilyBloc, ManagerFamilyStates>(
                  bloc: di<ManagerFamilyBloc>(),
                    buildWhen: (prev, curr) => prev.reqState != curr.reqState,
                    builder: (context, state) {
                      void submit() {
                        di<ManagerFamilyBloc>().add(ManagerFamilyEvent(
                            familyId: data?.id.toString(), context: context));
                      }

                      if (data == null) {
                        return FamilyCreateButton(
                          onPressed: submit,
                          isLoading: state.reqState.isLoading,
                          heldPrice: MyDataModel.getInstance().familyPrice,
                        );
                      }
                      return AppButton.styled(
                        onPressed: submit,
                        isLoading: state.reqState.isLoading,
                        title: StringManager.confirm.tr(),
                        height: 50.h,
                        radius: 25.r,
                        width: 280.w,
                        backgroundColor: ColorManager.primary,
                        
                        titleColor: AppRole.onAccent,
                      );
                    },
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
